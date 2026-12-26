<?php
declare(strict_types=1);

namespace Slate;

/**
 * Display conditions, shared by templates and popups: rules something shows on ("show") and never shows on ("hide"),
 * stored as "rule" or "rule:value". No show rule means everywhere. When several things compete for a page (templates),
 * the most specific fit wins: weight() says how specific each rule is.
 */
final class Conditions
{
    public const RULES = [
        'all' => 'Entire site', 'front' => 'Front page', 'type' => 'All items of a type', 'item' => 'One item', 'children' => 'Child pages of',
        'in_term' => 'Items in a category or tag', 'archive' => 'Listing of a type', 'tax' => 'Archives of a taxonomy', 'term' => 'Archive of one term',
        'search' => 'Search results', '404' => 'Not found (404)', 'url' => 'Address',
    ];

    /** Clean conditions from a form, an editor or an AI tool: ['show' => ["front", "item:12", "url:/services/*"], 'hide' => […]]; only $allowed rules stay. */
    public static function clean(mixed $in, ?array $allowed = null): array
    {
        $in = is_string($in) ? json_decode($in, true) : $in;
        $allowed ??= array_keys(self::RULES);
        $out = ['show' => [], 'hide' => []];
        foreach (['show', 'hide'] as $side) {
            foreach (is_array($in[$side] ?? null) ? $in[$side] : [] as $r) {
                if (is_array($r)) {
                    $r = (string)($r['rule'] ?? $r['type'] ?? '') . (isset($r['value']) && $r['value'] !== '' ? ':' . $r['value'] : '');
                }
                [$rule, $v] = array_pad(explode(':', trim((string)$r), 2), 2, '');
                if (!in_array($rule, $allowed, true)) {
                    continue;
                }
                $v = match ($rule) {
                    'type', 'archive', 'tax' => (string)preg_replace('/[^a-z0-9_-]/', '', strtolower($v)),
                    'item', 'children', 'in_term', 'term' => (string)max(0, (int)$v),
                    'url' => '/' . ltrim((string)preg_replace('#[^a-z0-9/_*.\-~%]#i', '', $v), '/'),
                    default => '',
                };
                if (in_array($rule, ['type', 'archive', 'tax', 'item', 'children', 'in_term', 'term'], true) && ($v === '' || $v === '0')) {
                    continue;
                }
                $out[$side][] = $v === '' ? $rule : "$rule:$v";
            }
            $out[$side] = array_slice(array_values(array_unique($out[$side])), 0, 50);
        }
        return $out;
    }

    /** What the visitor is looking at, for matching conditions. */
    public static function here(?string $path = null): array
    {
        $d = Frontend::$data;
        $kind = (string)($d['kind'] ?? '');
        $post = $kind === 'single' && is_array($d['post'] ?? null) ? $d['post'] : null;
        return ['kind' => $kind, 'post' => $post, 'term' => is_array($d['term'] ?? null) ? $d['term'] : null,
            'type' => (string)(is_array($d['type'] ?? null) ? ($d['type']['slug'] ?? '') : ''),
            'front' => ($kind === 'home') || ($post && Seo::isFrontPage($post)),
            'path' => $path ?? (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)];
    }

    /** How specifically a rule fits the page (higher is more specific), or null when it does not. */
    public static function weight(string $rule, array $h): ?int
    {
        [$r, $v] = array_pad(explode(':', $rule, 2), 2, '');
        $p = $h['post'];
        $ok = match ($r) {
            'all' => 1,
            'front' => $h['front'] ? 45 : 0,
            'type' => $p && $p['type'] === $v ? 20 : 0,
            'item' => $p && (int)$p['id'] === (int)$v ? 50 : 0,
            'children' => $p && in_array((int)$v, self::ancestors($p), true) ? 40 : 0,
            'in_term' => $p && self::hasTerm($p, (int)$v) ? 35 : 0,
            'archive' => ($h['kind'] === 'archive' && $h['type'] === $v) || ($h['kind'] === 'home' && $v === 'post') ? 20 : 0,
            'tax' => $h['kind'] === 'taxonomy' && ($h['term']['taxonomy'] ?? '') === $v ? 20 : 0,
            'term' => $h['kind'] === 'taxonomy' && (int)($h['term']['id'] ?? 0) === (int)$v ? 50 : 0,
            'search' => $h['kind'] === 'search' ? 45 : 0,
            '404' => $h['kind'] === '404' ? 45 : 0,
            'url' => self::urlFits($v, $h['path']) ? (str_contains($v, '*') ? 30 : 48) : 0,
            default => 0,
        };
        return $ok ?: null;
    }

    private static function ancestors(array $post): array
    {
        $ids = [];
        for ($p = $post, $n = 0; !empty($p['parent_id']) && $n < 8; $n++) {
            $ids[] = (int)$p['parent_id'];
            $p = Posts::find((int)$p['parent_id']) ?? [];
        }
        return $ids;
    }

    private static function hasTerm(array $post, int $termId): bool
    {
        $terms = is_array($post['terms'] ?? null) ? $post['terms'] : (Terms::forPosts([(int)$post['id']])[(int)$post['id']] ?? []);
        foreach ($terms as $list) {
            foreach ((array)$list as $t) {
                if ((int)($t['id'] ?? 0) === $termId) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function urlFits(string $pattern, string $path): bool
    {
        $norm = static fn(string $s) => $s === '/' ? '/' : rtrim($s, '/');
        // "/services/*" covers /services/ itself and everything under it.
        $rx = str_replace('\\*', '.*', preg_quote($norm($pattern), '#'));
        $rx = str_ends_with($rx, '/.*') ? substr($rx, 0, -3) . '(?:/.*)?' : $rx;
        return (bool)preg_match('#^' . $rx . '/?$#i', $norm($path));
    }

    /** How well conditions fit the page: null when they hide it, 0 when there is no show rule (everywhere). */
    public static function fit(array $c, ?array $h = null): ?int
    {
        $h ??= self::here();
        $c = ['show' => (array)($c['show'] ?? []), 'hide' => (array)($c['hide'] ?? [])];
        foreach ($c['hide'] as $r) {
            if (self::weight($r, $h) !== null) {
                return null;
            }
        }
        if (!$c['show']) {
            return 0;
        }
        $best = null;
        foreach ($c['show'] as $r) {
            $w = self::weight($r, $h);
            if ($w !== null && $w > ($best ?? 0)) {
                $best = $w;
            }
        }
        return $best;
    }

    /** One rule in words, e.g. "Pages under About us". */
    public static function label(string $rule): string
    {
        [$r, $v] = array_pad(explode(':', $rule, 2), 2, '');
        $post = static fn() => ($p = Posts::find((int)$v)) ? '“' . ($p['title'] ?: '#' . $v) . '”' : 'item #' . $v;
        $term = static fn() => ($t = Terms::find((int)$v)) ? '“' . $t['name'] . '”' : 'term #' . $v;
        return match ($r) {
            'all' => 'Entire site', 'front' => 'Front page', 'search' => 'Search results', '404' => 'Not found (404)',
            'type' => 'All ' . strtolower(ContentModel::type($v)['plural'] ?? $v),
            'item' => $post(),
            'children' => 'Pages under ' . $post(),
            'in_term' => 'Items in ' . $term(),
            'archive' => (ContentModel::type($v)['plural'] ?? ucfirst($v)) . ' listing',
            'tax' => (ContentModel::taxonomy($v)['singular'] ?? ucfirst($v)) . ' archives',
            'term' => $term() . ' archive',
            'url' => $v,
            default => $rule,
        };
    }

    /** Where something shows, in words: "Front page, Pages under “Services”; not on Search results". $base is the text for "no show rule". */
    public static function summary(array $c, string $base = 'Every page'): string
    {
        $show = (array)($c['show'] ?? []);
        $hide = (array)($c['hide'] ?? []);
        return ($show ? implode(', ', array_map([self::class, 'label'], $show)) : $base) . ($hide ? '; not on ' . implode(', ', array_map([self::class, 'label'], $hide)) : '');
    }

    /** What the conditions panel in the dashboard needs (admin/assets/conditions.js): rule names, types, taxonomies, terms, labels of chosen items. */
    public static function uiData(array $c, array $allowed): array
    {
        $pub = static fn(array $list) => array_filter($list, static fn($x) => !empty($x['public']));
        $terms = [];
        foreach ($pub(ContentModel::taxonomies()) as $tx => $d) {
            foreach (array_slice(Terms::all($tx), 0, 200) as $term) {
                $terms[$d['plural']][] = [(string)$term['id'], $term['name']];
            }
        }
        $items = [];
        foreach (array_merge((array)($c['show'] ?? []), (array)($c['hide'] ?? [])) as $r) {
            if (preg_match('/^(item|children):(\d+)$/', (string)$r, $m) && ($p = Posts::find((int)$m[2]))) {
                $items[$m[2]] = $p['title'] ?: '#' . $m[2];
            }
        }
        $types = $pub(ContentModel::types());
        $taxes = $pub(ContentModel::taxonomies());
        return ['rules' => self::RULES, 'allowed' => array_values($allowed), 'terms' => $terms, 'items' => (object)$items,
            'types' => array_map(null, array_keys($types), array_column($types, 'plural')),
            'taxes' => array_map(null, array_keys($taxes), array_column($taxes, 'plural'))];
    }

    /** An address where conditions show something (for previews), from the first show rule; "/" when everywhere. */
    public static function exampleUrl(array $c): string
    {
        foreach ((array)($c['show'] ?? []) as $rule) {
            [$r, $v] = array_pad(explode(':', $rule, 2), 2, '');
            $u = match ($r) {
                'item', 'children' => ($p = Posts::find((int)$v)) ? Posts::permalink($p) : null,
                'type' => ($p = Posts::query(['type' => $v, 'status' => 'publish', 'limit' => 1, 'count' => false])['items'][0] ?? null) ? Posts::permalink($p) : null,
                'term', 'in_term' => ($term = Terms::find((int)$v)) ? Terms::link($term) : null,
                'tax' => ($term = Terms::all($v)[0] ?? null) ? Terms::link($term) : null,
                'archive' => $v === 'post' ? url('/') : (($ty = ContentModel::type($v)) && trim((string)($ty['rewrite'] ?? ''), '/') !== '' ? url(Posts::trail('/' . trim((string)$ty['rewrite'], '/'))) : null),
                'search' => url('?s=a'), '404' => url('slate-preview-not-found/'),
                'url' => str_contains($v, '*') ? null : url($v),
                default => url('/'),
            };
            if ($u) {
                return $u;
            }
        }
        return url('/');
    }
}
