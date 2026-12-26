<?php
declare(strict_types=1);

namespace Slate;

/**
 * Navigation menus stored in a single autoloaded option.
 * Item: {id, label, type: custom|post|term, url?, object_id?, target?, children: []}
 */
final class Menus
{
    public static function all(): array
    {
        return Options::get('menus') ?: [];
    }

    public static function byLocation(string $location): ?array
    {
        foreach (self::all() as $menu) {
            if (($menu['location'] ?? '') === $location) {
                return $menu;
            }
        }
        return null;
    }

    public static function save(array $menus): void
    {
        $clean = [];
        foreach ($menus as $m) {
            $id = preg_replace('/[^a-z0-9_-]/', '', (string)($m['id'] ?? '')) ?: 'menu-' . bin2hex(random_bytes(3));
            $clean[$id] = [
                'id' => $id,
                'name' => mb_substr(trim(strip_tags((string)($m['name'] ?? 'Menu'))), 0, 100),
                'location' => preg_replace('/[^a-z0-9_-]/', '', (string)($m['location'] ?? '')),
                'items' => self::cleanItems($m['items'] ?? [], 0),
            ];
        }
        Options::set('menus', $clean);
        PageCache::clear();
    }

    private static function cleanItems(array $items, int $depth): array
    {
        $out = [];
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $type = in_array($it['type'] ?? '', ['custom', 'post', 'term'], true) ? $it['type'] : 'custom';
            $out[] = [
                'id' => preg_replace('/[^a-z0-9]/', '', (string)($it['id'] ?? '')) ?: bin2hex(random_bytes(4)),
                'label' => mb_substr(trim(strip_tags((string)($it['label'] ?? ''))), 0, 120),
                'type' => $type,
                'url' => $type === 'custom' ? ContentModel::cleanUrl((string)($it['url'] ?? '')) : '',
                'object_id' => $type !== 'custom' ? (int)($it['object_id'] ?? 0) : 0,
                'target' => !empty($it['target']) ? '_blank' : '',
                'class' => preg_replace('/[^a-z0-9 _-]/i', '', (string)($it['class'] ?? '')),
                // Other pages this item stands for ("Also current on"): one address per line, * matches the rest, e.g. /website-design/ or /services/*.
                'match' => implode("\n", array_slice(array_values(array_unique(array_filter(array_map(static fn($l) => (string)preg_replace('#[^a-z0-9/_*.\-~%]#i', '', trim($l)),
                    preg_split('/[\r\n,]+/', (string)($it['match'] ?? ''))), static fn($l) => $l !== '' && $l[0] === '/'))), 0, 30)),
                'children' => $depth < 3 ? self::cleanItems($it['children'] ?? [], $depth + 1) : [],
            ];
        }
        return $out;
    }

    /** Resolve URLs with one query for all linked posts. */
    public static function resolve(array $items): array
    {
        $postIds = [];
        $walk = static function (array $items) use (&$walk, &$postIds): void {
            foreach ($items as $it) {
                if ($it['type'] === 'post') {
                    $postIds[] = $it['object_id'];
                }
                $walk($it['children'] ?? []);
            }
        };
        $walk($items);
        Posts::prime($postIds);
        $map = static function (array $items) use (&$map): array {
            foreach ($items as &$it) {
                if ($it['type'] === 'post' && ($p = Posts::find((int)$it['object_id']))) {
                    $it['url'] = Posts::permalink($p);
                    $it['label'] = $it['label'] ?: $p['title'];
                } elseif ($it['type'] === 'term' && ($t = Terms::find((int)$it['object_id']))) {
                    $it['url'] = Terms::link($t);
                    $it['label'] = $it['label'] ?: $t['name'];
                }
                $it['children'] = $map($it['children'] ?? []);
                // Modules can change any item (e.g. point to the translation in the current language).
                $it = (array)Hooks::filter('menu_item', $it, $p ?? null, $t ?? null);
                unset($p, $t);
            }
            return $items;
        };
        return $map($items);
    }

    public static function render(string $location, string $class = 'menu'): string
    {
        $menu = self::byLocation($location);
        if (!$menu || empty($menu['items'])) {
            return '';
        }
        $current = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        // Parent pages of the current item: a menu item linking to one of them is its section.
        $parents = [];
        for ($p = Frontend::$data['post'] ?? null, $n = 0; is_array($p) && !empty($p['parent_id']) && $n < 8; $n++) {
            $parents[(int)$p['parent_id']] = true;
            $p = Posts::find((int)$p['parent_id']);
        }
        $items = self::resolve($menu['items']);
        // Does an item stand for the current page without being it? Its sub-items, its address as a prefix, a parent page, "Also current on".
        $owns = static function (array $it) use (&$owns, $current, $parents): bool {
            if ($it['url'] !== '' && $it['url'] !== '/' && $it['url'] !== $current && str_ends_with($it['url'], '/') && str_starts_with($current, $it['url'])) {
                return true;
            }
            if ($it['type'] === 'post' && isset($parents[(int)$it['object_id']])) {
                return true;
            }
            foreach (preg_split('/\n/', (string)($it['match'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $m) {
                if ($m === $current || (str_contains($m, '*') && preg_match('#^' . str_replace('\*', '.*', preg_quote($m, '#')) . '$#i', $current))) {
                    return true;
                }
            }
            foreach ($it['children'] as $c) {
                if ($c['url'] === $current || $owns($c)) {
                    return true;
                }
            }
            return false;
        };
        $html = static function (array $items, int $depth) use (&$html, $current, $class, $owns): string {
            $out = '<ul class="' . ($depth ? 'sub-menu' : e($class)) . '">';
            foreach ($items as $it) {
                $active = $it['url'] === $current ? ' current' : ($owns($it) ? ' current-parent' : '');
                $has = $it['children'] ? ' has-children' : '';
                $out .= '<li class="menu-item' . $active . $has . ($it['class'] ? ' ' . e($it['class']) : '') . '">';
                $out .= '<a href="' . e($it['url']) . '"' . ($it['target'] ? ' target="_blank" rel="noopener"' : '') . ($active === ' current' ? ' aria-current="page"' : '') . '>' . e($it['label']) . '</a>';
                if ($it['children']) {
                    $out .= $html($it['children'], $depth + 1);
                }
                $out .= '</li>';
            }
            return $out . '</ul>';
        };
        return $html($items, 0);
    }
}
