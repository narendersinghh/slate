<?php
declare(strict_types=1);

namespace Slate;

/**
 * Fewer files per page (Settings › Performance › HTML output › Join style and script files, off by default).
 *
 * Works on the finished HTML of public pages, for visitors only (signed-in team members and the page editor get the
 * original tags). Only the site's own files are joined, and only where the result behaves exactly like the original:
 *   - stylesheets in <head>: each run of plain local <link rel="stylesheet"> tags (same media, no other style or
 *     script between them; meta, title and other link tags may be) becomes one file. Relative url(…) and @import
 *     addresses are rewritten so they still point at the same files.
 *   - scripts: each run of plain local classic <script src> tags with nothing but white space between them and the
 *     same loading (normal, async) becomes one file; defer scripts run in document order after parsing, so they are
 *     joined across the page as long as no other deferred script (module or other defer file) comes between them.
 * A tag with any other attribute (integrity, nomodule, onload, data-…, title…), an id the page uses elsewhere, or a
 * file that needs to stay on its own (it looks for its own <script> tag, starts with "use strict", has an @import
 * after other rules, a non-UTF-8 @charset…) keeps its own tag and splits the run. If any file of a run is missing or
 * unreadable, the whole run is left as it is. Nothing is ever removed: every file a page loads is still loaded.
 *
 * Joined files are named after a hash of their content and kept in content/joined, a public folder, so the web server
 * sends them like any theme file (with the long browser cache). The plan of each run (which tags go into which file)
 * is cached in content/cache/joined under a key made of the files, their times and sizes: a changed file gives a new
 * key, a new joined file and a new address. Rendering a page costs one stat per file and one small read per run.
 */
final class AssetJoin
{
    /** Public folder of the joined files. */
    public const DIR = SLATE_CONTENT . '/joined';
    /** Cached plans (private). */
    private const PLANS = SLATE_CACHE . '/joined';
    private const VERSION = '1';
    /** Joined files and plans not used for this long are deleted (longer than the longest page cache lifetime). */
    private const KEEP_DAYS = 45;
    /** Elements whose content is not HTML (their tags are matched as one piece). */
    private const RAW = 'script|style|noscript|template|textarea|title|xmp|iframe|noembed|noframes';

    /** @var string[] host[:port] values that count as this site */
    private static array $hosts = [];
    /** Directory of the page's address (or of its <base href>) for relative addresses; null when they are not local. */
    private static ?string $baseDir = null;

    /** Join the page's files when the setting is on and the request is a visitor's. Never throws. */
    public static function apply(string $html): string
    {
        if (!Options::get('perf_join_assets', false) || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
            || Auth::user() !== null || PageEditor::active() || stripos($html, '<head') === false) {
            return $html;
        }
        try {
            return self::join($html);
        } catch (\Throwable $e) {
            error_log('Slate asset join: ' . $e->getMessage());
            return $html;
        }
    }

    /** Number of joined files and their total size in bytes, for the settings screen. */
    public static function stats(): array
    {
        $files = array_filter(glob(self::DIR . '/*') ?: [], static fn($f) => preg_match('/\.(css|js)$/', $f));
        return ['files' => count($files), 'bytes' => array_sum(array_map(static fn($f) => (int)@filesize($f), $files))];
    }

    /** The page with its runs of local files joined (see the class comment). */
    public static function join(string $html): string
    {
        // Nothing to join on pages with fewer than two files.
        if (preg_match_all('#<(?:link|script)\b[^>]*?\s(?:href|src)\s*=#i', $html) < 2 || ($tokens = self::tokens($html)) === null) {
            return $html;
        }
        self::context($tokens);

        $groups = [];
        $runs = ['css' => [], 'sync' => [], 'async' => [], 'defer' => []];
        $cssKey = null;
        $flush = static function (string ...$names) use (&$runs, &$groups): void {
            foreach ($names as $n) {
                if (count($runs[$n]) > 1) {
                    $groups[] = [$n, $runs[$n]];
                }
                $runs[$n] = [];
            }
        };
        $inHead = true;
        foreach ($tokens as $i => $t) {
            $kind = $t['kind'];
            if ($kind === 'link') {
                $c = $inHead ? self::stylesheet($t['text'], $html) : null;
                $flush('sync', 'async');
                if ($c === 'other') {
                    continue; // not a stylesheet: no effect on the styles
                }
                if ($c === null || $cssKey !== $c['media']) {
                    $flush('css');
                }
                if ($c !== null) {
                    $cssKey = $c['media'];
                    $runs['css'][] = ['i' => $i, 'file' => $c['file'], 'web' => $c['web'], 'media' => $c['media']];
                }
            } elseif ($kind === 'meta') {
                $flush('sync', 'async');
            } elseif ($kind === 'script') {
                $flush('css');
                $s = self::script($t['text'], $html);
                if ($s['file'] !== null) {
                    $mode = $s['exec'];
                    $flush(...array_values(array_diff(['sync', 'async'], [$mode])));
                    $runs[$mode][] = ['i' => $i, 'file' => $s['file'], 'web' => $s['web']];
                    continue;
                }
                $flush('sync', 'async');
                if ($s['exec'] === 'defer' || $s['exec'] === 'module') {
                    $flush('defer'); // a deferred script that stays on its own keeps its place in the order
                }
            } else {
                // Text, inline styles, any other element, the end of <head>.
                if ($runs['css'] || $runs['sync'] || $runs['async']) {
                    $flush('css', 'sync', 'async');
                }
                if ($kind === 'headend') {
                    $inHead = false;
                }
            }
        }
        $flush('css', 'sync', 'async', 'defer');
        if (!$groups) {
            return $html;
        }

        $edits = [];
        foreach ($groups as [$type, $members]) {
            $map = self::plan($type === 'css' ? 'css' : 'js', $members);
            if ($map === null) {
                continue;
            }
            foreach ($members as $n => $m) {
                if ($map[$n] !== null) {
                    $t = $tokens[$m['i']];
                    $edits[$t['pos']] = [$t['len'], $map[$n] === '' ? '' : self::tag($type, $map[$n], (string)($m['media'] ?? ''))];
                }
            }
        }
        krsort($edits);
        foreach ($edits as $pos => [$len, $with]) {
            $html = substr_replace($html, $with, $pos, $len);
        }
        return $html;
    }

    /**
     * The parts of the document that matter here, in order: <link>, <script>, <meta>/<title>/<base> tags, the end
     * of <head>, and 'other' for anything else that is not white space or a comment (one entry for a stretch of them).
     * @return array<int, array{pos:int, len:int, kind:string, text:string}>|null null when the markup is too odd to touch
     */
    private static function tokens(string $html): ?array
    {
        $attr = '(?:"[^"]*"|\'[^\']*\'|[^\'">])*';
        $re = '#<!--.*?-->|<(' . self::RAW . ')\b' . $attr . '>.*?</\1\s*>|<(/?[a-zA-Z][^\s/>]*)' . $attr . '>#is';
        if (!preg_match_all($re, $html, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return null;
        }
        $raw = array_flip(explode('|', self::RAW));
        $tokens = [];
        $other = false; // the last entry is 'other'
        $at = 0;
        $end = strlen($html);
        foreach ($m as $hit) {
            $pos = $hit[0][1];
            if ($pos > $at && strspn($html, " \t\n\r\f", $at, $pos - $at) !== $pos - $at) {
                // Text. An unclosed comment or raw-text element in it means the browser reads the rest differently.
                $lt = strpos($html, '<', $at);
                if ($lt !== false && $lt < $pos && preg_match('#<(!--|(' . self::RAW . ')\b)#i', substr($html, $at, $pos - $at))) {
                    return null;
                }
                if (!$other) {
                    $tokens[] = ['pos' => $at, 'len' => 0, 'kind' => 'other', 'text' => ''];
                    $other = true;
                }
            }
            $text = $hit[0][0];
            $at = $pos + strlen($text);
            if ($text[1] === '!') {
                continue; // a comment
            }
            $name = strtolower(isset($hit[2]) ? $hit[2][0] : $hit[1][0]);
            if (isset($hit[2], $raw[$name])) {
                return null; // a raw-text element without its end tag
            }
            $kind = match ($name) {
                'link' => 'link',
                'script' => 'script',
                'meta', 'title', 'base' => 'meta',
                '/head', 'body' => 'headend',
                default => 'other',
            };
            if ($kind === 'other' && $other) {
                continue;
            }
            $tokens[] = ['pos' => $pos, 'len' => strlen($text), 'kind' => $kind, 'text' => $kind === 'other' ? '' : $text];
            $other = $kind === 'other';
        }
        if ($at < $end && strspn($html, " \t\n\r\f", $at) !== $end - $at) {
            if (preg_match('#<(!--|(' . self::RAW . ')\b)#i', substr($html, $at))) {
                return null;
            }
            $tokens[] = ['pos' => $at, 'len' => 0, 'kind' => 'other', 'text' => ''];
        }
        return $tokens;
    }

    /** The site's host names and the directory relative addresses start from (the page's, or its <base href>). */
    private static function context(array $tokens): void
    {
        $u = parse_url(site_url());
        self::$hosts = array_values(array_unique(array_filter([
            strtolower((string)($u['host'] ?? '') . (isset($u['port']) ? ':' . $u['port'] : '')),
            strtolower((string)($_SERVER['HTTP_HOST'] ?? '')),
        ])));
        $path = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        self::$baseDir = substr($path, 0, (int)strrpos($path, '/') + 1) ?: '/';
        foreach ($tokens as $t) {
            if ($t['kind'] === 'meta' && preg_match('#^<base\b#i', $t['text'])) {
                $href = self::attrs($t['text'])['href'] ?? null;
                if ($href !== null) {
                    $p = self::webPath($href);
                    self::$baseDir = $p === null ? null : substr($p, 0, (int)strrpos($p, '/') + 1);
                }
                break; // only the first <base href> counts
            }
        }
    }

    /**
     * A <link> tag: 'other' when it is not a stylesheet, null for a stylesheet that keeps its own tag,
     * otherwise the local file and the media it applies to ('' for all, or 'screen').
     */
    private static function stylesheet(string $tag, string $html): array|string|null
    {
        $a = self::attrs($tag);
        if ($a === null) {
            return null;
        }
        $rel = strtolower(trim((string)preg_replace('/\s+/', ' ', $a['rel'] ?? '')));
        if (!in_array('stylesheet', explode(' ', $rel), true)) {
            return 'other';
        }
        if ($rel !== 'stylesheet' || array_diff(array_keys($a), ['rel', 'href', 'type', 'media', 'id'])
            || !in_array(strtolower(trim($a['type'] ?? '')), ['', 'text/css'], true) || !self::ownId($a, $html)) {
            return null;
        }
        $media = strtolower(trim($a['media'] ?? ''));
        $media = $media === 'all' ? '' : $media;
        if ($media !== '' && $media !== 'screen') {
            return null;
        }
        $f = self::localFile((string)($a['href'] ?? ''), 'css');
        return $f ? $f + ['media' => $media] : null;
    }

    /**
     * A <script> element: how it runs ('sync', 'async', 'defer', 'module' or 'none' for data blocks), and the
     * local file when it can be joined.
     * @return array{exec:string, file:?string, web:?string}
     */
    private static function script(string $element, string $html): array
    {
        $open = preg_match('#^<script\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>#i', $element, $m) ? $m[0] : '';
        $a = self::attrs($open) ?? [];
        $type = strtolower(trim($a['type'] ?? ''));
        $hasSrc = isset($a['src']);
        if ($type === 'module') {
            $exec = isset($a['async']) ? 'async-module' : 'module';
        } elseif (!in_array($type, ['', 'text/javascript', 'application/javascript', 'application/x-javascript', 'text/ecmascript', 'application/ecmascript'], true)) {
            $exec = 'none';
        } elseif ($hasSrc && isset($a['async'])) {
            $exec = 'async';
        } elseif ($hasSrc && isset($a['defer'])) {
            $exec = 'defer';
        } else {
            $exec = 'sync';
        }
        $none = ['exec' => $exec, 'file' => null, 'web' => null];
        $body = (string)preg_replace('#</script\s*>$#i', '', substr($element, strlen($open)));
        if (!$hasSrc || !in_array($exec, ['sync', 'async', 'defer'], true) || trim($body) !== ''
            || array_diff(array_keys($a), ['src', 'type', 'defer', 'async', 'id', 'charset'])
            || (isset($a['charset']) && strtolower(trim($a['charset'])) !== 'utf-8') || !self::ownId($a, $html)) {
            return $none;
        }
        $f = self::localFile((string)$a['src'], 'js');
        return $f ? ['exec' => $exec, 'file' => $f['file'], 'web' => $f['web']] : $none;
    }

    /** False when the tag's id appears anywhere else in the page (a script may look for the tag). */
    private static function ownId(array $a, string $html): bool
    {
        $id = trim((string)($a['id'] ?? ''));
        return $id === '' || substr_count($html, $id) === 1;
    }

    /** Attributes of an opening tag (lower-case names, decoded values; the first of a repeated name wins). */
    private static function attrs(string $tag): ?array
    {
        if (!preg_match('#^<[a-zA-Z][^\s/>]*#', $tag, $m)) {
            return null;
        }
        $rest = substr($tag, strlen($m[0]), -1);
        preg_match_all('#([^\s"\'>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?#', $rest, $mm, PREG_SET_ORDER);
        $out = [];
        foreach ($mm as $x) {
            $name = strtolower($x[1]);
            if (!isset($out[$name])) {
                $out[$name] = html_entity_decode(($x[2] ?? '') . ($x[3] ?? '') . ($x[4] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        return $out;
    }

    /** The path part of an address on this site (dot segments resolved), or null for other sites and special schemes. */
    private static function webPath(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || str_starts_with($url, '#')) {
            return null;
        }
        if (preg_match('#^(?:https?:)?//([^/?\#]+)(.*)$#is', $url, $m)) {
            if (!in_array(strtolower($m[1]), self::$hosts, true)) {
                return null;
            }
            $url = $m[2] === '' ? '/' : $m[2];
        } elseif (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            return null; // data:, blob:, javascript:, another scheme
        }
        $url = (string)preg_replace('#[?\#].*$#s', '', $url);
        if (!str_starts_with($url, '/')) {
            if (self::$baseDir === null) {
                return null;
            }
            $url = self::$baseDir . $url;
        }
        return self::normalize($url);
    }

    /** Resolve "." and ".." segments of an absolute path, the way browsers do. */
    private static function normalize(string $path): string
    {
        $out = [];
        $parts = explode('/', $path);
        $last = count($parts) - 1;
        foreach ($parts as $n => $p) {
            if ($p === '..') {
                array_pop($out);
                if ($n === $last) {
                    $out[] = '';
                }
            } elseif ($p === '.') {
                if ($n === $last) {
                    $out[] = '';
                }
            } elseif ($p !== '' || $n === $last) {
                $out[] = $p;
            }
        }
        return '/' . implode('/', $out);
    }

    /**
     * The file behind a local address, when it is a readable .css/.js file in a public folder of the site.
     * @return array{file:string, web:string}|null
     */
    private static function localFile(string $url, string $ext): ?array
    {
        $path = self::webPath($url);
        $base = base_path();
        if ($path === null || ($base !== '' && !str_starts_with($path, $base . '/'))) {
            return null;
        }
        $rel = rawurldecode(substr($path, strlen($base) + 1));
        if (str_contains($rel, "\0") || !preg_match('#\.' . $ext . '$#i', $rel)
            || preg_match('#(^|/)\.|^(content/(cache|backups|form-uploads|joined)|bin|scripts|tests|node_modules|admin/(views|routes))(/|$)#i', $rel)) {
            return null;
        }
        static $root = null;
        $root ??= (string)realpath(SLATE_ROOT);
        $real = realpath(SLATE_ROOT . '/' . $rel);
        if ($real === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR) || !is_file($real) || !is_readable($real)) {
            return null;
        }
        return ['file' => $real, 'web' => $path];
    }

    /**
     * Which member of a run becomes which joined file: a file name where a joined file starts, '' for tags it
     * replaces, null for tags that stay. Null when the run stays as it is.
     */
    private static function plan(string $ext, array $members): ?array
    {
        $key = self::VERSION . $ext;
        foreach ($members as $m) {
            $st = @stat($m['file']);
            if (!$st) {
                return null;
            }
            $key .= "\n" . $m['web'] . '|' . $st['mtime'] . '|' . $st['size'];
        }
        $planFile = self::PLANS . '/' . substr(sha1($key), 0, 24) . '.json';
        $map = is_file($planFile) ? json_decode((string)@file_get_contents($planFile), true) : null;
        if (is_array($map) && count($map) === count($members) && self::filesExist($map)) {
            if (@filemtime($planFile) < time() - 86400) {
                self::touch($planFile, $map); // still in use: keep it (and its files) from the clean-up
            }
            return $map;
        }
        $map = self::build($ext, $members);
        if ($map === null) {
            return null;
        }
        if (!is_dir(self::PLANS)) {
            @mkdir(self::PLANS, 0755, true);
        }
        @file_put_contents($planFile, json_encode($map), LOCK_EX);
        self::sweep();
        return $map;
    }

    private static function filesExist(array $map): bool
    {
        foreach ($map as $name) {
            if ($name !== null && $name !== '' && (!is_string($name) || !preg_match('/^[a-f0-9]{20}\.(css|js)$/', $name) || !is_file(self::DIR . '/' . $name))) {
                return false;
            }
        }
        return true;
    }

    private static function touch(string $planFile, array $map): void
    {
        @touch($planFile);
        foreach ($map as $name) {
            if (is_string($name) && $name !== '') {
                @touch(self::DIR . '/' . $name);
            }
        }
    }

    /** Read the files of a run and write the joined files. Null when a file cannot be read or written. */
    private static function build(string $ext, array $members): ?array
    {
        $parts = [];
        foreach ($members as $m) {
            $src = @file_get_contents($m['file']);
            if ($src === false) {
                return null;
            }
            $parts[] = $ext === 'css' ? self::prepareCss($src, $m['web']) : self::prepareJs($src);
        }
        $map = array_fill(0, count($members), null);
        $chunk = [];
        $close = function () use (&$chunk, &$map, $ext, $members): bool {
            if (count($chunk) > 1) {
                $body = '';
                foreach ($chunk as $n => $code) {
                    $body .= '/* ' . str_replace('*/', '', $members[$n]['web']) . " */\n" . $code . ($ext === 'js' ? "\n;\n" : "\n");
                }
                $name = substr(sha1($body), 0, 20) . '.' . $ext;
                if (!self::write($name, $body)) {
                    return false;
                }
                $first = true;
                foreach (array_keys($chunk) as $n) {
                    $map[$n] = $first ? $name : '';
                    $first = false;
                }
            }
            $chunk = [];
            return true;
        };
        foreach ($parts as $n => $p) {
            if ($p === null) {
                if (!$close()) {
                    return null;
                }
                continue;
            }
            [$code, $mustLead] = $p;
            if ($mustLead && $chunk && !$close()) {
                return null;
            }
            $chunk[$n] = $code;
        }
        return $close() ? $map : null;
    }

    private static function write(string $name, string $body): bool
    {
        $file = self::DIR . '/' . $name;
        if (is_file($file)) {
            return true;
        }
        if (!is_dir(self::DIR) && !@mkdir(self::DIR, 0755, true) && !is_dir(self::DIR)) {
            return false;
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $body) !== strlen($body) || !@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }

    /**
     * A stylesheet ready to be joined: addresses rewritten from its own folder, and whether it must start a joined
     * file (its @import and @namespace rules only work at the top). Null when it keeps its own tag.
     * @return array{0:string, 1:bool}|null
     */
    private static function prepareCss(string $css, string $web): ?array
    {
        $css = (string)preg_replace('/^\xEF\xBB\xBF/', '', $css);
        if (preg_match('/^@charset\s+["\']([^"\']*)["\']\s*;/i', $css, $m)) {
            if (strtolower($m[1]) !== 'utf-8' && preg_match('/[\x80-\xFF]/', $css)) {
                return null; // another character set: the joined file would be read differently
            }
            $css = substr($css, strlen($m[0]));
        }
        $plain = (string)preg_replace('#/\*.*?\*/#s', '', $css);
        if (preg_match('/image-set\(\s*["\']/i', $plain) || preg_match('/url\(\s*[^)]*\\\\/i', $plain)) {
            return null; // addresses written in ways this rewriting does not follow
        }
        if (str_contains($plain, '/*') || substr_count($plain, '{') !== substr_count($plain, '}')) {
            return null; // an unclosed comment or block ends with its own file, but would swallow the next one
        }
        $dir = substr($web, 0, (int)strrpos($web, '/') + 1);
        $fix = static function (string $u) use ($dir): string {
            $t = trim($u);
            if ($t === '' || preg_match('#^(/|\#|[a-z][a-z0-9+.-]*:)#i', $t)) {
                return $t; // root-relative, fragment, other site or data: stays as it is
            }
            $suffix = preg_match('#[?\#].*$#s', $t, $q) ? $q[0] : '';
            return self::normalize($dir . substr($t, 0, strlen($t) - strlen($suffix))) . $suffix;
        };
        $css = (string)preg_replace_callback('#url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)"\'\s]*))\s*\)#i', static function ($m) use ($fix) {
            $u = $fix(($m[1] ?? '') . ($m[2] ?? '') . ($m[3] ?? ''));
            return 'url("' . str_replace('"', '%22', $u) . '")';
        }, $css);
        $css = (string)preg_replace_callback('#@import\s+(["\'])([^"\']*)\1#i', static fn($m) => '@import "' . str_replace('"', '%22', $fix($m[2])) . '"', $css);
        $css = (string)preg_replace('#/\*[\#@]\s*sourceMappingURL=[^*]*\*/#', '', $css);
        return [$css, (bool)preg_match('/@(import|namespace)\b/i', $plain)];
    }

    /**
     * A script ready to be joined, or null when it keeps its own tag: it looks for its own <script> element
     * (its address, its attributes) or turns on strict mode for the whole file.
     * @return array{0:string, 1:bool}|null
     */
    private static function prepareJs(string $js): ?array
    {
        $js = (string)preg_replace('/^\xEF\xBB\xBF/', '', $js);
        if (preg_match('/currentScript|document\.scripts\b|getElementsByTagName\(\s*["\']script|querySelector(?:All)?\(\s*["\'][^"\']*\bscript\b/i', $js)
            || preg_match('#^(?:\s+|//[^\n]*\n|/\*.*?\*/)*(["\'])use strict\1#s', $js)) {
            return null;
        }
        return [(string)preg_replace('#^//[\#@]\s*source(?:Mapping)?URL=.*$#m', '', $js), false];
    }

    private static function tag(string $type, string $name, string $media): string
    {
        $href = e(url('content/joined/' . $name));
        return match ($type) {
            'css' => '<link rel="stylesheet" href="' . $href . '"' . ($media !== '' ? ' media="' . e($media) . '"' : '') . '>',
            'defer' => '<script src="' . $href . '" defer></script>',
            'async' => '<script src="' . $href . '" async></script>',
            default => '<script src="' . $href . '"></script>',
        };
    }

    /** Delete joined files and plans unused for KEEP_DAYS (only while a new file is being made, so rarely). */
    private static function sweep(): void
    {
        $limit = time() - self::KEEP_DAYS * 86400;
        foreach (array_merge(glob(self::DIR . '/*', GLOB_NOSORT) ?: [], glob(self::PLANS . '/*.json', GLOB_NOSORT) ?: []) as $f) {
            if (is_file($f) && (int)@filemtime($f) < $limit) {
                @unlink($f);
            }
        }
    }
}
