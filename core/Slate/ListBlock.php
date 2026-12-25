<?php
declare(strict_types=1);

namespace Slate;

/**
 * {{#list type=listing per_page=24 filters=topic,region search=1 placeholder="Search listings" orderby=title order=asc class="grid"}}
 *   <article><a href="{{url}}">{{title}}</a></article>
 * {{else}}Nothing matches.{{/list}}
 *
 * A list visitors can search and filter: a search box (misspellings and words that mean the same: General › Search), one row of
 * chips per taxonomy with counts, a result count, the items and page numbers. Plain links and a GET form, so it works without
 * JavaScript and every state has its own address (?q=…&topic=…&pg=2). Takes the same filters as {{#query}} (field=…, terms=…).
 * A second list on the same page prefixes its arguments (l2_q, l2_pg …).
 */
final class ListBlock
{
    public const PER_PAGE_MAX = 100;
    private static int $count = 0;

    /** @param callable(array $post, int $index): string $item  @param callable(): string $empty */
    public static function render(array $args, array $q, callable $item, callable $empty): string
    {
        $no = ++self::$count;
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($args['id'] ?? '')) ?: 'list' . ($no > 1 ? $no : '');
        $pre = $no > 1 ? "l{$no}_" : '';
        $get = static fn(string $k): string => is_string($_GET[$pre . $k] ?? null) ? trim((string)$_GET[$pre . $k]) : '';

        $types = (array)$q['type'];
        $allowed = [];
        foreach ($types as $t) {
            $allowed += ContentModel::taxonomiesFor((string)$t);
        }
        $filters = array_values(array_filter(array_map('trim', explode(',', (string)($args['filters'] ?? ''))), static fn($t) => isset($allowed[$t])));
        $search = !in_array(strtolower((string)($args['search'] ?? '1')), ['0', 'no', 'false', 'off'], true);

        // Current state, from the address.
        $state = [];
        $selected = [];
        foreach ($filters as $tax) {
            if (($slug = $get($tax)) !== '' && ($term = Terms::findBySlug($tax, $slug))) {
                $selected[$tax] = $term;
                $state[$pre . $tax] = $term['slug'];
            }
        }
        $query = $search ? mb_substr($get('q'), 0, 100) : '';
        if ($query !== '') {
            $state = [$pre . 'q' => $query] + $state;
        }
        $page = max(1, min(10000, (int)$get('pg')));

        $q['limit'] = max(1, min(self::PER_PAGE_MAX, (int)($args['per_page'] ?? 12)));
        $q['page'] = $page;
        $q['count'] = true;
        $base = $q;
        if ($selected) {
            $q['terms_all'] = array_merge((array)($q['terms_all'] ?? []), array_map(static fn($t) => (int)$t['id'], array_values($selected)));
        }
        $groups = $query !== '' ? Search::groups($query) : [];
        $suggested = null;
        if ($groups) {
            $q['search_groups'] = $groups;
            $q['orderby'] = 'relevance';
        }
        $result = $query !== '' && !$groups ? ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1] : Posts::query($q);
        if ($query !== '' && !$result['total'] && ($s = Search::suggest($query, $types)) !== null && $s !== Search::corrected($query)) {
            $q['search_groups'] = Search::groups($s);
            $result = Posts::query($q);
            $suggested = $result['total'] ? $s : null;
            if (!$suggested) {
                $result = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1];
            }
        }
        $searchGroups = $q['search_groups'] ?? [];

        $path = strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?') ?: '/';
        $url = static function (array $change) use ($state, $path, $id): string {
            $s = array_filter(array_merge($state, $change), static fn($v) => $v !== null && $v !== '');
            return $path . ($s ? '?' . http_build_query($s) : '') . '#' . $id;
        };

        $out = '<div class="sl-list" id="' . e($id) . '" data-list>';
        if ($search) {
            $out .= '<form class="sl-list-search" method="get" action="' . e($path) . '#' . e($id) . '" role="search">';
            foreach ($state as $k => $v) {
                if ($k !== $pre . 'q') {
                    $out .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
                }
            }
            $label = (string)($args['placeholder'] ?? 'Search');
            $out .= '<input type="search" name="' . e($pre) . 'q" value="' . e($query) . '" placeholder="' . e($label) . '" aria-label="' . e($label) . '" maxlength="100">'
                . '<button type="submit" class="btn">' . e((string)($args['button'] ?? 'Search')) . '</button></form>';
        }
        foreach ($filters as $tax) {
            // Counts as they would be with this taxonomy's choice changed: the other filters and the search still apply.
            $cq = $base;
            $others = array_filter($selected, static fn($t, $k) => $k !== $tax, ARRAY_FILTER_USE_BOTH);
            if ($others) {
                $cq['terms_all'] = array_merge((array)($cq['terms_all'] ?? []), array_map(static fn($t) => (int)$t['id'], array_values($others)));
            }
            if ($searchGroups) {
                $cq['search_groups'] = $searchGroups;
            }
            $counts = Posts::query(['term_counts' => $tax] + $cq)['term_counts'] ?? [];
            $def = ContentModel::taxonomy($tax);
            $label = (string)($args['label_' . $tax] ?? $def['singular'] ?? ucfirst($tax));
            $out .= '<div class="sl-chips" role="group" aria-label="' . e($label) . '"><span class="sl-chips-label">' . e($label) . '</span>';
            $out .= '<a class="sl-chip' . (!isset($selected[$tax]) ? ' is-on" aria-current="true' : '') . '" href="' . e($url([$pre . $tax => null, $pre . 'pg' => null])) . '">All</a>';
            foreach (Terms::all($tax) as $t) {
                $on = isset($selected[$tax]) && (int)$selected[$tax]['id'] === (int)$t['id'];
                $n = $counts[(int)$t['id']] ?? 0;
                if (!$n && !$on) {
                    continue;
                }
                $out .= '<a class="sl-chip' . ($on ? ' is-on" aria-current="true' : '') . '" href="' . e($url([$pre . $tax => $on ? null : $t['slug'], $pre . 'pg' => null])) . '">'
                    . e($t['name']) . ' <span class="sl-chip-count">' . $n . '</span></a>';
            }
            $out .= '</div>';
        }

        $typeDef = ContentModel::type((string)$types[0]) ?? [];
        $noun = $result['total'] === 1 ? strtolower((string)($typeDef['singular'] ?? 'item')) : strtolower((string)($typeDef['plural'] ?? 'items'));
        $status = number_format($result['total']) . ' ' . e($noun);
        if ($suggested !== null) {
            $status = 'No results for “' . e($query) . '”. Showing ' . $status . ' for “' . e($suggested) . '”.';
        } elseif ($query !== '') {
            $fixed = Search::corrected($query);
            $status .= ' for “' . e($fixed !== mb_strtolower($query) && $fixed !== '' ? $fixed : $query) . '”';
        }
        if ($selected || $query !== '') {
            $status .= ' <a class="sl-list-clear" href="' . e($path . '#' . $id) . '">Clear</a>';
        }
        $out .= '<p class="sl-list-count" role="status">' . $status . '</p>';

        if ($result['items']) {
            $class = trim('sl-list-items ' . preg_replace('/[^A-Za-z0-9_ -]/', '', (string)($args['class'] ?? '')));
            $out .= '<div class="' . e($class) . '">';
            foreach ($result['items'] as $i => $p) {
                $out .= $item($p, $i + 1);
            }
            $out .= '</div>';
        } else {
            $out .= '<div class="sl-list-empty">' . $empty() . '</div>';
        }
        $out .= paginate($result, ['param' => $pre . 'pg', 'args' => $state, 'anchor' => $id, 'base' => $path]);
        return $out . '</div>' . self::css();
    }

    /** Default look, once per page; uses the design-system variables, and the site's CSS can override any of it. */
    private static function css(): string
    {
        static $done = false;
        if ($done) {
            return '';
        }
        $done = true;
        return '<style id="sl-list-css">.sl-list-search{display:flex;gap:8px;margin:0 0 16px}.sl-list-search input{flex:1;min-width:0;padding:10px 14px;'
            . 'border:1px solid color-mix(in srgb,currentColor 25%,transparent);border-radius:var(--radius,8px);font:inherit;background:transparent;color:inherit}'
            . '.sl-chips{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:0 0 10px}.sl-chips-label{font-weight:600;margin-right:4px}'
            . '.sl-chip{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border:1px solid color-mix(in srgb,currentColor 20%,transparent);'
            . 'border-radius:999px;text-decoration:none;color:inherit;font-size:.9em}.sl-chip.is-on{background:var(--color-primary,#111);border-color:var(--color-primary,#111);color:#fff}'
            . '.sl-chip-count{opacity:.65;font-size:.85em}.sl-list-count{margin:14px 0;opacity:.8}.sl-list-clear{margin-left:8px}.sl-list .pagination{margin-top:24px}</style>';
    }
}
