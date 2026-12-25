<?php
declare(strict_types=1);

namespace Slate;

/**
 * Getting local files into the media library from AI apps.
 *
 * MCP tools only carry JSON, so an agent that has a file on the user's computer (not at a public URL) has two ways in:
 * - create_media_upload: a one-time upload link (single use, expires after 15 minutes by default) that the agent or
 *   the user sends the file to with curl or any HTTP client: POST /api/mcp/upload/{token}, multipart field "file" or
 *   the raw bytes as the body. The upload runs as the key's user and goes through Media::upload like any other.
 * - upload_media: the file inline as base64, for apps without a terminal (smaller limit, it travels in the JSON body).
 *
 * Tickets are small JSON files in content/cache/mcp/uploads named by the SHA-256 of the token (the token itself is
 * never stored), so no database change is needed.
 */
final class McpUpload
{
    public const TOKEN_PREFIX = 'slu_';
    public const DEFAULT_MINUTES = 15;
    public const MAX_MINUTES = 60;
    /** Largest file upload_media accepts (decoded). Base64 adds a third, and the MCP body limit is 12 MB. */
    public const INLINE_MAX = 8 * 1024 * 1024;

    /** File type by detected MIME type, to fix or add a missing extension. */
    public const BY_MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif',
        'application/pdf' => 'pdf', 'video/mp4' => 'mp4', 'video/webm' => 'webm', 'audio/mpeg' => 'mp3', 'text/plain' => 'txt', 'text/csv' => 'csv',
        'font/woff2' => 'woff2', 'font/woff' => 'woff', 'application/font-woff' => 'woff'];

    // ------------------------------------------------------------------ MCP tools

    public static function tools(): array
    {
        $rw = ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
        $meta = [
            'alt' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Alt text describing the image.'],
            'title' => ['type' => 'string', 'maxLength' => 255],
            'caption' => ['type' => 'string', 'maxLength' => 1000],
        ];
        return [
            'create_media_upload' => ['title' => 'Create a media upload link', 'annotations' => $rw, 'write' => true, 'cap' => 'upload_media',
                'handler' => [self::class, 'toolCreateMediaUpload'],
                'description' => 'For a file on the user\'s computer (no public URL): returns a one-time upload link. Send the file to it with curl '
                    . '(curl -F "file=@/path/to/photo.jpg" LINK), then use the id and url in the response like upload_media_from_url\'s. '
                    . 'The link works once, expires after 15 minutes (expires_minutes, max 60) and uploads as this key\'s user. '
                    . 'The file is optimised like any upload (WebP, resized); allowed file types and the size limit of the site apply.',
                'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                    'filename' => ['type' => 'string', 'maxLength' => 100, 'description' => 'SEO-friendly file name without extension, e.g. "clinic-reception". Default: the uploaded file\'s name.'],
                ] + $meta + [
                    'expires_minutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_MINUTES, 'description' => 'Default 15.'],
                ]]],
            'upload_media' => ['title' => 'Upload a media file', 'annotations' => $rw, 'write' => true, 'cap' => 'upload_media',
                'handler' => [self::class, 'toolUploadMedia'],
                'description' => 'Upload a file sent inline as base64 (up to 8 MB), for apps that cannot run curl. Prefer create_media_upload when a terminal is available '
                    . 'and upload_media_from_url for public URLs. Optimised like any upload (WebP, resized); allowed file types and the size limit of the site apply.',
                'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['data', 'filename'], 'properties' => [
                    'data' => ['type' => 'string', 'minLength' => 4, 'maxLength' => 11 * 1024 * 1024, 'description' => 'File contents as base64 (a data: URL is accepted too).'],
                    'filename' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'File name, ideally with its extension, e.g. "clinic-reception.jpg".'],
                ] + $meta]],
        ];
    }

    public static function toolCreateMediaUpload(array $a): array
    {
        Mcp::requireCap('upload_media', 'upload media');
        $dir = self::dir();
        if ($dir === null) {
            throw new ToolError('Could not create content/cache/mcp/uploads. Check the folder permissions.');
        }
        self::sweep($dir);
        $minutes = min(self::MAX_MINUTES, max(1, (int)($a['expires_minutes'] ?? self::DEFAULT_MINUTES)));
        $token = self::TOKEN_PREFIX . bin2hex(random_bytes(24));
        $expires = time() + $minutes * 60;
        $ticket = ['user_id' => Auth::id(), 'key_prefix' => Mcp::keyPrefix(), 'expires' => $expires,
            'filename' => trim((string)($a['filename'] ?? '')), 'alt' => $a['alt'] ?? null, 'title' => $a['title'] ?? null, 'caption' => $a['caption'] ?? null];
        if (file_put_contents(self::ticketPath($dir, $token), json_encode($ticket), LOCK_EX) === false) {
            throw new ToolError('Could not save the upload link.');
        }
        $url = site_url('api/mcp/upload/' . $token);
        log_activity('mcp_media_upload_link', $ticket['filename'] ?: 'file');
        return [
            'upload_url' => $url,
            'expires_at' => gmdate('c', $expires),
            'max_bytes' => self::maxBytes(),
            'max_size' => self::human(self::maxBytes()),
            'single_use' => true,
            'curl' => 'curl -sS -F "file=@/path/to/file.jpg" ' . escapeshellarg($url),
            'how' => 'POST the file as multipart form field "file" (or the raw bytes as the request body). The response is JSON with the new media id and url. '
                . 'If the upload is rejected (wrong type, too large) the link stays valid until it expires, so fix the file and send it again.',
        ];
    }

    public static function toolUploadMedia(array $a): array
    {
        Mcp::requireCap('upload_media', 'upload media');
        $data = trim((string)$a['data']);
        if (str_starts_with($data, 'data:')) {
            $comma = strpos($data, ',');
            if ($comma === false || !str_contains(substr($data, 0, $comma), ';base64')) {
                throw new ToolError('data: URLs must be base64 encoded.');
            }
            $data = substr($data, $comma + 1);
        }
        $data = preg_replace('/\s+/', '', $data);
        $data = strtr((string)$data, '-_', '+/'); // URL-safe base64 too
        $bytes = base64_decode($data, true);
        if ($bytes === false || $bytes === '') {
            throw new ToolError('data is not valid base64.');
        }
        $max = min(self::INLINE_MAX, self::maxBytes());
        if (strlen($bytes) > $max) {
            throw new ToolError('The file is ' . self::human(strlen($bytes)) . '; upload_media takes up to ' . self::human($max) . '. Use create_media_upload for larger files.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'slmcp');
        if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
            throw new ToolError('Could not create a temporary file.');
        }
        unset($bytes, $data);
        try {
            $res = self::store($tmp, (string)$a['filename'], $a);
        } finally {
            @unlink($tmp);
        }
        if (!$res['ok']) {
            throw new ToolError((string)$res['error']);
        }
        log_activity('mcp_media_uploaded', basename((string)$res['media']['path']));
        return ['uploaded' => true] + Mcp::media($res['media']);
    }

    // ------------------------------------------------------------------ shared pipeline

    /**
     * Save a local file into the media library through Media::upload (type checks, size limit, optimisation, thumbnail),
     * then set alt/title/caption. $name may carry an extension; when it is missing or wrong for the detected type it is fixed.
     * @return array{ok:bool, media?:array, error?:string}
     */
    public static function store(string $tmp, string $name, array $meta = [], ?string $fallbackName = null): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: 'application/octet-stream';
        $name = trim(rawurldecode($name));
        // Only a known file type counts as an extension, so "dr.anand-jasani" keeps its whole name.
        $known = array_merge(array_values(self::BY_MIME), ['jpeg'], Fonts::EXT, array_map('trim', explode(',', strtolower((string)Options::get('media_allowed')))));
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $base = $ext !== '' && in_array($ext, $known, true) ? pathinfo($name, PATHINFO_FILENAME) : $name;
        if ($base === $name) {
            $ext = $fallbackName !== null ? strtolower(pathinfo($fallbackName, PATHINFO_EXTENSION)) : '';
        }
        if (isset(self::BY_MIME[$mime]) && !in_array($ext, $mime === 'image/jpeg' ? ['jpg', 'jpeg'] : [self::BY_MIME[$mime]], true)) {
            $ext = self::BY_MIME[$mime];
        }
        if (trim($base) === '' && $fallbackName !== null) {
            $base = pathinfo($fallbackName, PATHINFO_FILENAME);
        }
        $slug = trim($base) !== '' ? slugify($base) : '';
        $res = Media::upload(['name' => mb_substr($slug ?: 'file', 0, 80) . ($ext !== '' ? ".$ext" : ''), 'tmp_name' => $tmp,
            'error' => UPLOAD_ERR_OK, 'size' => (int)filesize($tmp)], true);
        if (!$res['ok']) {
            return $res;
        }
        $fields = array_filter(['alt' => $meta['alt'] ?? null, 'title' => $meta['title'] ?? null, 'caption' => $meta['caption'] ?? null],
            static fn($v) => $v !== null && $v !== '');
        if ($fields) {
            Media::update((int)$res['media']['id'], $fields);
            $res['media'] = Media::find((int)$res['media']['id']) ?? $res['media'];
        }
        return $res;
    }

    // ------------------------------------------------------------------ upload endpoint

    /** POST /api/mcp/upload/{token}: receive one file for a ticket made by create_media_upload. */
    public static function handle(string $token): never
    {
        header_remove('X-Powered-By');
        header('X-Robots-Tag: noindex');
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        PageCache::skip();
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!Mcp::enabled()) {
            self::reply(404, ['error' => 'The MCP server is not enabled on this site.']);
        }
        if ($method !== 'POST' && $method !== 'PUT') {
            header('Allow: POST, PUT');
            self::reply(405, ['error' => 'Send the file with POST (multipart field "file" or the raw bytes as the body).']);
        }
        if (!preg_match('/^' . self::TOKEN_PREFIX . '[a-f0-9]{48}$/', $token) || ($dir = self::dir()) === null) {
            self::reply(404, ['error' => 'Unknown upload link.']);
        }
        $path = self::ticketPath($dir, $token);
        // Claim the ticket atomically so two requests cannot both use it.
        $claimed = $path . '.' . bin2hex(random_bytes(6)) . '.busy';
        if (!@rename($path, $claimed)) {
            self::reply(404, ['error' => 'This upload link was already used, has expired or does not exist. Ask for a new one (create_media_upload).']);
        }
        $ticket = json_decode((string)@file_get_contents($claimed), true);
        $release = static function (bool $keep) use ($claimed, $path, $ticket): void {
            if ($keep && is_array($ticket) && (int)$ticket['expires'] > time()) {
                @rename($claimed, $path);
            } else {
                @unlink($claimed);
            }
        };
        if (!is_array($ticket) || (int)($ticket['expires'] ?? 0) <= time()) {
            $release(false);
            self::reply(410, ['error' => 'This upload link has expired. Ask for a new one (create_media_upload).']);
        }
        // The key that made the link must still exist and its user must still be allowed to upload.
        $user = DB::row('SELECT * FROM {{users}} WHERE id = :id', ['id' => (int)$ticket['user_id']]);
        $key = ($ticket['key_prefix'] ?? '') !== '' ? DB::row('SELECT id FROM {{api_keys}} WHERE prefix = :p', ['p' => (string)$ticket['key_prefix']]) : null;
        if (!$user || $user['status'] !== 'active' || (($ticket['key_prefix'] ?? '') !== '' && !$key)) {
            $release(false);
            self::reply(403, ['error' => 'The key or user that created this link is no longer active.']);
        }
        Auth::actAs($user);
        if (!Auth::can('upload_media')) {
            $release(false);
            self::reply(403, ['error' => 'The user of this key is not allowed to upload media.']);
        }

        $max = self::maxBytes();
        $file = $_FILES['file'] ?? null;
        $tmp = null;
        $original = '';
        if (is_array($file) && !is_array($file['name'] ?? null)) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
                $release(true);
                $res = Media::upload($file); // returns the readable upload error
                self::reply(400, ['error' => (string)($res['error'] ?? 'Upload failed.')]);
            }
            $tmp = (string)$file['tmp_name'];
            $original = (string)$file['name'];
        } elseif (!$_FILES && !str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'multipart/')) {
            $tmp = tempnam(sys_get_temp_dir(), 'slmcp');
            $in = fopen('php://input', 'rb');
            $out = $tmp !== false ? fopen($tmp, 'wb') : false;
            if (!$in || !$out) {
                $release(true);
                self::reply(500, ['error' => 'Could not read the upload.']);
            }
            $copied = stream_copy_to_stream($in, $out, $max + 1);
            fclose($in);
            fclose($out);
            if ($copied > $max) {
                @unlink($tmp);
                $release(true);
                self::reply(413, ['error' => 'The file is larger than the ' . self::human($max) . ' limit.']);
            }
            if (!$copied) {
                @unlink($tmp);
                $release(true);
                self::reply(400, ['error' => 'No file received. Send it as multipart field "file" or as the request body.']);
            }
            $original = (string)($_GET['filename'] ?? $_SERVER['HTTP_X_FILENAME'] ?? '');
        } else {
            $release(true);
            self::reply(400, ['error' => 'No file received. Use the multipart field name "file" (curl -F "file=@photo.jpg" …).']);
        }

        try {
            $res = self::store($tmp, (string)($ticket['filename'] ?: $original), $ticket, $original ?: null);
        } finally {
            @unlink($tmp);
        }
        if (!$res['ok']) {
            $release(true);
            self::reply(422, ['error' => (string)$res['error']]);
        }
        $release(false);
        log_activity('mcp_media_uploaded', basename((string)$res['media']['path']));
        self::reply(201, ['uploaded' => true] + Mcp::media($res['media']));
    }

    // ------------------------------------------------------------------ helpers

    /** Largest upload the site accepts (media setting and PHP limits). */
    public static function maxBytes(): int
    {
        $limits = [max(1, (int)Options::get('media_max_upload_mb', 20)) * 1024 * 1024];
        foreach (['upload_max_filesize', 'post_max_size'] as $ini) {
            $b = self::iniBytes((string)ini_get($ini));
            if ($b > 0) {
                $limits[] = $b;
            }
        }
        return min($limits);
    }

    private static function iniBytes(string $v): int
    {
        $v = trim($v);
        if ($v === '' || !preg_match('/^(\d+)\s*([kmg]?)/i', $v, $m)) {
            return 0;
        }
        return (int)$m[1] * match (strtolower($m[2])) { 'g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10, default => 1 };
    }

    private static function human(int $bytes): string
    {
        return $bytes >= 1 << 20 ? round($bytes / (1 << 20), 1) . ' MB' : max(1, (int)round($bytes / 1024)) . ' KB';
    }

    private static function dir(): ?string
    {
        $dir = SLATE_CACHE . '/mcp/uploads';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return null;
        }
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Require all denied\n");
        }
        return $dir;
    }

    private static function ticketPath(string $dir, string $token): string
    {
        return $dir . '/' . hash('sha256', $token) . '.json';
    }

    /** Remove expired tickets and leftovers of interrupted uploads. */
    private static function sweep(string $dir): void
    {
        $now = time();
        foreach (glob($dir . '/*.json') ?: [] as $f) {
            $t = json_decode((string)@file_get_contents($f), true);
            if (!is_array($t) || (int)($t['expires'] ?? 0) <= $now) {
                @unlink($f);
            }
        }
        foreach (glob($dir . '/*.busy') ?: [] as $f) {
            if ($now - (int)@filemtime($f) > 3600) {
                @unlink($f);
            }
        }
    }

    private static function reply(int $status, array $body): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
        exit;
    }
}
