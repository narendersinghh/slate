<?php
declare(strict_types=1);

namespace Slate;

/** Media library: uploads, optimization, metadata, URLs. */
final class Media
{
    private static array $cache = [];

    /** Extensions that are never accepted, regardless of settings. */
    private const BLOCKED = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'phar', 'phps', 'cgi', 'pl', 'py', 'sh', 'exe', 'bat', 'cmd',
        'js', 'mjs', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'htaccess', 'htpasswd', 'ini', 'asp', 'aspx', 'jsp'];

    public static function find(int $id): ?array
    {
        if (!$id) {
            return null;
        }
        if (!array_key_exists($id, self::$cache)) {
            self::$cache[$id] = DB::row('SELECT * FROM {{media}} WHERE id = :id', ['id' => $id]);
        }
        return self::$cache[$id];
    }

    public static function prime(array $ids): void
    {
        $ids = array_diff(array_unique(array_filter(array_map('intval', $ids))), array_keys(self::$cache));
        if (!$ids) {
            return;
        }
        [$in, $params] = DB::in($ids);
        foreach (DB::all("SELECT * FROM {{media}} WHERE id IN ($in)", $params) as $row) {
            self::$cache[(int)$row['id']] = $row;
        }
    }

    public static function url(array|int|null $media, string $size = 'full'): string
    {
        if (is_int($media)) {
            $media = self::find($media);
        }
        if (!$media) {
            return '';
        }
        $path = $size === 'thumb' && $media['thumb_path'] ? $media['thumb_path'] : $media['path'];
        return url('content/uploads/' . $path);
    }

    public static function isImage(array $media): bool
    {
        return str_starts_with((string)$media['mime'], 'image/');
    }

    /**
     * Handle one entry of $_FILES.
     * @return array{ok:bool, media?:array, error?:string}
     */
    public static function upload(array $file, bool $trustedLocal = false): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => self::uploadError((int)($file['error'] ?? 4))];
        }
        $tmp = (string)$file['tmp_name'];
        if (!$trustedLocal && !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'Invalid upload.'];
        }
        $maxBytes = (int)Options::get('media_max_upload_mb', 20) * 1024 * 1024;
        $size = (int)filesize($tmp);
        if ($size > $maxBytes) {
            return ['ok' => false, 'error' => 'File is larger than the ' . Options::get('media_max_upload_mb', 20) . ' MB limit.'];
        }
        $original = (string)$file['name'];
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $allowed = array_filter(array_map('trim', explode(',', strtolower((string)Options::get('media_allowed')))));
        // Web fonts are always accepted when the file really is one (Appearance › Fonts, save_font_family).
        $font = in_array($ext, Fonts::EXT, true) && Fonts::isFontFile($tmp) === $ext;
        if (!$ext || in_array($ext, self::BLOCKED, true) || (!in_array($ext, $allowed, true) && !$font)) {
            return ['ok' => false, 'error' => "Files of type .$ext are not allowed."];
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: 'application/octet-stream';
        if (in_array($ext, Fonts::EXT, true) && !$font || self::mimeMismatch($ext, $mime)) {
            return ['ok' => false, 'error' => 'The file contents do not match its extension.'];
        }

        $sub = gmdate('Y/m');
        $dir = SLATE_UPLOADS . '/' . $sub;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'Could not create the upload folder. Check permissions of content/uploads.'];
        }
        $baseName = Options::get('media_rename_seo', true)
            ? slugify(pathinfo($original, PATHINFO_FILENAME))
            : preg_replace('/[^A-Za-z0-9._-]/', '-', pathinfo($original, PATHINFO_FILENAME));
        $baseName = self::uniqueBase($dir, substr((string)$baseName, 0, 80) ?: 'file');

        $width = $height = null;
        $finalPath = null;
        $finalMime = $mime;

        if (Options::get('media_optimize', true) && in_array($mime, ImageOptimizer::RASTER, true)) {
            $result = ImageOptimizer::process($tmp, $dir . '/' . $baseName, $mime);
            if ($result) {
                $finalPath = $result['path'];
                $finalMime = $result['mime'];
                $width = $result['width'];
                $height = $result['height'];
            }
        }
        if (!$finalPath) {
            $finalPath = $dir . '/' . $baseName . '.' . $ext;
            $moved = $trustedLocal ? copy($tmp, $finalPath) : move_uploaded_file($tmp, $finalPath);
            if (!$moved) {
                return ['ok' => false, 'error' => 'Could not save the file.'];
            }
            if (str_starts_with($mime, 'image/') && ($info = @getimagesize($finalPath))) {
                [$width, $height] = $info;
            }
        } elseif (!$trustedLocal) {
            @unlink($tmp);
        }
        @chmod($finalPath, 0644);

        [$thumb, $sizes] = str_starts_with($finalMime, 'image/') && $finalMime !== 'image/svg+xml' && $width
            ? self::makeSizes($sub . '/' . basename($finalPath), (int)$width, (int)$height) : [null, null];

        $title = ucfirst(trim(str_replace(['-', '_'], ' ', pathinfo($original, PATHINFO_FILENAME))));
        $id = DB::insert('media', [
            'path' => $sub . '/' . basename($finalPath),
            'thumb_path' => $thumb,
            'sizes' => $sizes,
            'original_name' => mb_substr($original, 0, 255),
            'mime' => $finalMime,
            'size' => (int)filesize($finalPath),
            'original_size' => $size,
            'width' => $width,
            'height' => $height,
            'alt' => '',
            'title' => mb_substr($title, 0, 255),
            'caption' => '',
            'uploaded_by' => Auth::id() ?: null,
            'created_at' => now(),
        ]);
        Hooks::action('media_uploaded', $id);
        return ['ok' => true, 'media' => self::find($id)];
    }

    private static function mimeMismatch(string $ext, string $mime): bool
    {
        $imageExt = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];
        if (in_array($ext, $imageExt, true)) {
            return !str_starts_with($mime, 'image/') || $mime === 'image/svg+xml';
        }
        // Never accept anything the server could interpret as code.
        return in_array($mime, ['text/x-php', 'application/x-php', 'application/x-httpd-php', 'text/html', 'image/svg+xml', 'application/javascript', 'text/javascript'], true);
    }

    private static function uniqueBase(string $dir, string $base): string
    {
        $candidate = $base;
        $n = 2;
        while (glob($dir . '/' . $candidate . '.*')) {
            $candidate = $base . '-' . $n++;
        }
        return $candidate;
    }

    private static function uploadError(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file exceeds the server upload limit (' . ini_get('upload_max_filesize') . ').',
            UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
            default => 'Upload failed (code ' . $code . ').',
        };
    }

    /** Update metadata. Supplying a new "filename" renames the file on disk (SEO-friendly image URLs). */
    public static function update(int $id, array $data): ?string
    {
        $m = self::find($id);
        if (!$m) {
            return 'Media not found.';
        }
        $row = [
            'alt' => mb_substr(trim(strip_tags((string)($data['alt'] ?? $m['alt']))), 0, 255),
            'title' => mb_substr(trim(strip_tags((string)($data['title'] ?? $m['title']))), 0, 255),
            'caption' => trim(strip_tags((string)($data['caption'] ?? $m['caption']))),
        ];
        if (array_key_exists('rights', $data)) {
            $row['rights'] = self::cleanRights($data['rights'], self::rights($m));
        }
        $newName = isset($data['filename']) ? slugify((string)$data['filename']) : '';
        $currentName = pathinfo($m['path'], PATHINFO_FILENAME);
        if ($newName !== '' && $newName !== $currentName) {
            $dir = dirname(SLATE_UPLOADS . '/' . $m['path']);
            $ext = pathinfo($m['path'], PATHINFO_EXTENSION);
            $newName = self::uniqueBase($dir, $newName);
            $sub = dirname($m['path']);
            if (!@rename(SLATE_UPLOADS . '/' . $m['path'], $dir . '/' . $newName . '.' . $ext)) {
                return 'Could not rename the file.';
            }
            $oldUrl = url('content/uploads/' . $m['path']);
            $row['path'] = $sub . '/' . $newName . '.' . $ext;
            // The smaller copies follow: "old-800.webp" becomes "new-800.webp".
            $move = static function (string $p) use ($dir, $sub, $currentName, $newName): string {
                $to = $newName . substr(basename($p), strlen($currentName));
                return str_starts_with(basename($p), $currentName) && @rename(SLATE_UPLOADS . '/' . $p, $dir . '/' . $to) ? $sub . '/' . $to : $p;
            };
            if ($m['thumb_path']) {
                $row['thumb_path'] = $move($m['thumb_path']);
            }
            if ($s = self::sizeRecord($m)) {
                foreach ($s['list'] as &$c) {
                    $c['path'] = $c['path'] === $m['thumb_path'] ? $row['thumb_path'] : $move($c['path']);
                    if (!empty($c['avif'])) {
                        $c['avif'] = $move($c['avif']);
                    }
                }
                unset($c);
                $row['sizes'] = json_encode($s, JSON_UNESCAPED_SLASHES);
            }
            // Update references inside content so nothing breaks.
            DB::query('UPDATE {{posts}} SET content = REPLACE(content, :old, :new) WHERE content LIKE :like', [
                'old' => $oldUrl, 'new' => url('content/uploads/' . $row['path']), 'like' => '%' . $oldUrl . '%',
            ]);
        }
        DB::update('media', $row, ['id' => $id]);
        unset(self::$cache[$id]);
        PageCache::clear();
        return null;
    }

    public static function delete(int $id): void
    {
        $m = self::find($id);
        if (!$m) {
            return;
        }
        foreach (self::files($m) as $p) {
            if ($p) {
                $full = realpath(SLATE_UPLOADS . '/' . $p);
                if ($full && str_starts_with($full, realpath(SLATE_UPLOADS))) {
                    @unlink($full);
                }
            }
        }
        DB::delete('media', ['id' => $id]);
        DB::query('UPDATE {{posts}} SET featured_media_id = NULL WHERE featured_media_id = :id', ['id' => $id]);
        unset(self::$cache[$id]);
        PageCache::clear();
    }

    public static function list(int $page = 1, string $search = '', string $kind = '', int $perPage = 40, bool $fresh = false): array
    {
        $where = ['1=1'];
        $params = [];
        if ($search !== '') {
            $where[] = '(title LIKE :q OR original_name LIKE :q2 OR alt LIKE :q3)';
            $params['q'] = $params['q2'] = $params['q3'] = '%' . $search . '%';
        }
        if ($kind === 'image') {
            $where[] = "mime LIKE 'image/%'";
        } elseif ($kind === 'video') {
            $where[] = "mime LIKE 'video/%'";
        } elseif ($kind === 'document') {
            $where[] = "mime NOT LIKE 'image/%' AND mime NOT LIKE 'video/%'";
        } elseif ($kind === 'noalt') {
            $where[] = "mime LIKE 'image/%' AND alt = ''";
        } elseif ($kind === 'unused') {
            return self::listUnused($page, $search, $perPage, $fresh);
        }
        $w = implode(' AND ', $where);
        $total = (int)DB::val("SELECT COUNT(*) FROM {{media}} WHERE $w", $params);
        $offset = (max(1, $page) - 1) * $perPage;
        $items = DB::all("SELECT * FROM {{media}} WHERE $w ORDER BY id DESC LIMIT $perPage OFFSET $offset", $params);
        return ['items' => array_map([self::class, 'toJson'], $items), 'total' => $total, 'pages' => max(1, (int)ceil($total / $perPage))];
    }

    /** Images used nowhere on the site (MediaUsage), newest first. Page 1 scans again; later pages reuse that scan for 5 minutes. */
    private static function listUnused(int $page, string $search, int $perPage, bool $fresh): array
    {
        $ids = MediaUsage::unusedImageIds($fresh || $page <= 1);
        $rows = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            [$in, $params] = DB::in($chunk);
            $sql = "SELECT * FROM {{media}} WHERE id IN ($in)";
            if ($search !== '') {
                $sql .= ' AND (title LIKE :q OR original_name LIKE :q2 OR alt LIKE :q3)';
                $params['q'] = $params['q2'] = $params['q3'] = '%' . $search . '%';
            }
            foreach (DB::all($sql, $params) as $r) {
                $rows[(int)$r['id']] = $r;
            }
        }
        krsort($rows);
        $total = count($rows);
        $size = array_sum(array_map(static fn($r) => (int)$r['size'], $rows));
        $items = array_slice(array_values($rows), (max(1, $page) - 1) * $perPage, $perPage);
        return ['items' => array_map([self::class, 'toJson'], $items), 'total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)),
            'ids' => array_keys($rows), 'size' => $size, 'size_h' => format_bytes($size)];
    }

    /**
     * Delete images that are used nowhere. Usage is checked again right now (never from an earlier list), so an image
     * that was put into content meanwhile is kept. $ids: the chosen items, or null for every unused image.
     * Each file deleted gets an activity log entry ("media_deleted_unused"), plus one summary entry.
     * @return array{deleted:int, kept:int, size:int, kept_ids:int[]}
     */
    public static function deleteUnused(?array $ids, int $limit = 500): array
    {
        $unused = array_flip(MediaUsage::unusedImageIds(true));
        $wanted = $ids === null ? array_keys($unused) : array_values(array_unique(array_filter(array_map('intval', $ids))));
        $deleted = $size = 0;
        $kept = [];
        foreach (array_slice($wanted, 0, $limit) as $id) {
            $m = self::find($id);
            if (!$m) {
                continue;
            }
            if (!isset($unused[$id]) || !self::isImage($m)) {
                $kept[] = $id;
                continue;
            }
            self::delete($id);
            $deleted++;
            $size += (int)$m['size'];
            log_activity('media_deleted_unused', '#' . $id . ' ' . $m['path']);
        }
        if ($deleted) {
            log_activity('media_unused_cleanup', $deleted . ' unused image' . ($deleted === 1 ? '' : 's') . ' deleted (' . format_bytes($size) . ')'
                . ($kept ? ', ' . count($kept) . ' kept because they are in use' : ''));
        }
        MediaUsage::forgetCache();
        Hooks::action('media_unused_deleted', $deleted, $kept);
        return ['deleted' => $deleted, 'kept' => count($kept), 'size' => $size, 'kept_ids' => $kept,
            'more' => max(0, count($wanted) - $limit)];
    }

    /**
     * Write a ZIP of the stored files (full size, as served; thumbnails are rebuilt on upload) plus manifest.csv with
     * id, path, title, alt text and caption, so a file can be uploaded again with its details. Returns the temp file path.
     */
    public static function zip(array $ids): string|false
    {
        if (!class_exists(\ZipArchive::class)) {
            return false;
        }
        $file = tempnam(sys_get_temp_dir(), 'slate-media-');
        $zip = new \ZipArchive();
        if ($file === false || $zip->open($file, \ZipArchive::OVERWRITE) !== true) {
            return false;
        }
        $csv = fopen('php://temp', 'w+');
        fputcsv($csv, ['id', 'file', 'original_name', 'title', 'alt', 'caption', 'width', 'height', 'uploaded']);
        $root = realpath(SLATE_UPLOADS);
        self::prime($ids);
        foreach ($ids as $id) {
            $m = self::find((int)$id);
            $full = $m ? realpath(SLATE_UPLOADS . '/' . $m['path']) : false;
            if (!$full || !$root || !str_starts_with($full, $root) || !is_file($full)) {
                continue;
            }
            $zip->addFile($full, $m['path']);
            fputcsv($csv, [$m['id'], $m['path'], $m['original_name'], $m['title'], $m['alt'], (string)$m['caption'], $m['width'], $m['height'], $m['created_at']]);
        }
        rewind($csv);
        $zip->addFromString('manifest.csv', (string)stream_get_contents($csv));
        fclose($csv);
        return $zip->close() ? $file : false;
    }

    // ------------------------------------------------------------------ picture sizes

    /** Longest sides of the smaller copies made of each picture (Settings → Content & media), smallest first. */
    public static function sizeList(): array
    {
        $l = Options::get('media_sizes', '400, 800, 1200');
        $l = array_map('intval', is_array($l) ? $l : (preg_split('/[\s,]+/', (string)$l) ?: []));
        $l = array_values(array_unique(array_filter($l, static fn($n) => $n >= 100 && $n <= 4000)));
        sort($l);
        return array_slice($l, 0, 6) ?: [400];
    }

    /** Which copies the settings ask for: stored with each picture, so older pictures can be brought up to date. */
    public static function sizeSignature(): string
    {
        return implode(',', self::sizeList()) . (Options::get('media_avif', false) && ImageOptimizer::avif() ? ',avif' : '');
    }

    /** The stored record of a picture's copies: ['set' => signature, 'list' => [['w','h','path','avif'?], …]] or null. */
    private static function sizeRecord(array $m): ?array
    {
        $s = is_string($m['sizes'] ?? null) ? json_decode($m['sizes'], true) : null;
        return is_array($s) && is_array($s['list'] ?? null) ? $s : null;
    }

    /**
     * The smaller copies of a picture, narrowest first: [['w' => 267, 'h' => 400, 'path' => …, 'avif' => …?], …].
     * Pictures from before sizes were stored have only their thumbnail, with its real width worked out.
     */
    public static function sizes(array $m): array
    {
        if ($s = self::sizeRecord($m)) {
            return $s['list'];
        }
        if (!empty($m['thumb_path']) && $m['width'] && $m['height']) {
            $edge = (int)Options::get('media_thumb_size', 400);
            $k = min(1, $edge / max((int)$m['width'], (int)$m['height']));
            return [['w' => (int)round($m['width'] * $k), 'h' => (int)round($m['height'] * $k), 'path' => $m['thumb_path']]];
        }
        return [];
    }

    /** Every file of a media item: the picture, its thumbnail and copies. */
    public static function files(array $m): array
    {
        $out = [$m['path'], $m['thumb_path'] ?? null];
        foreach (self::sizeRecord($m)['list'] ?? [] as $c) {
            $out[] = $c['path'] ?? null;
            $out[] = $c['avif'] ?? null;
        }
        return array_values(array_unique(array_filter($out)));
    }

    /**
     * Make the copies of a picture (stored at $rel, under uploads) that are smaller than it: WebP (or JPEG), plus AVIF when
     * turned on. The smallest is the thumbnail. @return array{0: ?string, 1: ?string} thumbnail path and the JSON record
     */
    private static function makeSizes(string $rel, int $w, int $h): array
    {
        $file = SLATE_UPLOADS . '/' . $rel;
        $base = dirname($file) . '/' . pathinfo($file, PATHINFO_FILENAME);
        $avif = Options::get('media_avif', false) && ImageOptimizer::avif();
        $ext = function_exists('imagewebp') ? 'webp' : 'jpg';
        $jobs = [];
        foreach (self::sizeList() as $i => $edge) {
            if ($edge >= max($w, $h)) {
                break; // no copy as large as the picture itself
            }
            $jobs["$edge"] = ['path' => $base . ($i === 0 ? '-thumb' : '-' . $edge) . '.' . $ext, 'edge' => $edge];
            if ($avif) {
                $jobs["$edge-a"] = ['path' => $base . '-' . $edge . '.avif', 'edge' => $edge, 'mime' => 'image/avif'];
            }
        }
        $done = $jobs ? (ImageOptimizer::copies($file, $jobs, min(80, (int)Options::get('media_quality', 87))) ?? []) : [];
        $list = [];
        $dir = dirname($rel);
        foreach ($jobs as $k => $j) {
            if (!isset($done[$k]) || str_ends_with((string)$k, '-a')) {
                continue;
            }
            $c = ['w' => $done[$k]['w'], 'h' => $done[$k]['h'], 'path' => $dir . '/' . basename($j['path'])];
            if (isset($done["$k-a"])) {
                $c['avif'] = $dir . '/' . basename($jobs["$k-a"]['path']);
            }
            $list[] = $c;
        }
        return [$list[0]['path'] ?? null, json_encode(['set' => self::sizeSignature(), 'list' => $list], JSON_UNESCAPED_SLASHES)];
    }

    /** Make a picture's copies again (after the settings changed, or for pictures from before sizes existed). */
    public static function rebuildSizes(int $id): bool
    {
        $m = self::find($id);
        if (!$m || !str_starts_with((string)$m['mime'], 'image/') || $m['mime'] === 'image/svg+xml' || !$m['width'] || !is_file(SLATE_UPLOADS . '/' . $m['path'])) {
            return false;
        }
        $old = array_diff(self::files($m), [$m['path']]);
        [$thumb, $sizes] = self::makeSizes($m['path'], (int)$m['width'], (int)$m['height']);
        $new = [];
        foreach (json_decode((string)$sizes, true)['list'] ?? [] as $c) {
            $new[] = $c['path'];
            $new[] = $c['avif'] ?? null;
        }
        foreach (array_diff($old, array_filter($new)) as $p) {
            $full = realpath(SLATE_UPLOADS . '/' . $p);
            if ($full && str_starts_with($full, (string)realpath(SLATE_UPLOADS))) {
                @unlink($full);
            }
        }
        DB::update('media', ['thumb_path' => $thumb, 'sizes' => $sizes], ['id' => $id]);
        unset(self::$cache[$id]);
        return true;
    }

    /** How many pictures do not have the copies the settings ask for. */
    public static function missingSizes(): int
    {
        return (int)DB::val("SELECT COUNT(*) FROM {{media}} WHERE mime LIKE 'image/%' AND mime <> 'image/svg+xml' AND width IS NOT NULL AND (sizes IS NULL OR sizes NOT LIKE :s)",
            ['s' => '{"set":"' . self::sizeSignature() . '"%']);
    }

    /** Scheduled: bring older pictures up to date, a few at a time (about 20 seconds a run). */
    public static function cronSizes(): void
    {
        $until = microtime(true) + 20;
        $done = 0;
        $last = 0;
        do {
            $ids = DB::col("SELECT id FROM {{media}} WHERE id > :last AND mime LIKE 'image/%' AND mime <> 'image/svg+xml' AND width IS NOT NULL AND (sizes IS NULL OR sizes NOT LIKE :s) ORDER BY id LIMIT 20",
                ['last' => $last, 's' => '{"set":"' . self::sizeSignature() . '"%']);
            foreach ($ids as $id) {
                $last = (int)$id;
                if (!self::rebuildSizes((int)$id)) {
                    // A missing or broken file: mark it done so it is not tried again every run.
                    DB::update('media', ['sizes' => json_encode(['set' => self::sizeSignature(), 'list' => []])], ['id' => (int)$id]);
                }
                $done++;
                if (microtime(true) > $until) {
                    break 2;
                }
            }
        } while (count($ids) === 20);
        if ($done) {
            PageCache::clear();
        }
    }

    /**
     * srcset of a picture: its copies and the picture itself, each with its real width. '' when it has no copies.
     * $avif: the AVIF copies instead (for a <source type="image/avif">).
     */
    public static function srcset(array $m, bool $avif = false): string
    {
        $out = [];
        foreach (self::sizes($m) as $c) {
            if ($avif ? !empty($c['avif']) : true) {
                $out[] = url('content/uploads/' . ($avif ? $c['avif'] : $c['path'])) . ' ' . (int)$c['w'] . 'w';
            }
        }
        if (!$out || !$m['width']) {
            return '';
        }
        return implode(', ', $out) . ($avif ? '' : ', ' . self::url($m) . ' ' . (int)$m['width'] . 'w');
    }

    /** The URL of the copy that is at least $width wide (the picture itself when none is). */
    public static function urlFor(array $m, int $width): string
    {
        foreach (self::sizes($m) as $c) {
            if ((int)$c['w'] >= $width) {
                return url('content/uploads/' . $c['path']);
            }
        }
        return self::url($m);
    }

    // ------------------------------------------------------------------ copyright record (private)

    public const RIGHTS = ['source' => 'Source', 'author' => 'Photographer or creator', 'license' => 'License', 'checked' => 'Checked on', 'notes' => 'Notes'];

    /**
     * The private copyright record of a media item: where it came from, who made it, the license and when it was checked.
     * Seen only in the dashboard and through AI tools with media rights; never in the REST API, feeds or pages.
     */
    public static function rights(array $m): array
    {
        $r = is_string($m['rights'] ?? null) ? json_decode($m['rights'], true) : null;
        return array_merge(array_fill_keys(array_keys(self::RIGHTS), ''), is_array($r) ? array_intersect_key($r, self::RIGHTS) : []);
    }

    /** Clean a copyright record; keys not sent keep their value in $current. Stored as JSON, null when empty. */
    public static function cleanRights(mixed $in, array $current = []): ?string
    {
        $in = is_string($in) ? (json_decode($in, true) ?? []) : (array)$in;
        $r = array_merge(array_fill_keys(array_keys(self::RIGHTS), ''), $current);
        foreach (self::RIGHTS as $k => $_) {
            if (array_key_exists($k, $in)) {
                $v = trim(strip_tags((string)$in[$k]));
                $r[$k] = $k === 'checked' ? (self::validDate($v) ? $v : '') : mb_substr($v, 0, $k === 'notes' ? 2000 : 500);
            }
        }
        return array_filter($r, 'strlen') ? json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    }

    /** A real calendar date written YYYY-MM-DD. */
    public static function validDate(string $v): bool
    {
        return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $d) && checkdate((int)$d[2], (int)$d[3], (int)$d[1]);
    }

    public static function toJson(array $m): array
    {
        return [
            'rights' => self::rights($m),
            'copies' => array_map(static fn($c) => ['w' => (int)$c['w'], 'h' => (int)$c['h']], self::sizes($m)),
            'id' => (int)$m['id'],
            'url' => self::url($m),
            'absolute_url' => site_url('content/uploads/' . $m['path']),
            'thumb' => self::url($m, 'thumb'),
            'filename' => pathinfo($m['path'], PATHINFO_FILENAME),
            'ext' => pathinfo($m['path'], PATHINFO_EXTENSION),
            'original_name' => $m['original_name'],
            'mime' => $m['mime'],
            'is_image' => str_starts_with($m['mime'], 'image/'),
            'size' => (int)$m['size'],
            'size_h' => format_bytes((int)$m['size']),
            'original_size_h' => format_bytes((int)$m['original_size']),
            'saved' => $m['original_size'] > 0 ? max(0, (int)round(100 - $m['size'] / $m['original_size'] * 100)) : 0,
            'width' => $m['width'] ? (int)$m['width'] : null,
            'height' => $m['height'] ? (int)$m['height'] : null,
            'alt' => $m['alt'],
            'title' => $m['title'],
            'caption' => $m['caption'],
            'date' => local_date($m['created_at']),
        ];
    }
}
