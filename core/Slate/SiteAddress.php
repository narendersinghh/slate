<?php
declare(strict_types=1);

namespace Slate;

/**
 * Change the website address (config.php 'url'), e.g. add https or www, or move to a new domain.
 *  - check():   the new address must already reach THIS installation (DNS, hosting, SSL), so nobody is locked out;
 *  - scan():    how many saved links (content, revisions, menus, SEO, settings, module data) use the old address;
 *  - apply():   safety backup, rewrite those links (plain and JSON-escaped, http and https forms), switch the address,
 *               and optionally send every other address (old domain, www/non-www, http) to the new one with a 301.
 * Links Slate makes itself (media, menus to items, internal links) are relative or built from the address, so they
 * follow automatically. Over SSH: `php bin/slate site:url <new-url> [--no-links] [--no-redirect]`.
 *  - fixOld():  links to an earlier address (old domain, staging copy) left in content after a move: count, then rewrite.
 *  - cron():    automatic. Notices every address change (also config.php edited by hand or a site restored on another
 *               domain), remembers earlier addresses, and points links from all of them, and from copies of this site
 *               found in the content (detectOld), to the current address, after a backup. Weekly, and after a change.
 *  - renameSite(): when the site title changes, stored SEO titles, descriptions and schema that name the site follow.
 */
final class SiteAddress
{
    /** Tables whose rows are logs or secrets, not content: never rewritten. */
    private const SKIP = ['login_attempts', 'activity_log', 'webhook_deliveries', 'seo_indexing', 'api_keys', 'passkeys'];
    private const HISTORY = 'site_url_history';  // earlier addresses of this site, newest first
    private const KNOWN = 'site_url_known';      // the address the last automatic check saw
    private const STATE = 'site_links_state';    // last automatic check: at, due, fixed [old => rows], backup, error
    private const RECHECK = 7 * 86400;
    private const LABELS = ['posts' => 'Pages, posts and other content', 'revisions' => 'Saved revisions', 'options' => 'Settings, menus, templates and design',
        'terms' => 'Categories and tags', 'media' => 'Media details', 'users' => 'User profiles'];

    /** "Example.com/" → "https://example.com"; null when it is not a usable address. */
    public static function normalize(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        $p = parse_url($url);
        $host = strtolower((string)($p['host'] ?? ''));
        if (!$p || isset($p['query']) || isset($p['fragment']) || isset($p['user'])
            || !preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $host)) {
            return null;
        }
        $path = rtrim((string)($p['path'] ?? ''), '/');
        if ($path !== '' && !preg_match('#^(/[\w.~-]+)+$#', $path)) {
            return null;
        }
        return strtolower((string)$p['scheme']) . '://' . $host . (isset($p['port']) ? ':' . (int)$p['port'] : '') . $path;
    }

    public static function current(): string
    {
        return rtrim(site_url(), '/');
    }

    /**
     * Does $url reach this installation? Also tells whether this server sees those requests as https (needed before
     * http is redirected to https, or a proxy that hides https would loop).
     * @return array{ok:bool, message:string, https:bool}
     */
    public static function check(string $url): array
    {
        $token = bin2hex(random_bytes(16));
        Options::set('admin_probe', ['token' => $token, 'expires' => time() + 300], false);
        $r = Http::request('GET', $url . AdminAccess::PROBE_PATH . $token . '?scheme=1', [], null, 15);
        $host = (string)parse_url($url, PHP_URL_HOST);
        $body = trim((string)$r['body']);
        [$proof, $scheme] = array_pad(explode("\n", $body, 2), 2, '');
        if (($r['status'] ?? 0) === 200 && hash_equals(AdminAccess::probeProof($token), trim($proof))) {
            $https = str_starts_with($url, 'https://');
            return ['ok' => true, 'https' => $https && trim($scheme) === 'https',
                'message' => "$url reaches this website" . ($https && trim($scheme) !== 'https' ? ', but this server does not see the requests as https (a proxy?), so http will not be redirected to https.' : '.')];
        }
        if (($r['status'] ?? 0) === 0) {
            $err = (string)$r['error'];
            $hint = stripos($err, 'ssl') !== false || stripos($err, 'certificate') !== false
                ? 'The SSL certificate does not cover this address yet: install or extend it in your hosting panel (for www, the certificate must include www).'
                : 'Add the address to this website in your hosting panel (for www: usually automatic; for a new domain: point its DNS here) and try again.';
            return ['ok' => false, 'https' => false, 'message' => "Could not reach $host (" . ($err ?: 'no answer') . "). $hint"];
        }
        return ['ok' => false, 'https' => false, 'message' => "$host answered (HTTP {$r['status']}) but it is not this website. Point the domain to this site's folder in your hosting panel."];
    }

    /**
     * Saved values that contain the address, per area.
     * @return array{total:int, areas:array<string,int>}
     */
    public static function scan(string $old): array
    {
        $needle = self::needle($old);
        $areas = [];
        $total = 0;
        foreach (self::targets() as [$table, $short, $pk, $cols]) {
            [$w, $wp] = self::where($cols, $needle, $short);
            $n = (int)DB::val('SELECT COUNT(*) FROM ' . self::q($table) . ' WHERE ' . $w, $wp);
            if ($n) {
                $label = self::LABELS[$short] ?? ('Module data (' . $short . ')');
                $areas[$label] = ($areas[$label] ?? 0) + $n;
                $total += $n;
            }
        }
        return ['total' => $total, 'areas' => $areas];
    }

    /** Rewrite saved links from $old to $new. Returns the number of rows changed. */
    public static function replace(string $old, string $new): int
    {
        return self::rewrite($old, $new, false)['total'];
    }

    /**
     * Links to an earlier address of this site (an old domain, a staging or migration copy) that are still saved in
     * content, SEO data, menus, settings and module data: counted when $apply is false, rewritten to the current address
     * after a safety backup when it is true. Paths are kept, so old-style post links then redirect to their new URLs.
     * @return array{ok:bool, error?:string, old?:string, total?:int, areas?:array<string,int>, backup?:string}
     */
    public static function fixOld(string $old, bool $apply): array
    {
        $old = self::normalize($old);
        if ($old === null) {
            return ['ok' => false, 'error' => 'Enter the old address, e.g. https://old-site.example.com'];
        }
        $cur = self::current();
        if (self::isCurrent($old)) {
            return ['ok' => false, 'error' => 'That is the current website address, not an old one.'];
        }
        @set_time_limit(0);
        if (!$apply) {
            return ['ok' => true, 'old' => $old] + self::rewrite($old, $cur, true);
        }
        $b = Backup::create(false, 'Before replacing links to ' . $old);
        if (!$b['ok']) {
            return ['ok' => false, 'error' => 'Could not make a safety backup first, nothing was changed: ' . $b['error']];
        }
        $res = self::rewrite($old, $cur, false);
        if ($res['total']) {
            PageCache::clear();
        }
        self::remember($old);
        log_activity('site_old_links_replaced', "$old → $cur ({$res['total']} rows updated)");
        return ['ok' => true, 'old' => $old, 'backup' => basename($b['files'][0])] + $res;
    }

    /** Rows whose saved links change from $old to $new, per area; written unless $dry. */
    private static function rewrite(string $old, string $new, bool $dry): array
    {
        [$pat, $rep] = self::pairs($old, $new);
        $out = ['total' => 0, 'areas' => []];
        if (!$pat) {
            return $out;
        }
        $needle = self::needle($old);
        foreach (self::targets() as [$table, $short, $pk, $cols]) {
            [$w, $wp] = self::where($cols, $needle, $short);
            $rows = DB::all('SELECT ' . implode(',', array_map([self::class, 'q'], array_merge($pk, $cols))) . ' FROM ' . self::q($table) . ' WHERE ' . $w, $wp);
            foreach ($rows as $row) {
                $set = [];
                foreach ($cols as $c) {
                    if (is_string($row[$c]) && str_contains(strtolower($row[$c]), $needle)) {
                        $v = (string)preg_replace($pat, $rep, $row[$c]);
                        if ($v !== $row[$c]) {
                            $set[$c] = $v;
                        }
                    }
                }
                if (!$set) {
                    continue;
                }
                $label = self::LABELS[$short] ?? ('Module data (' . $short . ')');
                $out['areas'][$label] = ($out['areas'][$label] ?? 0) + 1;
                $out['total']++;
                if ($dry) {
                    continue;
                }
                $params = [];
                $sql = 'UPDATE ' . self::q($table) . ' SET ' . implode(', ', array_map(static function ($c) use (&$params, $set) {
                    $params['s' . count($params)] = $set[$c];
                    return self::q($c) . ' = :s' . (count($params) - 1);
                }, array_keys($set))) . ' WHERE ' . implode(' AND ', array_map(static function ($k) use (&$params, $row) {
                    $params['k' . count($params)] = $row[$k];
                    return self::q($k) . ' = :k' . (count($params) - 1);
                }, $pk));
                DB::pdo()->prepare($sql)->execute($params);
            }
        }
        return $out;
    }

    /**
     * Switch to $new. $links: rewrite saved links (after a safety backup). $redirect: send other addresses to this one.
     * $force: switch although the check failed (no redirect then, so the old address keeps working).
     * @return array{ok:bool, error?:string, changed?:int, backup?:string, redirect?:string, check?:array}
     */
    public static function apply(string $new, bool $links = true, bool $redirect = true, bool $force = false): array
    {
        $old = self::current();
        if ($new === $old) {
            return ['ok' => false, 'error' => 'That is already the website address.'];
        }
        if (!is_writable(SLATE_ROOT . '/config.php')) {
            return ['ok' => false, 'error' => 'config.php is not writable by PHP, so the address cannot be changed here. Change "url" in config.php by FTP.'];
        }
        @set_time_limit(0);
        $check = self::check($new);
        if (!$check['ok'] && !$force) {
            return ['ok' => false, 'error' => $check['message'], 'check' => $check];
        }
        $backup = '';
        $changed = 0;
        if ($links) {
            $b = Backup::create(false, 'Before changing the address to ' . $new);
            if (!$b['ok']) {
                return ['ok' => false, 'error' => 'Could not make a safety backup first, nothing was changed: ' . $b['error']];
            }
            $backup = basename($b['files'][0]);
            $changed = self::replace($old, $new);
        }
        $mode = !$redirect || !$check['ok'] ? null : ($check['https'] || !str_starts_with($new, 'https://') ? 'all' : 'host');
        if ($err = AdminAccess::setConfigValues(['url' => $new, 'redirect_to_url' => $mode])) {
            return ['ok' => false, 'error' => $err];
        }
        self::remember($old);
        Options::set(self::KNOWN, $new);
        self::schedule(); // links to still earlier addresses and copies of the site follow on the next scheduled run
        PageCache::clear();
        log_activity('site_url_changed', "$old → $new" . ($links ? " ($changed rows updated)" : ''));
        Hooks::action('site_url_changed', $old, $new);
        return ['ok' => true, 'changed' => $changed, 'backup' => $backup, 'redirect' => (string)$mode, 'check' => $check];
    }

    /** Earlier addresses of this site (newest first). */
    public static function history(): array
    {
        return array_values(array_filter((array)(Options::get(self::HISTORY) ?: []), static fn($u) => is_string($u) && !self::isCurrent($u)));
    }

    /** Add an earlier address to the history (the current one never). */
    public static function remember(string $old): void
    {
        $old = self::normalize($old);
        if ($old === null || self::isCurrent($old)) {
            return;
        }
        $list = array_values(array_unique(array_merge([$old], self::history())));
        Options::set(self::HISTORY, array_slice($list, 0, 25));
    }

    /** Run the automatic check on the next scheduled run. */
    public static function schedule(): void
    {
        Options::set(self::STATE, ['due' => true] + (array)(Options::get(self::STATE) ?: []));
    }

    /** The last automatic check: at, fixed [old => rows], backup, error. */
    public static function state(): array
    {
        return (array)(Options::get(self::STATE) ?: []);
    }

    /**
     * Scheduled job (every few minutes, almost always a no-op): when the address differs from the one seen last time,
     * however it changed (dashboard, config.php, a site restored on another domain), remember the old one and fix links;
     * otherwise a full check once a week, which also catches content imported from a copy of this site.
     */
    public static function cron(): void
    {
        $cur = self::current();
        $known = (string)Options::get(self::KNOWN, '');
        $state = self::state();
        if ($known !== $cur) {
            if ($known !== '') {
                self::remember($known);
            }
            Options::set(self::KNOWN, $cur);
        }
        if ($known !== $cur || !empty($state['due']) || time() - (int)($state['at'] ?? 0) >= self::RECHECK) {
            self::autoFix();
        }
    }

    /**
     * Point links from every earlier address, the www/non-www form of this one and copies of the site found in the
     * content to the current address. One backup first, only when something will change.
     * @return array{at:int, fixed:array<string,int>, backup?:string, error?:string}
     */
    public static function autoFix(): array
    {
        @set_time_limit(0);
        $cur = self::current();
        $host = strtolower((string)parse_url($cur, PHP_URL_HOST));
        $alt = str_starts_with($host, 'www.') ? substr($host, 4) : 'www.' . $host;
        $candidates = array_merge(self::history(), self::detectOld(), $alt === 'www.localhost' || filter_var($host, FILTER_VALIDATE_IP) ? [] : [
            (string)preg_replace('#^(https?://)' . preg_quote($host, '#') . '#i', '$1' . $alt, $cur)]);
        $todo = [];
        foreach (array_unique($candidates) as $old) {
            if (($old = self::normalize($old)) === null || self::isCurrent($old)) {
                continue;
            }
            // A quick count, or an exact dry run when the old host is part of the current one (example.com in www.example.com).
            if (str_contains(self::needle(self::current()), self::needle($old)) ? self::rewrite($old, $cur, true)['total'] : self::scan($old)['total']) {
                $todo[] = $old;
            }
        }
        $state = ['at' => time(), 'due' => false, 'fixed' => []];
        if ($todo) {
            $b = Backup::create(false, 'Before pointing links to earlier addresses at ' . $cur);
            if (!$b['ok']) {
                $state['error'] = 'Links to earlier addresses were found but not changed, because no backup could be made first: ' . $b['error'];
                ErrorLog::capture(['type' => 'warning', 'message' => $state['error'], 'file' => __FILE__, 'line' => __LINE__]);
            } else {
                $state['backup'] = basename($b['files'][0]);
                foreach ($todo as $old) {
                    if ($n = self::rewrite($old, $cur, false)['total']) {
                        $state['fixed'][$old] = $n;
                    }
                }
                if ($state['fixed']) {
                    PageCache::clear();
                    log_activity('site_old_links_replaced', implode(', ', array_map(static fn($o, $n) => "$o ($n)", array_keys($state['fixed']), $state['fixed'])) . " → $cur");
                }
            }
        }
        if (!$state['fixed'] && !isset($state['error'])) {
            $prev = self::state(); // keep the last real result on screen
            $state += array_intersect_key($prev, ['last_fixed' => 1, 'last_fixed_at' => 1, 'last_backup' => 1]);
        } else {
            $state += ['last_fixed' => $state['fixed'], 'last_fixed_at' => $state['at'], 'last_backup' => $state['backup'] ?? ''];
        }
        Options::set(self::STATE, $state);
        return $state;
    }

    /**
     * Other host names that are copies of this site (a staging or migration copy, an old domain nobody recorded): most
     * of their links point at this site's own posts or uploads. Needs at least 3 such links and 80% of the host's
     * links (home page links aside), so an ordinary external site never qualifies.
     * @return list<string> e.g. ["https://old-copy.example.com"]
     */
    public static function detectOld(): array
    {
        $host = strtolower((string)parse_url(self::current(), PHP_URL_HOST));
        $bare = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        $skip = array_flip(array_filter([$host, $bare, 'www.' . $bare, AdminAccess::adminHost()]));
        $slugs = array_flip(array_map('strval', DB::col("SELECT slug FROM {{posts}} WHERE status = 'publish'")));
        $hosts = [];
        $last = 0;
        do {
            $rows = DB::all('SELECT id, content, seo FROM {{posts}} WHERE id > :id ORDER BY id LIMIT 200', ['id' => $last]);
            foreach ($rows as $r) {
                $last = (int)$r['id'];
                $text = str_replace(['\\\\\\/', '\\/'], '/', (string)$r['content'] . ' ' . (string)$r['seo']);
                if (!str_contains($text, '://') || !preg_match_all('#https?://([a-z0-9-]+(?:\.[a-z0-9-]+)+)(/[^\s"\'<>?\\\\]*)?#i', $text, $m, PREG_SET_ORDER)) {
                    continue;
                }
                foreach ($m as $hit) {
                    $h = strtolower($hit[1]);
                    $path = (string)preg_replace('/#.*$/', '', $hit[2] ?? '');
                    if (isset($skip[$h]) || trim($path, '/') === '' || (!isset($hosts[$h]) && count($hosts) >= 5000)) {
                        continue;
                    }
                    $seg = basename(rtrim($path, '/'));
                    $own = preg_match('#^/(content|wp-content)/uploads/#', $path) || isset($slugs[$seg]);
                    $hosts[$h] ??= [0, 0];
                    $hosts[$h][0]++;
                    $hosts[$h][1] += $own ? 1 : 0;
                }
            }
        } while (count($rows) === 200);
        $out = [];
        foreach ($hosts as $h => [$links, $own]) {
            if ($own >= 3 && $own >= 0.8 * $links) {
                $out[] = 'https://' . $h;
            }
        }
        return $out;
    }

    /**
     * The site title changed: stored SEO titles, descriptions, social titles and schema of content and terms, and the
     * site-wide SEO texts that still name the site by the old title, use the new one. Body text is left as written.
     * Returns the number of rows changed.
     */
    public static function renameSite(string $old, string $new): int
    {
        $old = trim($old);
        $new = trim($new);
        if (mb_strlen($old) < 3 || $new === '' || $old === $new) {
            return 0;
        }
        $re = '/(?<![\p{L}\p{N}])' . preg_quote($old, '/') . '(?![\p{L}\p{N}])/u';
        $walk = static function ($v) use (&$walk, $re, $new) {
            if (is_array($v)) {
                return array_map($walk, $v);
            }
            if (!is_string($v)) {
                return $v;
            }
            $t = ltrim($v);
            if (($t[0] ?? '') === '{' || ($t[0] ?? '') === '[') {
                $j = json_decode($v, true);
                if (is_array($j)) {
                    return json_encode($walk($j), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }
            return (string)preg_replace($re, str_replace(['\\', '$'], ['\\\\', '\\$'], $new), $v);
        };
        $changed = 0;
        $like = '%' . $old . '%'; // a preselection: a % or _ in the name only lets a few more rows through
        foreach (['posts', 'terms'] as $table) {
            foreach (DB::all('SELECT id, seo FROM {{' . $table . '}} WHERE seo LIKE :q', ['q' => $like]) as $r) {
                $seo = json_decode((string)$r['seo'], true);
                if (!is_array($seo)) {
                    continue;
                }
                $next = $walk($seo);
                if ($next !== $seo) {
                    DB::update($table, ['seo' => json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)], ['id' => $r['id']]);
                    $changed++;
                }
            }
        }
        foreach (['seo_schema_name', 'seo_home_title', 'seo_home_description', 'seo_title_template'] as $key) {
            $v = Options::get($key);
            if (is_string($v) && ($n = $walk($v)) !== $v) {
                Options::set($key, $n);
                $changed++;
            }
        }
        if ($changed) {
            PageCache::clear();
        }
        log_activity('site_renamed', "$old → $new" . ($changed ? " ($changed SEO entries updated)" : ''));
        return $changed;
    }

    /** $url is the current address, or a part of it (the same host with a shorter path). */
    private static function isCurrent(string $url): bool
    {
        return str_starts_with(self::needle(self::current()) . '/', self::needle($url) . '/');
    }

    /**
     * Front controller, before anything else (config only, no database): send requests on another host (old domain,
     * www/non-www, hosting aliases) or over http to the website address. The dashboard's private host, certificate
     * checks (/.well-known/) and address checks are left alone.
     */
    public static function canonicalRedirect(): void
    {
        $mode = defined('SLATE_CONFIG') ? (string)(SLATE_CONFIG['redirect_to_url'] ?? '') : '';
        if ($mode === '' || PHP_SAPI === 'cli' || !isset($_SERVER['HTTP_HOST'])) {
            return;
        }
        $want = parse_url((string)(SLATE_CONFIG['url'] ?? ''));
        if (empty($want['host'])) {
            return;
        }
        $wantHost = strtolower($want['host'] . (isset($want['port']) ? ':' . $want['port'] : ''));
        $host = strtolower((string)$_SERVER['HTTP_HOST']);
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string)parse_url($uri, PHP_URL_PATH);
        if (str_contains($path, '/.well-known/') || str_contains($path, AdminAccess::PROBE_PATH) || preg_replace('/:\d+$/', '', $host) === AdminAccess::adminHost()) {
            return;
        }
        $wrongHost = $host !== $wantHost;
        $wrongScheme = $mode === 'all' && ($want['scheme'] ?? '') === 'https' && !is_https();
        if ($wrongHost || $wrongScheme) {
            header('Location: ' . $want['scheme'] . '://' . $wantHost . $uri, true, in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true) ? 301 : 308);
            header('Cache-Control: max-age=3600');
            exit;
        }
    }

    // ------------------------------------------------------------------ helpers

    /** The part every stored form of the address contains: host and path, lower case ("example.com/blog"). */
    private static function needle(string $url): string
    {
        return strtolower((string)preg_replace('#^https?://#i', '', rtrim($url, '/')));
    }

    /** Patterns for the address with either scheme, written plainly or JSON-escaped once or twice (https:\/\/…), not longer host names. */
    private static function pairs(string $old, string $new): array
    {
        $bare = preg_replace('#^https?://#i', '', rtrim($old, '/'));
        $new = rtrim($new, '/');
        if ($bare === '' || "https://$bare" === $new && "http://$bare" === $new) {
            return [[], []];
        }
        $pat = $rep = [];
        foreach (["https://$bare", "http://$bare"] as $f) {
            foreach (['/', '\/', '\\\\\\/'] as $slash) { // plain, JSON-escaped, and JSON inside JSON (schema kept in SEO data)
                $pat[] = '/' . preg_quote(str_replace('/', $slash, $f), '/') . '(?![\w-]|\.[a-z0-9])/i';
                $rep[] = str_replace(['\\', '$'], ['\\\\', '\$'], str_replace('/', $slash, $new));
            }
        }
        return [$pat, $rep];
    }

    /** [table, short name, primary key columns, text columns] of every table that holds content. */
    private static function targets(): array
    {
        $out = [];
        $sqlite = DB::$driver === 'sqlite';
        foreach (Backup::tables() as $table) {
            $short = substr((string)$table, strlen(DB::$prefix));
            if (in_array($short, self::SKIP, true)) {
                continue;
            }
            $pk = $cols = [];
            if ($sqlite) {
                foreach (DB::all('PRAGMA table_info(' . self::q($table) . ')') as $c) {
                    if ((int)$c['pk'] > 0) {
                        $pk[(int)$c['pk']] = $c['name'];
                    }
                    if (preg_match('/char|text|clob|json/i', (string)$c['type']) || (string)$c['type'] === '') {
                        $cols[] = $c['name'];
                    }
                }
                ksort($pk);
            } else {
                foreach (DB::all('SHOW COLUMNS FROM ' . self::q($table)) as $c) {
                    if ($c['Key'] === 'PRI') {
                        $pk[] = $c['Field'];
                    }
                    if (preg_match('/char|text|json/i', (string)$c['Type'])) {
                        $cols[] = $c['Field'];
                    }
                }
            }
            $pk = array_values($pk);
            $cols = array_values(array_diff($cols, $pk, ['password', 'token_hash', 'totp_secret']));
            if ($pk && $cols) {
                $out[] = [$table, $short, $pk, $cols];
            }
        }
        return $out;
    }

    /**
     * "(LOWER(a) LIKE :n0 OR LOWER(b) LIKE :n1)" and its parameters (each placeholder once: native prepares). The
     * options that record earlier addresses are never rewritten (they would lose what they remember).
     */
    private static function where(array $cols, string $needle, string $short = ''): array
    {
        $params = [];
        $sql = [];
        foreach (array_values($cols) as $i => $c) {
            $sql[] = 'LOWER(' . self::q($c) . ') LIKE :n' . $i;
            $params['n' . $i] = '%' . $needle . '%';
        }
        $own = $short === 'options' ? ' AND ' . self::q('name') . " NOT IN ('" . implode("', '", [self::HISTORY, self::KNOWN, self::STATE]) . "')" : '';
        return ['(' . implode(' OR ', $sql) . ')' . $own, $params];
    }

    private static function q(string $id): string
    {
        return DB::$driver === 'sqlite' ? '"' . str_replace('"', '""', $id) . '"' : '`' . str_replace('`', '``', $id) . '`';
    }
}
