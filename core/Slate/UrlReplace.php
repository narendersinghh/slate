<?php
declare(strict_types=1);

namespace Slate;

/**
 * Search and replace one address with another in content, custom fields, SEO data and menus.
 * "From" is an address (https://old.example.com, old.example.com/blog) or a path on this site (/blog/).
 * Matches http and https, with or without www, plain or JSON-escaped (https:\/\/…), and root-relative links when
 * the address is on this site. It ends where the address ends: /blog does not match /blog-2, example.com does not match
 * example.com.au. A dry run counts; applying makes a backup first.
 */
final class UrlReplace
{
    public const AREAS = ['content' => 'Content', 'fields' => 'Custom fields', 'seo' => 'SEO', 'menus' => 'Menus'];

    /** @return array{ok:bool, error?:string, from?:string, to?:string, total?:int, areas?:array, items?:array, more?:int, backup?:string} */
    public static function run(string $from, string $to, bool $apply = false, ?array $areas = null, bool $makeBackup = true): array
    {
        $areas = array_values(array_intersect($areas ?: array_keys(self::AREAS), array_keys(self::AREAS)));
        $m = self::matcher($from, $to);
        if (isset($m['error'])) {
            return ['ok' => false, 'error' => $m['error']];
        }
        @set_time_limit(0);
        $backup = null;
        if ($apply && $makeBackup) {
            $b = Backup::create(false, 'Before replacing ' . $m['from'] . ' with ' . $m['to']);
            if (!$b['ok']) {
                return ['ok' => false, 'error' => 'Could not make a safety backup first, nothing was changed: ' . $b['error']];
            }
            $backup = basename((string)$b['files'][0]);
        }
        $out = ['total' => 0, 'areas' => [], 'items' => []];
        $count = static function (string $area) use (&$out): void {
            $out['areas'][self::AREAS[$area]] = ($out['areas'][self::AREAS[$area]] ?? 0) + 1;
        };
        $cols = ['content' => ['content', 'excerpt'], 'fields' => ['fields'], 'seo' => ['seo']];
        foreach (['posts' => ['content', 'excerpt'], 'terms' => ['description']] as $table => $text) {
            $use = [];
            foreach ($areas as $a) {
                if ($a !== 'menus') {
                    $use[$a] = $a === 'content' ? $text : $cols[$a];
                }
            }
            $flat = array_merge(...array_values($use ?: [[]]));
            if (!$flat) {
                continue;
            }
            // One placeholder per column: MySQL's native prepared statements do not allow a name twice.
            $params = [];
            $conds = [];
            foreach (array_values($flat) as $i => $c) {
                $conds[] = "LOWER($c) LIKE :n$i";
                $params["n$i"] = '%' . $m['needle'] . '%';
            }
            $like = '(' . implode(' OR ', $conds) . ')';
            $sel = $table === 'posts' ? 'id, type, title, ' : 'id, taxonomy, name AS title, ';
            foreach (DB::all("SELECT $sel" . implode(', ', $flat) . " FROM {{{$table}}} WHERE $like ORDER BY id", $params) as $row) {
                $set = [];
                $hit = [];
                foreach ($use as $a => $cs) {
                    foreach ($cs as $c) {
                        if (is_string($row[$c]) && $row[$c] !== '' && ($v = self::replaceIn($row[$c], $m)) !== $row[$c]) {
                            $set[$c] = $v;
                            $hit[$a] = true;
                        }
                    }
                }
                if (!$set) {
                    continue;
                }
                $out['total']++;
                array_map($count, array_keys($hit));
                if (count($out['items']) < 50) {
                    $out['items'][] = ['ref' => ($table === 'posts' ? 'post:' : 'term:') . $row['id'], 'title' => (string)$row['title'],
                        'type' => (string)($row['type'] ?? $row['taxonomy']), 'areas' => array_map(static fn($a) => self::AREAS[$a], array_keys($hit)),
                        'edit' => $table === 'posts' ? 'content/' . $row['type'] . '/' . $row['id'] : 'terms/' . $row['taxonomy'] . '/' . $row['id']];
                }
                if ($apply) {
                    DB::update($table, $set + ($table === 'posts' ? ['updated_at' => now()] : []), ['id' => (int)$row['id']]);
                }
            }
        }
        if (in_array('menus', $areas, true) && ($menus = Menus::all())) {
            $new = self::replaceDeep($menus, $m);
            if ($new !== $menus) {
                $out['total']++;
                $count('menus');
                $out['items'][] = ['ref' => 'menus', 'title' => 'Menus', 'type' => 'menus', 'areas' => [self::AREAS['menus']], 'edit' => 'design/menus'];
                if ($apply) {
                    Options::set('menus', $new);
                }
            }
        }
        if ($apply && $out['total']) {
            Posts::flush();
            Terms::flush();
            PageCache::clear();
            log_activity('urls_replaced', $m['from'] . ' → ' . $m['to'] . ' (' . $out['total'] . ' items)');
        }
        return ['ok' => true, 'from' => $m['from'], 'to' => $m['to'], 'applied' => $apply] + $out + ($backup ? ['backup' => $backup] : []);
    }

    /** Replace in one text. Public for tests and other tools. */
    public static function replace(string $text, string $from, string $to): string
    {
        $m = self::matcher($from, $to);
        return isset($m['error']) ? $text : self::replaceIn($text, $m);
    }

    /** Replace in every string of a nested array. */
    public static function replaceDeepPublic(mixed $v, string $from, string $to): mixed
    {
        $m = self::matcher($from, $to);
        return isset($m['error']) ? $v : self::replaceDeep($v, $m);
    }

    private static function replaceIn(string $text, array $m): string
    {
        if (!str_contains(strtolower($text), $m['needle'])) {
            return $text;
        }
        return (string)preg_replace_callback($m['re'], static function (array $x) use ($m): string {
            // An absolute link stays absolute when "to" is a path on this site.
            $to = $x[1] !== '' && str_starts_with($m['to'], '/') ? $m['origin'] . $m['to'] : $m['to'];
            return str_replace('/', $x[1] !== '' ? $x[1] : $x[2], $to);
        }, $text);
    }

    private static function replaceDeep(mixed $v, array $m): mixed
    {
        if (is_string($v)) {
            return self::replaceIn($v, $m);
        }
        if (is_array($v)) {
            foreach ($v as $k => $x) {
                $v[$k] = self::replaceDeep($x, $m);
            }
        }
        return $v;
    }

    /** Build the pattern: group 1 = slash escaping of an absolute match, group 2 = of a root-relative match. */
    private static function matcher(string $from, string $to): array
    {
        $from = trim($from);
        $to = trim($to);
        if ($from === '' || $to === '') {
            return ['error' => 'Enter both addresses.'];
        }
        $site = parse_url(site_url());
        $siteHost = strtolower(preg_replace('/^www\./i', '', (string)($site['host'] ?? '')));
        $base = rtrim((string)($site['path'] ?? ''), '/');
        if (str_starts_with($from, '/') && !str_starts_with($from, '//')) {
            $host = $siteHost;
            $port = isset($site['port']) ? ':' . $site['port'] : '';
            $path = $from;
        } else {
            $p = parse_url(preg_match('#^(https?:)?//#i', $from) ? $from : 'https://' . $from);
            $host = strtolower(preg_replace('/^www\./i', '', (string)($p['host'] ?? '')));
            if ($host === '' || !preg_match('/^[a-z0-9.-]+$/', $host)) {
                return ['error' => 'Enter the address to replace, e.g. https://old.example.com or /old-path/.'];
            }
            $port = isset($p['port']) ? ':' . $p['port'] : '';
            $path = (string)($p['path'] ?? '');
        }
        if (preg_match('/[\s"\'<>]/', $from . $to) || isset(parse_url($from)['query'])) {
            return ['error' => 'Addresses cannot contain spaces, quotes or a ?query.'];
        }
        $path = $path === '/' ? '' : $path;
        if (!preg_match('#^(https?://|/)#i', $to)) {
            $to = 'https://' . $to;
        }
        $toUrl = str_starts_with($to, '/') ? $base . $to : $to;
        // The rest of a link is kept: /old/x → /new/x. A trailing slash on "from" is matched, so "to" gets one too.
        $toUrl = str_ends_with($path, '/') ? rtrim($toUrl, '/') . '/' : (rtrim($toUrl, '/') ?: '/');
        $end = str_ends_with($path, '/') ? '' : '(?![\w-]|\.[a-z0-9]|:\d)';
        // Each slash: any number of backslashes (JSON escaping), the same as the first one, captured as group $g.
        $segs = static function (string $p, int $g): string {
            $parts = explode('/', substr($p, 1));
            return '(\\\\*/)' . implode('\\' . $g, array_map(static fn($x) => preg_quote($x, '~'), $parts));
        };
        $abs = '(?:https?:)?(\\\\*/)\\1(?:www\.)?' . preg_quote($host . $port, '~') . ($path !== '' ? str_replace('(\\\\*/)', '\\1', $segs($path, 1)) : '') . $end;
        $local = $host === $siteHost && $path !== '';
        // Root-relative links on this site: href="/blog/…", url(/blog/…), "\/blog\/…" inside JSON.
        $rel = $local ? '(?<=["\'(=\s,>]|^)' . $segs($base . $path, 2) . $end : '(?!)()';
        $needle = $host;
        if ($local) {
            $parts = array_values(array_filter(explode('/', $path), 'strlen'));
            usort($parts, static fn($a, $b) => strlen($b) <=> strlen($a));
            $needle = strtolower($parts[0] ?? $host);
        }
        return ['re' => '~' . $abs . '|' . $rel . '~i', 'to' => $toUrl, 'needle' => $needle, 'origin' => substr(rtrim(site_url(), '/'), 0, strlen(rtrim(site_url(), '/')) - strlen($base)),
            'from' => $local && str_starts_with($from, '/') ? $from : 'https://' . $host . $port . $path];
    }
}
