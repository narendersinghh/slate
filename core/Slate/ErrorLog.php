<?php
declare(strict_types=1);

namespace Slate;

/**
 * Error log (Logs › Error logs): PHP warnings, uncaught exceptions and fatal errors on the server, failures caught by
 * core (scheduled tasks, modules, the API and MCP), and JavaScript errors reported by the browsers of visitors and team
 * members. The same error is kept as ONE row with a counter (one per request), so a noisy error does not flood the log.
 * Rows are open until someone marks them resolved; a resolved error that happens again comes back as a new open row.
 *
 * Modules can record their own problems: log_error($throwable) or log_error('Stock sync failed', ['file' => …]).
 */
final class ErrorLog
{
    /** Browsers send JavaScript errors here (public, same-site only, rate limited). */
    public const PATH = '/__slate/js-error';

    public const TYPES = ['fatal' => 'Fatal error', 'exception' => 'Exception', 'conflict' => 'Code conflict', 'warning' => 'Warning',
        'notice' => 'Notice', 'deprecated' => 'Deprecated', 'js' => 'JavaScript error', 'promise' => 'Unhandled promise'];
    public const SOURCES = ['php' => 'Backend (server)', 'js' => 'Browser (JavaScript)'];
    public const AREAS = ['frontend' => 'Website', 'admin' => 'Dashboard', 'api' => 'API & AI apps', 'cron' => 'Scheduled task', 'cli' => 'Command line'];

    private const MAX_PER_REQUEST = 25;
    private const JS_NEW_PER_HOUR = 300;
    private const CONFLICT = '/Cannot redeclare|Cannot declare (class|interface|trait|enum)|already (been )?(declared|defined|in use)|name is already in use/i';
    private const FATAL = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR;

    /** Set while a scheduled task or command runs, so its errors are filed under that area. */
    public static ?string $area = null;
    private static bool $busy = false;
    private static array $seen = [];
    private static array $pending = [];
    private static ?array $counts = null;

    // ------------------------------------------------------------------ capturing (PHP)

    public static function register(): void
    {
        set_error_handler([self::class, 'onError']);
        set_exception_handler([self::class, 'onException']);
        register_shutdown_function([self::class, 'onShutdown']);
    }

    /** PHP warnings, notices and deprecations. Always returns false so PHP still writes them to content/slate-error.log. */
    public static function onError(int $no, string $message, string $file = '', int $line = 0): bool
    {
        if (!(error_reporting() & $no)) {
            return false; // silenced with @
        }
        $type = match (true) {
            (bool)($no & (E_WARNING | E_USER_WARNING | E_CORE_WARNING | E_COMPILE_WARNING)) => 'warning',
            (bool)($no & (E_DEPRECATED | E_USER_DEPRECATED)) => 'deprecated',
            (bool)($no & (E_USER_ERROR | E_RECOVERABLE_ERROR)) => 'fatal',
            default => 'notice',
        };
        if (in_array($type, ['notice', 'deprecated'], true) && !self::opt('error_log_notices', false)) {
            return false;
        }
        self::capture(['type' => $type, 'message' => $message, 'file' => $file, 'line' => $line,
            'trace' => self::trace(array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 15), 1))]);
        return false;
    }

    /** Anything thrown and never caught: record it, then show a short error page instead of a blank one. */
    public static function onException(\Throwable $e): void
    {
        self::exception($e);
        error_log('PHP Uncaught ' . $e);
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, (string)$e . "\n");
            exit(255);
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-store');
        }
        $detail = defined('SLATE_DEBUG') && SLATE_DEBUG ? '<pre style="white-space:pre-wrap;font-size:12px">' . e((string)$e) . '</pre>' : '';
        echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Error</title><div style="font:15px/1.5 system-ui,sans-serif;max-width:640px;margin:12vh auto;padding:0 20px">'
            . '<h1 style="font-size:22px">Something went wrong</h1><p>Please reload the page. The problem was recorded for the site team.</p>' . $detail . '</div>';
        exit(1);
    }

    /** Fatal errors (out of memory, parse errors, timeouts) only show up here. Also writes what was captured before the database connected. */
    public static function onShutdown(): void
    {
        $err = error_get_last();
        if ($err && ($err['type'] & self::FATAL)) {
            self::capture(['type' => 'fatal', 'message' => (string)$err['message'], 'file' => (string)$err['file'], 'line' => (int)$err['line']]);
        }
        if (self::$pending && DB::connected()) {
            $rows = self::$pending;
            self::$pending = [];
            foreach ($rows as $row) {
                self::guarded(static fn() => self::write($row));
            }
        }
    }

    /** Record a caught exception or error, e.g. a failing scheduled task. $context is put in front of the message. */
    public static function exception(\Throwable $e, string $context = ''): void
    {
        $type = $e instanceof \ErrorException ? 'warning' : ($e instanceof \Error ? 'fatal' : 'exception');
        self::capture(['type' => $type, 'message' => ($context !== '' ? $context . ': ' : '') . get_class($e) . ': ' . $e->getMessage(),
            'file' => $e->getFile(), 'line' => $e->getLine(), 'trace' => self::cleanTrace($e->getTraceAsString())]);
    }

    /** Record one error. Keys: type, message, file, line, trace; source (php|js), area, url, user_agent for browser reports. */
    public static function capture(array $e): void
    {
        if (self::$busy || count(self::$seen) >= self::MAX_PER_REQUEST || trim((string)($e['message'] ?? '')) === '') {
            return;
        }
        self::guarded(static function () use ($e): void {
            $row = self::row($e);
            if (isset(self::$seen[$row['hash']])) {
                return; // the same error again in this request (a loop): counted once
            }
            self::$seen[$row['hash']] = true;
            if (DB::connected()) {
                self::write($row);
            } else {
                self::$pending[] = $row;
            }
        });
    }

    private static function guarded(callable $fn): void
    {
        self::$busy = true;
        try {
            $fn();
        } catch (\Throwable) {
            // Logging must never break the page (no table yet, database gone…).
        } finally {
            self::$busy = false;
        }
    }

    private static function row(array $e): array
    {
        $source = ($e['source'] ?? 'php') === 'js' ? 'js' : 'php';
        $message = mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)$e['message'])), 0, 2000);
        $file = self::relative((string)($e['file'] ?? ''));
        $line = max(0, (int)($e['line'] ?? 0));
        $type = isset(self::TYPES[$e['type'] ?? '']) ? $e['type'] : ($source === 'js' ? 'js' : 'exception');
        if (in_array($type, ['fatal', 'exception', 'warning'], true) && preg_match(self::CONFLICT, $message)) {
            $type = 'conflict';
        }
        $user = Auth::resolvedUser();
        $area = isset(self::AREAS[$e['area'] ?? '']) ? $e['area'] : self::area();
        return [
            'type' => $type, 'source' => $source, 'area' => $area, 'component' => self::component($file),
            'message' => $message, 'file' => mb_substr($file, 0, 255), 'line_no' => $line,
            'trace' => mb_substr((string)($e['trace'] ?? ''), 0, 20000),
            'url' => mb_substr((string)($e['url'] ?? self::currentUrl()), 0, 1000),
            'method' => $source === 'js' ? '' : substr((string)($_SERVER['REQUEST_METHOD'] ?? (PHP_SAPI === 'cli' ? 'CLI' : '')), 0, 10),
            'user_id' => $user['id'] ?? null,
            'ip' => DB::connected() ? Auth::ip() : (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'user_agent' => mb_substr((string)($e['user_agent'] ?? $_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            // Numbers in messages differ between occurrences of the same error ("offset 5", "line 12"): leave them out.
            'hash' => sha1($type . '|' . $source . '|' . $file . '|' . $line . '|' . preg_replace('/\d+/', '#', $message)),
        ];
    }

    private static function write(array $row): void
    {
        if (!self::opt('error_log_enabled', true)) {
            return;
        }
        $now = now();
        $id = (int)DB::val("SELECT id FROM {{error_log}} WHERE hash = :h AND status = 'open' ORDER BY id DESC LIMIT 1", ['h' => $row['hash']]);
        if ($id) {
            DB::query('UPDATE {{error_log}} SET hits = hits + 1, last_seen = :t, url = :url, user_id = :uid, ip = :ip, user_agent = :ua WHERE id = :id',
                ['t' => $now, 'url' => $row['url'], 'uid' => $row['user_id'], 'ip' => $row['ip'], 'ua' => $row['user_agent'], 'id' => $id]);
        } else {
            DB::insert('error_log', $row + ['status' => 'open', 'hits' => 1, 'first_seen' => $now, 'last_seen' => $now]);
        }
        self::$counts = null;
    }

    // ------------------------------------------------------------------ capturing (browsers)

    /** Tiny script for <head>: reports uncaught JavaScript errors and rejected promises (5 per page view at most). */
    public static function script(string $area): string
    {
        if (!self::opt('error_log_enabled', true) || !self::opt('error_log_js', true)) {
            return '';
        }
        $u = json_encode(url(ltrim(self::PATH, '/')), JSON_UNESCAPED_SLASHES);
        $a = $area === 'admin' ? 'admin' : 'frontend';
        return '<script>(function(){var n=0,s={},u=' . $u . ';function r(d){if(n>4||!d.m)return;var k=d.m+d.f+d.l;if(s[k])return;s[k]=1;n++;d.a="' . $a . '";d.p=location.href;'
            . 'try{var b=JSON.stringify(d);navigator.sendBeacon?navigator.sendBeacon(u,new Blob([b],{type:"text/plain"})):fetch(u,{method:"POST",body:b,keepalive:true})}catch(e){}}'
            . 'addEventListener("error",function(e){if(e.target&&e.target!==window)return;var x=e.error;r({t:"js",m:e.message,f:e.filename,l:e.lineno,c:e.colno,s:x&&x.stack})},true);'
            . 'addEventListener("unhandledrejection",function(e){var x=e.reason;r({t:"promise",m:x&&x.message||String(x),s:x&&x.stack})})})();</script>';
    }

    /** POST /__slate/js-error */
    public static function receive(): never
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && self::opt('error_log_enabled', true) && self::opt('error_log_js', true) && self::sameSite()) {
            $d = json_decode((string)file_get_contents('php://input', false, null, 0, 32768), true);
            if (is_array($d) && self::acceptable($d) && self::underJsLimit()) {
                Auth::user(); // who saw it (team members are signed in)
                self::capture(['source' => 'js', 'type' => ($d['t'] ?? '') === 'promise' ? 'promise' : 'js', 'message' => (string)$d['m'],
                    'file' => (string)($d['f'] ?? ''), 'line' => (int)($d['l'] ?? 0), 'trace' => self::cleanTrace((string)($d['s'] ?? '')),
                    'url' => (string)($d['p'] ?? ''), 'area' => ($d['a'] ?? '') === 'admin' ? 'admin' : 'frontend']);
            }
        }
        http_response_code(204);
        exit;
    }

    private static function acceptable(array $d): bool
    {
        $m = trim((string)($d['m'] ?? ''));
        $f = (string)($d['f'] ?? '');
        $s = (string)($d['s'] ?? '');
        if ($m === '' || mb_strlen($m) > 2000) {
            return false;
        }
        // Cross-origin scripts only say "Script error." with no details; browser extensions are not the site's fault.
        if (preg_match('/^Script error\.?$/i', $m) || preg_match('#^(chrome|moz|safari(-web)?|ms-browser)-extension://#i', $f . ' ' . $s)
            || preg_match('#(chrome|moz|safari(-web)?)-extension://#i', $s)) {
            return false;
        }
        // Code that bots, scrapers and translation or automation tools inject into the page runs as "<anonymous>": a stack whose
        // every frame is anonymous points to no file of this site and is nothing the site can fix (e.g. "self.x7k2… is not a function").
        if (self::injectedOnly($s)) {
            return false;
        }
        return true;
    }

    /** A stack trace with frames, none of which names a script file (only "<anonymous>" / eval code). */
    public static function injectedOnly(string $stack): bool
    {
        if (!preg_match_all('/^\s*at\s.+$/m', $stack, $m) || !$m[0]) {
            return false;
        }
        foreach ($m[0] as $frame) {
            if (preg_match('#(https?|file|blob|webpack)://|\.m?js\b#i', $frame)) {
                return false;
            }
        }
        return true;
    }

    private static function sameSite(): bool
    {
        $from = (string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
        $host = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        return $from !== '' && $host !== '' && strtolower((string)parse_url($from, PHP_URL_HOST)) === $host;
    }

    private static function underJsLimit(): bool
    {
        $n = (int)DB::val("SELECT COUNT(*) FROM {{error_log}} WHERE source = 'js' AND first_seen > :t", ['t' => gmdate('Y-m-d H:i:s', time() - 3600)]);
        return $n < self::JS_NEW_PER_HOUR;
    }

    // ------------------------------------------------------------------ context

    private static function opt(string $key, mixed $default): mixed
    {
        try {
            return DB::connected() ? Options::get($key, $default) : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    private static function area(): string
    {
        if (self::$area !== null) {
            return self::$area;
        }
        if (PHP_SAPI === 'cli') {
            return 'cli';
        }
        $path = '/' . ltrim(substr((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(base_path())), '/');
        return match (true) {
            str_starts_with($path, '/__tasks/') => 'cron',
            str_starts_with($path, '/api/') || $path === '/api' || str_starts_with($path, '/oauth/') => 'api',
            $path === '/' . admin_slug() || str_starts_with($path, '/' . admin_slug() . '/') => 'admin',
            default => 'frontend',
        };
    }

    private static function currentUrl(): string
    {
        if (PHP_SAPI === 'cli') {
            return implode(' ', array_map('strval', $_SERVER['argv'] ?? []));
        }
        return (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($_SERVER['REQUEST_URI'] ?? '/');
    }

    /** Server paths and this site's URLs without the install folder / domain, e.g. modules/shop/module.php. */
    private static function relative(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $root = str_replace('\\', '/', SLATE_ROOT) . '/';
        if (str_starts_with($file, $root)) {
            return substr($file, strlen($root));
        }
        if (preg_match('#^https?://#i', $file)) {
            $host = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
            if (strtolower((string)parse_url($file, PHP_URL_HOST)) === $host) {
                $path = (string)parse_url($file, PHP_URL_PATH);
                $base = base_path();
                return ltrim($base !== '' && str_starts_with($path, $base) ? substr($path, strlen($base)) : $path, '/');
            }
        }
        return $file;
    }

    private static function cleanTrace(string $trace): string
    {
        return str_replace(str_replace('\\', '/', SLATE_ROOT) . '/', '', str_replace('\\', '/', $trace));
    }

    private static function trace(array $frames): string
    {
        $out = [];
        foreach ($frames as $i => $f) {
            $fn = ($f['class'] ?? '') . ($f['type'] ?? '') . ($f['function'] ?? '');
            $out[] = '#' . $i . ' ' . (isset($f['file']) ? self::relative($f['file']) . '(' . ($f['line'] ?? 0) . ')' : '[internal]') . ($fn !== '' ? ': ' . $fn . '()' : '');
        }
        return implode("\n", $out);
    }

    /** Who owns the file: core, a module or a theme. */
    private static function component(string $file): string
    {
        return match (true) {
            (bool)preg_match('#^modules/([^/]+)/#', $file, $m) => 'module:' . $m[1],
            (bool)preg_match('#^themes/([^/]+)/#', $file, $m) => 'theme:' . $m[1],
            (bool)preg_match('#^(core|admin|bin)/|^index\.php$#', $file) => 'core',
            default => '',
        };
    }

    public static function componentLabel(string $c, string $source = 'php'): string
    {
        if ($c === 'core') {
            return 'Slate core';
        }
        if (str_starts_with($c, 'module:')) {
            $slug = substr($c, 7);
            return 'Module: ' . (Modules::all()[$slug]['name'] ?? $slug);
        }
        if (str_starts_with($c, 'theme:')) {
            return 'Theme: ' . substr($c, 6);
        }
        return $source === 'js' ? 'Page or other script' : 'Other code';
    }

    // ------------------------------------------------------------------ managing

    /** ['open' => n, 'resolved' => n] */
    public static function counts(): array
    {
        if (self::$counts === null) {
            self::$counts = ['open' => 0, 'resolved' => 0];
            try {
                foreach (DB::all('SELECT status, COUNT(*) n FROM {{error_log}} GROUP BY status') as $r) {
                    self::$counts[$r['status']] = (int)$r['n'];
                }
            } catch (\Throwable) {
            }
        }
        return self::$counts;
    }

    public static function find(int $id): ?array
    {
        return DB::row('SELECT e.*, u.display_name, u.username, r.display_name resolved_name FROM {{error_log}} e
            LEFT JOIN {{users}} u ON u.id = e.user_id LEFT JOIN {{users}} r ON r.id = e.resolved_by WHERE e.id = :id', ['id' => $id]);
    }

    /** Mark rows resolved or open again. Returns how many changed. */
    public static function setStatus(array $ids, bool $resolved): int
    {
        [$in, $params] = DB::in($ids);
        if (!$params) {
            return 0;
        }
        $n = $resolved
            ? DB::query("UPDATE {{error_log}} SET status = 'resolved', resolved_by = :u, resolved_at = :t WHERE status = 'open' AND id IN ($in)", $params + ['u' => Auth::id() ?: null, 't' => now()])->rowCount()
            : DB::query("UPDATE {{error_log}} SET status = 'open', resolved_by = NULL, resolved_at = NULL WHERE status = 'resolved' AND id IN ($in)", $params)->rowCount();
        self::$counts = null;
        return $n;
    }

    public static function delete(array $ids): int
    {
        [$in, $params] = DB::in($ids);
        self::$counts = null;
        return $params ? DB::query("DELETE FROM {{error_log}} WHERE id IN ($in)", $params)->rowCount() : 0;
    }

    /** Daily clean-up: errors not seen for the chosen number of days (0 keeps them). */
    public static function cleanup(): void
    {
        $days = (int)Options::get('error_keep_days', 90);
        if ($days > 0) {
            DB::query('DELETE FROM {{error_log}} WHERE last_seen < :t', ['t' => gmdate('Y-m-d H:i:s', time() - $days * 86400)]);
        }
    }

    /** Plain-text report to hand to a developer. */
    public static function text(array $rows): string
    {
        $rule = str_repeat('=', 78);
        $out = ['ERROR REPORT, ' . site_name() . ' (' . site_url() . ')', 'Slate ' . SLATE_VERSION . ' · PHP ' . PHP_VERSION . ' · ' . DB::$driver
            . ' · generated ' . gmdate('Y-m-d H:i') . ' UTC · ' . count($rows) . ' error' . (count($rows) === 1 ? '' : 's'), ''];
        foreach ($rows as $r) {
            $who = $r['user_id'] ? trim(($r['display_name'] ?? '') ?: ($r['username'] ?? '')) . ' (user #' . $r['user_id'] . ')' : 'Visitor (not signed in)';
            $out[] = $rule;
            $out[] = '#' . $r['id'] . '  ' . strtoupper(self::TYPES[$r['type']] ?? $r['type']) . '  [' . ($r['status'] === 'open' ? 'OPEN' : 'RESOLVED') . ']';
            $out[] = $rule;
            $out[] = 'Message   : ' . $r['message'];
            if ($r['file'] !== '') {
                $out[] = 'File      : ' . $r['file'] . ($r['line_no'] ? ':' . $r['line_no'] : '');
            }
            $out[] = 'Where     : ' . self::componentLabel((string)$r['component'], (string)$r['source']) . ' · ' . (self::SOURCES[$r['source']] ?? $r['source']) . ' · ' . (self::AREAS[$r['area']] ?? $r['area']);
            $out[] = 'Seen      : ' . (int)$r['hits'] . ' time' . ((int)$r['hits'] === 1 ? '' : 's') . ' · first ' . $r['first_seen'] . ' UTC · last ' . $r['last_seen'] . ' UTC';
            if ($r['url'] !== '') {
                $out[] = 'Last URL  : ' . trim($r['method'] . ' ' . $r['url']);
            }
            $out[] = 'Last user : ' . $who . ($r['ip'] !== '' ? ' · IP ' . $r['ip'] : '');
            if ($r['user_agent'] !== '') {
                $out[] = 'Browser   : ' . $r['user_agent'];
            }
            if ($r['status'] === 'resolved') {
                $out[] = 'Resolved  : ' . $r['resolved_at'] . ' UTC' . (!empty($r['resolved_name']) ? ' by ' . $r['resolved_name'] : '');
            }
            if (trim((string)$r['trace']) !== '') {
                $out[] = 'Stack trace:';
                foreach (explode("\n", trim((string)$r['trace'])) as $l) {
                    $out[] = '  ' . rtrim($l);
                }
            }
            $out[] = '';
        }
        return implode("\n", $out) . "\n";
    }
}
