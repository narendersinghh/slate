<?php
declare(strict_types=1);

namespace Slate;

/**
 * Core updates from GitHub (Settings → System → Updates), installed only when someone clicks Update.
 * Two channels:
 *  - Release (stable): published GitHub Releases (or the highest version tag) of the configured repo;
 *  - Beta: every new commit on the configured branch (default main).
 * - Checks run in the background (every 6 hours, Scheduled tasks) and show a notice in the dashboard; nothing installs by itself
 * - Downloads the release zip (asset "slate.zip" if attached), or the commit's source zip for Beta
 * - Backs up the current core to content/backups, then replaces core files
 * - Never touches config.php, content/ (uploads, cache, db), modules/ or custom themes
 * - A site installed with `git clone` is disconnected from Git on its first update, so only the dashboard updates it
 */
final class Updater
{
    /** Paths replaced during an update. */
    public const CORE_PATHS = ['core', 'admin', 'bin', 'docs', 'themes/default', 'themes/mirror', 'index.php', 'config.sample.php', 'README.md', 'CHANGELOG.md', 'nginx.conf.example'];
    public const CHECK_EVERY = 21600;

    private static function headers(): array
    {
        $h = ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28'];
        $token = Crypto::decrypt((string)Options::get('update_token'));
        if ($token !== '') {
            $h[] = 'Authorization: Bearer ' . $token;
        }
        return $h;
    }

    public static function repo(): string
    {
        $repo = (string)Options::get('update_repo', 'narendersinghh/slate');
        return preg_match('#^[\w.-]+/[\w.-]+$#', $repo) ? $repo : 'narendersinghh/slate';
    }

    public static function channel(): string
    {
        return Options::get('update_channel', 'stable') === 'beta' ? 'beta' : 'stable';
    }

    public static function branch(): string
    {
        $b = trim((string)Options::get('update_branch', 'main'));
        return preg_match('#^[\w./-]{1,100}$#', $b) ? $b : 'main';
    }

    /** True when this install is still a Git checkout (e.g. cloned by a hosting panel). Its first update disconnects it. */
    public static function isGitDeploy(): bool
    {
        return is_dir(SLATE_ROOT . '/.git') || is_file(SLATE_ROOT . '/.git');
    }

    /** Commit the installed code was built from ('' when unknown, e.g. a release zip installed by hand). */
    public static function installedCommit(): string
    {
        $ref = self::isGitDeploy() ? Integrity::installedRef() : '';
        if (preg_match('/^[0-9a-f]{40}$/', $ref)) {
            return $ref;
        }
        Options::lazy('update_commit');
        $c = (string)Options::get('update_commit', '');
        return preg_match('/^[0-9a-f]{40}$/', $c) ? $c : '';
    }

    /** Is the update described by $info (from check() or the stored update_info) newer than what runs here? */
    public static function available(?array $info = null): bool
    {
        $info ??= self::info();
        if (!is_array($info) || empty($info['ok']) || ($info['channel'] ?? 'stable') !== self::channel() || self::stale($info)) {
            return false;
        }
        if (($info['channel'] ?? 'stable') === 'beta') {
            // Only a commit that comes after the installed one (GitHub "ahead"), never an older or unrelated one.
            return !empty($info['commit']) && $info['commit'] !== self::installedCommit() && ($info['ahead'] ?? false) === true;
        }
        return version_compare((string)($info['latest'] ?? '0'), SLATE_VERSION, '>');
    }

    /**
     * A stored check made for other code than what runs now (updated with Git, by hand or by an older check): its answer
     * no longer applies, so nothing is offered until the next check.
     */
    private static function stale(array $info): bool
    {
        return ($info['installed'] ?? null) !== self::installedCommit() || ($info['version'] ?? null) !== SLATE_VERSION;
    }

    /** Last check result (no network). */
    public static function info(): ?array
    {
        Options::lazy('update_info');
        $i = Options::get('update_info');
        return is_array($i) ? $i : null;
    }

    /** Short label of an update: "0.19.0" or "0.18.0 · af1c485". */
    public static function label(array $info): string
    {
        return ($info['channel'] ?? '') === 'beta' ? ($info['latest'] ?? '') . ' · ' . substr((string)($info['commit'] ?? ''), 0, 7) : (string)($info['latest'] ?? '');
    }

    /** Scheduled task (every 10 minutes): look for updates when the last check is old or was made for other code; never install. */
    public static function cron(): void
    {
        if (Options::get('update_auto_check', true)) {
            self::check();
        }
    }

    /** @return array{ok:bool, error?:string, current:string, latest?:string, available?:bool, notes?:string, url?:string, published?:string, zip?:string, channel?:string, commit?:string} */
    public static function check(bool $force = false): array
    {
        $cached = self::info();
        $channel = self::channel();
        if (!$force && $cached && ($cached['channel'] ?? 'stable') === $channel && !self::stale($cached) && time() - (int)($cached['checked_at'] ?? 0) < self::CHECK_EVERY) {
            return $cached + ['current' => SLATE_VERSION, 'available' => self::available($cached)];
        }
        $info = $channel === 'beta' ? self::checkBeta() : self::checkRelease();
        if (!$info['ok']) {
            return $info + ['current' => SLATE_VERSION];
        }
        $info += ['channel' => $channel, 'checked_at' => time(), 'installed' => self::installedCommit(), 'version' => SLATE_VERSION];
        $was = $cached && self::available($cached) ? self::label($cached) : '';
        Options::set('update_info', $info, false);
        $now = self::available($info);
        if ($now && $was !== self::label($info)) {
            log_activity('core_update_available', self::label($info));
            Hooks::action('core_update_available', $info);
        }
        return $info + ['current' => SLATE_VERSION, 'available' => $now];
    }

    private static function api(string $path): array
    {
        $r = Http::json('GET', 'https://api.github.com/repos/' . self::repo() . $path, self::headers(), null, 20);
        if ($r['error'] || $r['status'] !== 200 || !is_array($r['json'])) {
            return ['error' => 'Could not reach GitHub: ' . ($r['error'] ?: ($r['json']['message'] ?? 'HTTP ' . $r['status']))];
        }
        return $r['json'];
    }

    /** Beta: the newest commit of the branch, with the commits since the installed one as notes. */
    private static function checkBeta(): array
    {
        $branch = self::branch();
        $head = self::api('/commits/' . rawurlencode($branch));
        if (isset($head['error']) || empty($head['sha'])) {
            return ['ok' => false, 'error' => $head['error'] ?? "Branch $branch not found in " . self::repo() . '.'];
        }
        $sha = (string)$head['sha'];
        $installed = self::installedCommit();
        $version = SLATE_VERSION;
        $boot = Http::request('GET', 'https://api.github.com/repos/' . self::repo() . '/contents/core/bootstrap.php?ref=' . $sha,
            array_merge(self::headers(), ['Accept: application/vnd.github.raw']), null, 20);
        if ($boot['status'] === 200 && preg_match("/const SLATE_VERSION = '([^']+)'/", $boot['body'], $m)) {
            $version = $m[1];
        }
        $lines = [];
        $commits = [];
        $ahead = $installed === ''; // unknown installed commit (zip installed by hand): the branch head is the way forward
        if ($installed !== '' && $installed !== $sha) {
            $cmp = self::api('/compare/' . $installed . '...' . $sha);
            // "ahead": the head comes after the installed commit. "behind" (an older commit), "diverged" or no answer: not offered.
            $ahead = !isset($cmp['error']) && ($cmp['status'] ?? '') === 'ahead';
            $commits = $ahead ? array_reverse((array)($cmp['commits'] ?? [])) : [];
        } elseif ($installed === '') {
            $list = self::api('/commits?sha=' . rawurlencode($branch) . '&per_page=10');
            $commits = isset($list['error']) ? [] : $list;
        }
        foreach (array_slice($commits, 0, 30) as $c) {
            $lines[] = '• ' . strtok((string)($c['commit']['message'] ?? ''), "\n") . ' (' . substr((string)($c['sha'] ?? ''), 0, 7) . ')';
        }
        return ['ok' => true, 'latest' => $version, 'commit' => $sha, 'ahead' => $ahead, 'name' => "Beta · $branch @ " . substr($sha, 0, 7),
            'notes' => $lines ? implode("\n", $lines) : strtok((string)($head['commit']['message'] ?? ''), "\n"),
            'url' => $installed !== '' && $installed !== $sha ? 'https://github.com/' . self::repo() . "/compare/$installed...$sha" : (string)($head['html_url'] ?? ''),
            'published' => (string)($head['commit']['committer']['date'] ?? ''), 'zip' => 'https://api.github.com/repos/' . self::repo() . '/zipball/' . $sha];
    }

    /** Release: the newest published release (or version tag). */
    private static function checkRelease(): array
    {
        $rels = self::api('/releases?per_page=10');
        if (isset($rels['error'])) {
            return ['ok' => false, 'error' => $rels['error']];
        }
        $release = null;
        foreach ($rels as $rel) {
            if (empty($rel['draft']) && empty($rel['prerelease'])) {
                $release = $rel;
                break;
            }
        }
        if (!$release) {
            // No published release: fall back to the highest semantic-version tag.
            $tags = self::api('/tags?per_page=50');
            $best = null;
            foreach (isset($tags['error']) ? [] : $tags as $t) {
                $v = ltrim((string)($t['name'] ?? ''), 'vV');
                if (preg_match('/^\d+\.\d+\.\d+$/', $v) && ($best === null || version_compare($v, $best['v'], '>'))) {
                    $best = ['v' => $v, 'zip' => (string)($t['zipball_url'] ?? ''), 'sha' => (string)($t['commit']['sha'] ?? '')];
                }
            }
            if (!$best) {
                return ['ok' => true, 'latest' => SLATE_VERSION, 'notes' => 'No release has been published yet. Switch to Beta to get every new commit.', 'url' => '', 'zip' => '', 'commit' => ''];
            }
            return ['ok' => true, 'latest' => $best['v'], 'name' => 'v' . $best['v'], 'notes' => 'Tagged version ' . $best['v'] . '. See CHANGELOG.md for details.',
                'url' => 'https://github.com/' . self::repo() . '/releases/tag/v' . $best['v'], 'published' => '', 'zip' => $best['zip'], 'commit' => $best['sha']];
        }
        $zip = $release['zipball_url'] ?? '';
        foreach ($release['assets'] ?? [] as $asset) {
            if (($asset['name'] ?? '') === 'slate.zip') {
                $zip = $asset['url']; // API asset URL (works for private repos with the token)
            }
        }
        $tag = (string)$release['tag_name'];
        $c = self::api('/commits/' . rawurlencode($tag));
        return ['ok' => true, 'latest' => ltrim($tag, 'vV'), 'name' => $release['name'] ?: $tag, 'notes' => (string)($release['body'] ?? ''),
            'url' => (string)($release['html_url'] ?? ''), 'published' => (string)($release['published_at'] ?? ''), 'zip' => $zip, 'commit' => (string)($c['sha'] ?? '')];
    }

    /** Download and install the update of the chosen channel. Only ever runs when a person asks for it. */
    public static function install(): array
    {
        if (!class_exists('ZipArchive')) {
            return ['ok' => false, 'error' => 'The PHP zip extension is required for updates.'];
        }
        $info = self::check(true);
        if (!$info['ok']) {
            return $info;
        }
        if (empty($info['available']) || empty($info['zip'])) {
            return ['ok' => false, 'error' => 'You already run the latest ' . (self::channel() === 'beta' ? 'commit' : 'version') . ' (' . SLATE_VERSION . ').'];
        }
        foreach (self::CORE_PATHS as $p) {
            $full = SLATE_ROOT . '/' . $p;
            if (file_exists($full) && !is_writable($full)) {
                return ['ok' => false, 'error' => "$p is not writable by PHP. Fix file permissions and retry."];
            }
        }
        @set_time_limit(300);
        $work = SLATE_CACHE . '/update-' . bin2hex(random_bytes(4));
        @mkdir($work, 0755, true);
        $zipFile = $work . '/release.zip';
        $headers = self::headers();
        if (str_contains($info['zip'], '/releases/assets/')) {
            $headers[0] = 'Accept: application/octet-stream';
        }
        $r = Http::request('GET', $info['zip'], $headers, null, 300, $zipFile);
        if ($r['error'] || $r['status'] !== 200 || filesize($zipFile) < 1000) {
            self::rrmdir($work);
            return ['ok' => false, 'error' => 'Download failed: ' . ($r['error'] ?: 'HTTP ' . $r['status'])];
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipFile) !== true) {
            self::rrmdir($work);
            return ['ok' => false, 'error' => 'The downloaded file is not a valid zip.'];
        }
        // Reject archive entries that try to escape the extraction folder.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            if (str_contains($name, '..') || str_starts_with($name, '/')) {
                $zip->close();
                self::rrmdir($work);
                return ['ok' => false, 'error' => 'Unsafe path in update archive.'];
            }
        }
        $zip->extractTo($work . '/src');
        $zip->close();

        $root = $work . '/src';
        if (!is_file($root . '/core/bootstrap.php')) {
            $dirs = glob($root . '/*', GLOB_ONLYDIR) ?: [];
            $root = count($dirs) === 1 ? $dirs[0] : $root;
        }
        if (!is_file($root . '/core/bootstrap.php')) {
            self::rrmdir($work);
            return ['ok' => false, 'error' => 'The release does not look like a Slate package.'];
        }

        $backup = self::backup();
        if (!$backup['ok']) {
            self::rrmdir($work);
            return $backup;
        }
        try {
            foreach (self::CORE_PATHS as $p) {
                $src = $root . '/' . $p;
                if (!file_exists($src)) {
                    continue;
                }
                $dest = SLATE_ROOT . '/' . $p;
                if (is_dir($src)) {
                    // Copy next to the live folder first, then swap the two by renaming: requests during an update
                    // never meet a half-copied or missing folder (e.g. "Failed opening admin/api.php").
                    self::rrmdir($dest . '.new');
                    self::rrmdir($dest . '.old');
                    self::copyDir($src, $dest . '.new');
                    if (is_dir($dest)) {
                        rename($dest, $dest . '.old');
                    }
                    rename($dest . '.new', $dest);
                    self::rrmdir($dest . '.old');
                } else {
                    copy($src, $dest . '.new');
                    rename($dest . '.new', $dest);
                }
            }
        } catch (\Throwable $e) {
            self::restore($backup['file']);
            self::rrmdir($work);
            return ['ok' => false, 'error' => 'Update failed and was rolled back: ' . $e->getMessage()];
        }
        self::rrmdir($work);
        $detached = self::detachGit();
        Options::set('update_commit', (string)($info['commit'] ?? ''), false);
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        Options::delete('update_info');
        Options::delete('integrity_tree');
        PageCache::clear();
        log_activity('core_update', SLATE_VERSION . ' to ' . self::label($info) . ' (' . self::channel() . ')');
        try {
            Integrity::trust();
        } catch (\Throwable) {
        }
        return ['ok' => true, 'version' => self::label($info), 'backup' => basename($backup['file']), 'detached' => $detached];
    }

    /**
     * A Git checkout made by a hosting panel would be overwritten by its next pull, and its .git folder would make the code
     * look modified. Move it into content/backups (never served) so only the dashboard updates the site from now on.
     */
    private static function detachGit(): bool
    {
        if (!self::isGitDeploy()) {
            return false;
        }
        $dest = SLATE_CONTENT . '/backups/git-detached-' . gmdate('Ymd-His');
        if (@rename(SLATE_ROOT . '/.git', $dest)) {
            log_activity('core_git_detached', basename($dest));
            return true;
        }
        return false;
    }

    public static function backup(): array
    {
        $dir = SLATE_CONTENT . '/backups';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return ['ok' => false, 'error' => 'Cannot create content/backups.'];
        }
        $file = $dir . '/slate-' . SLATE_VERSION . '-' . gmdate('Ymd-His') . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::CREATE) !== true) {
            return ['ok' => false, 'error' => 'Cannot write backup zip.'];
        }
        foreach (self::CORE_PATHS as $p) {
            $full = SLATE_ROOT . '/' . $p;
            if (is_file($full)) {
                $zip->addFile($full, $p);
            } elseif (is_dir($full)) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($full, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    $zip->addFile($f->getPathname(), $p . '/' . substr($f->getPathname(), strlen($full) + 1));
                }
            }
        }
        $zip->close();
        // Keep the newest few.
        foreach (array_slice(self::backups(), self::KEEP_BACKUPS) as $old) {
            @unlink(SLATE_CONTENT . '/backups/' . $old['file']);
        }
        return ['ok' => true, 'file' => $file];
    }

    /** Core backups kept after an update. */
    public const KEEP_BACKUPS = 5;

    /** Core backups made before updates, newest first: [file, version, time, size]. */
    public static function backups(): array
    {
        $out = [];
        foreach (glob(SLATE_CONTENT . '/backups/slate-*.zip') ?: [] as $f) {
            if (preg_match('/^slate-(\d[\w.-]*)-(\d{8}-\d{6})\.zip$/', basename($f), $m)) {
                $out[] = ['file' => basename($f), 'version' => $m[1], 'time' => (int)filemtime($f), 'size' => (int)filesize($f)];
            }
        }
        usort($out, static fn($a, $b) => $b['time'] <=> $a['time']);
        return $out;
    }

    /** Delete one core backup by file name, or all of them with '*'. Returns how many were deleted. */
    public static function deleteBackup(string $file): int
    {
        $n = 0;
        foreach (self::backups() as $b) {
            if ($file === '*' || $b['file'] === basename($file)) {
                $n += @unlink(SLATE_CONTENT . '/backups/' . $b['file']) ? 1 : 0;
            }
        }
        return $n;
    }

    public static function restore(string $file): bool
    {
        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) {
            return false;
        }
        $ok = $zip->extractTo(SLATE_ROOT);
        $zip->close();
        return $ok;
    }

    private static function copyDir(string $src, string $dest): void
    {
        if (!is_dir($dest) && !mkdir($dest, 0755, true) && !is_dir($dest)) {
            throw new \RuntimeException("Cannot create $dest");
        }
        foreach (new \FilesystemIterator($src) as $f) {
            $target = $dest . '/' . $f->getFilename();
            if ($f->isDir()) {
                self::copyDir($f->getPathname(), $target);
            } elseif (!copy($f->getPathname(), $target)) {
                throw new \RuntimeException("Cannot write $target");
            }
        }
    }

    public static function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
