<?php
declare(strict_types=1);

namespace Slate;

/**
 * Popups (Marketing → Popups): modals, slide-ins, bars and full-screen overlays made in Slate and usable on any page.
 * Stored like templates and menus: one autoloaded option ("popups", keyed by id).
 *
 * Placing and opening a popup:
 *   - Where it shows: only where placed, or pages chosen with display conditions (Conditions: front page, items, pages under
 *     a parent, content types, categories, listings, search, 404, addresses such as /blog/*, with exceptions).
 *   - {{popup:slug}} in a template or designed page (or [popup slug="…"] in content) places it on that page.
 *   - Any element with data-popup="slug", or a link to #popup-slug, opens it on click (the popup is added to every page
 *     that has such a trigger, whatever its display rules). Elements with data-popup-close close it.
 *   - Automatic triggers on pages where it is shown: after N seconds, after scrolling N %, on exit intent;
 *     limited by frequency (every page view, once per session, once every N days; remembered in the visitor's browser).
 *
 * Output: Popups::inject() runs on "html_output" (before the page cache stores the page) and adds the markup, a small
 * stylesheet and script (core/assets/popups.css / popups.js) before </body>, only on pages that use a popup. The content
 * is rendered with Templates::render() first, so template tags ({{form:slug}}, {{#query}}, {{site.name}}) work inside.
 */
final class Popups
{
    public const LAYOUTS = ['modal' => 'Modal (centre)', 'slide-in' => 'Slide-in (corner)', 'bar-top' => 'Bar at the top', 'bar-bottom' => 'Bar at the bottom',
        'fullscreen' => 'Full screen'];
    public const POSITIONS = ['bottom-right' => 'Bottom right', 'bottom-left' => 'Bottom left', 'top-right' => 'Top right', 'top-left' => 'Top left'];
    public const SIZES = ['sm' => 'Small (400px)', 'md' => 'Medium (560px)', 'lg' => 'Large (760px)', 'xl' => 'Extra large (960px)'];
    public const FORMATS = ['html' => 'Designed (HTML + CSS)', 'text' => 'Rich text'];
    public const SHOW_ON = ['placed' => 'Only where placed', 'conditions' => 'Pages I choose'];
    /** Earlier settings (still accepted, stored as conditions): every page, single items of some types, some addresses. */
    public const SHOW_ON_OLD = ['all', 'types', 'paths'];
    public const FREQUENCY = ['always' => 'Every page view', 'session' => 'Once per visit (session)', 'days' => 'Once every few days'];
    /** Either capability is enough to manage popups (like menus and the design system). */
    public const CAPS = ['manage_menus', 'manage_settings'];
    private const MAX_HTML = 512 * 1024;
    private const MAX_CSS = 256 * 1024;

    /** Slugs placed on the current page with {{popup:slug}} or [popup slug="…"]. */
    public static array $placed = [];

    public static function canManage(): bool
    {
        foreach (self::CAPS as $cap) {
            if (Auth::can($cap)) {
                return true;
            }
        }
        return false;
    }

    // ------------------------------------------------------------------ storage

    public static function all(): array
    {
        $all = Options::get('popups');
        return is_array($all) ? $all : [];
    }

    /** By id or slug. */
    public static function find(string $key): ?array
    {
        $all = self::all();
        if (isset($all[$key])) {
            return $all[$key];
        }
        foreach ($all as $p) {
            if (($p['slug'] ?? '') === $key) {
                return $p;
            }
        }
        return null;
    }

    public static function defaults(): array
    {
        return [
            'id' => '', 'name' => '', 'slug' => '', 'active' => false, 'format' => 'html', 'content' => '', 'css' => '',
            'layout' => 'modal', 'position' => 'bottom-right', 'size' => 'md', 'width' => 0,
            'overlay' => true, 'close_button' => true, 'close_overlay' => true,
            'on_load' => false, 'delay' => 3, 'on_scroll' => false, 'scroll_percent' => 50, 'on_exit' => false,
            'frequency' => 'session', 'frequency_days' => 7,
            'show_on' => 'placed', 'conditions' => ['show' => [], 'hide' => []], 'types' => [], 'paths' => [], 'exclude_paths' => [],
            'starts_at' => '', 'ends_at' => '', 'created_at' => '', 'updated_at' => '',
        ];
    }

    /**
     * Validate and normalise a popup. $in may be partial: missing keys keep $current's value (or the default).
     * $unfiltered: the author may store any HTML (unfiltered_html); otherwise scripts and event handlers are removed
     * (designed HTML) or the rich text goes through the allow-list Sanitizer.
     */
    public static function clean(array $in, ?array $current = null, bool $unfiltered = false): array
    {
        $p = array_merge(self::defaults(), $current ?? [], $in);
        $str = static fn($v, int $max): string => mb_substr(trim(strip_tags((string)(is_scalar($v) ? $v : ''))), 0, $max);
        $bool = static fn($v): bool => is_string($v) ? !in_array(strtolower($v), ['', '0', 'false', 'off', 'no'], true) : (bool)$v;
        $int = static fn($v, int $min, int $max, int $def): int => is_numeric($v) ? max($min, min($max, (int)$v)) : $def;
        $enum = static fn($v, array $list, string $def): string => is_string($v) && array_key_exists($v, $list) ? $v : $def;
        $lines = static function ($v): array {
            $list = is_array($v) ? $v : preg_split('/[\r\n,]+/', (string)$v);
            $out = [];
            foreach ((array)$list as $line) {
                $line = trim((string)(is_scalar($line) ? $line : ''));
                if ($line === '') {
                    continue;
                }
                $line = (string)(parse_url($line, PHP_URL_PATH) ?? $line); // a full address works too
                $star = str_ends_with($line, '*');
                $line = '/' . trim((string)preg_replace('#[^a-zA-Z0-9/_.~%-]#', '', rtrim($line, '*')), '/');
                $line = ($line === '/' ? '/' : $line . '/') . ($star ? '*' : '');
                $out[] = mb_substr($line, 0, 300);
            }
            return array_values(array_unique(array_slice($out, 0, 100)));
        };
        $date = static function ($v): string {
            $v = substr(trim((string)(is_scalar($v) ? $v : '')), 0, 10);
            return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : '';
        };

        $out = [
            'id' => (string)preg_replace('/[^a-z0-9]/', '', (string)$p['id']),
            'name' => $str($p['name'], 120),
            'slug' => trim((string)preg_replace('/[^a-z0-9-]+/', '-', strtolower((string)(is_scalar($p['slug']) ? $p['slug'] : ''))), '-'),
            'active' => $bool($p['active']),
            'format' => $enum($p['format'], self::FORMATS, 'html'),
            'content' => '',
            'css' => mb_substr(str_ireplace('</style', '', str_replace("\r\n", "\n", (string)(is_scalar($p['css']) ? $p['css'] : ''))), 0, self::MAX_CSS),
            'layout' => $enum($p['layout'], self::LAYOUTS, 'modal'),
            'position' => $enum($p['position'], self::POSITIONS, 'bottom-right'),
            'size' => $enum($p['size'], self::SIZES, 'md'),
            'width' => $int($p['width'], 0, 1600, 0),
            'overlay' => $bool($p['overlay']),
            'close_button' => $bool($p['close_button']),
            'close_overlay' => $bool($p['close_overlay']),
            'on_load' => $bool($p['on_load']),
            'delay' => $int($p['delay'], 0, 3600, 3),
            'on_scroll' => $bool($p['on_scroll']),
            'scroll_percent' => $int($p['scroll_percent'], 1, 100, 50),
            'on_exit' => $bool($p['on_exit']),
            'frequency' => $enum($p['frequency'], self::FREQUENCY, 'session'),
            'frequency_days' => $int($p['frequency_days'], 1, 365, 7),
            'show_on' => in_array($p['show_on'], self::SHOW_ON_OLD, true) ? 'conditions' : $enum($p['show_on'], self::SHOW_ON, 'placed'),
            'conditions' => Conditions::clean($p['conditions'] ?? []),
            'types' => array_values(array_unique(array_filter(array_map(static fn($t) => (string)preg_replace('/[^a-z0-9_-]/', '', strtolower((string)(is_scalar($t) ? $t : ''))),
                is_array($p['types']) ? $p['types'] : preg_split('/[\s,]+/', (string)$p['types']))))),
            'paths' => $lines($p['paths']),
            'exclude_paths' => $lines($p['exclude_paths']),
            'starts_at' => $date($p['starts_at']),
            'ends_at' => $date($p['ends_at']),
            'created_at' => (string)($p['created_at'] ?: now()),
            'updated_at' => (string)($p['updated_at'] ?: now()),
        ];
        // Earlier settings become conditions: every page, single items of some types, addresses, addresses it never shows on.
        if (in_array($p['show_on'], self::SHOW_ON_OLD, true)) {
            $show = match ($p['show_on']) {
                'types' => array_map(static fn($t) => 'type:' . $t, $out['types']),
                'paths' => array_map(static fn($u) => 'url:' . $u, $out['paths']),
                default => [],
            };
            $out['conditions'] = Conditions::clean(['show' => $show, 'hide' => array_map(static fn($u) => 'url:' . $u, $out['exclude_paths'])]);
            if ($p['show_on'] !== 'all' && !$out['conditions']['show']) {
                $out['show_on'] = 'placed'; // types or addresses with none given showed nowhere: not every page now
            }
        }
        $out['types'] = $out['paths'] = $out['exclude_paths'] = [];
        if ($out['width'] > 0 && $out['width'] < 240) {
            $out['width'] = 240;
        }
        if ($out['width'] > 0) {
            $out['size'] = 'md';
        }
        if (strlen($out['slug']) > 60) {
            $out['slug'] = rtrim(substr($out['slug'], 0, 60), '-');
        }
        $html = str_replace("\r\n", "\n", (string)(is_scalar($p['content']) ? $p['content'] : ''));
        if (strlen($html) > self::MAX_HTML) {
            $html = mb_strcut($html, 0, self::MAX_HTML);
        }
        if (!$unfiltered && $html !== '' && (!$current || $html !== (string)($current['content'] ?? '') || $out['format'] !== ($current['format'] ?? ''))) {
            $html = $out['format'] === 'text' ? Sanitizer::html($html) : HtmlPages::stripScripts($html);
        }
        $out['content'] = $html;
        if (!$current && !array_key_exists('overlay', $in) && $out['layout'] === 'slide-in') {
            $out['overlay'] = false; // a new slide-in leaves the page usable unless asked otherwise
        }
        if (in_array($out['layout'], ['bar-top', 'bar-bottom'], true)) {
            $out['overlay'] = false; // bars sit on the page; they never cover it
        }
        if ($out['ends_at'] !== '' && $out['starts_at'] !== '' && $out['ends_at'] < $out['starts_at']) {
            [$out['starts_at'], $out['ends_at']] = [$out['ends_at'], $out['starts_at']];
        }
        return $out;
    }

    /**
     * Create or update (by id). Returns the saved popup. Throws \InvalidArgumentException with a message for the user
     * (missing name, slug taken).
     */
    public static function save(array $in, bool $unfiltered = false): array
    {
        $all = self::all();
        $id = (string)preg_replace('/[^a-z0-9]/', '', (string)($in['id'] ?? ''));
        $current = $id !== '' ? ($all[$id] ?? null) : null;
        if ($id === '' || $id === 'draft' || !$current) {
            $id = 'pp' . bin2hex(random_bytes(4));
        }
        $p = self::clean(['id' => $id, 'updated_at' => now(), 'created_at' => $current['created_at'] ?? now()] + $in, $current, $unfiltered);
        $p['id'] = $id;
        $p['updated_at'] = now();
        if ($p['name'] === '') {
            throw new \InvalidArgumentException('Give the popup a name.');
        }
        if ($p['slug'] === '') {
            $p['slug'] = substr(slugify($p['name']), 0, 60);
        }
        if (!preg_match('/^[a-z0-9]/', $p['slug'])) {
            $p['slug'] = 'popup-' . $p['slug'];
        }
        foreach ($all as $k => $other) {
            if ($k !== $id && ($other['slug'] ?? '') === $p['slug']) {
                if (array_key_exists('slug', $in) && trim((string)$in['slug']) !== '') {
                    throw new \InvalidArgumentException("Another popup already uses the slug “{$p['slug']}”.");
                }
                $p['slug'] = self::uniqueSlug($p['slug'], $all);
                break;
            }
        }
        $all[$id] = $p;
        Options::set('popups', $all);
        PageCache::clear(); // pages show (or stop showing) it
        return $p;
    }

    private static function uniqueSlug(string $base, array $all): string
    {
        $taken = array_flip(array_map(static fn($p) => (string)($p['slug'] ?? ''), $all));
        $base = substr($base, 0, 54);
        for ($n = 2; isset($taken[$base . '-' . $n]); $n++) {
        }
        return $base . '-' . $n;
    }

    /** Copy a popup (switched off, with a new slug). */
    public static function duplicate(string $id): ?array
    {
        $src = self::all()[$id] ?? null;
        if (!$src) {
            return null;
        }
        $copy = array_merge($src, ['id' => '', 'name' => mb_substr($src['name'] . ' (copy)', 0, 120), 'slug' => '', 'active' => false, 'created_at' => '', 'updated_at' => '']);
        $copy['slug'] = self::uniqueSlug((string)$src['slug'], self::all());
        return self::save($copy, true); // the content was already cleaned when it was saved
    }

    public static function delete(string $id): bool
    {
        $all = self::all();
        if (!isset($all[$id])) {
            return false;
        }
        unset($all[$id]);
        Options::set('popups', $all);
        PageCache::clear();
        return true;
    }

    /** [start, end] as Unix times in the site's time zone (null = open). */
    public static function window(array $p): array
    {
        try {
            $tz = new \DateTimeZone((string)option('timezone', 'UTC'));
        } catch (\Throwable) {
            $tz = new \DateTimeZone('UTC');
        }
        $at = static fn(string $d, string $time): ?int => $d === '' ? null : (new \DateTimeImmutable($d . ' ' . $time, $tz))->getTimestamp();
        return [$at((string)($p['starts_at'] ?? ''), '00:00:00'), $at((string)($p['ends_at'] ?? ''), '23:59:59')];
    }

    /** active | off | scheduled | ended */
    public static function status(array $p): string
    {
        if (empty($p['active'])) {
            return 'off';
        }
        [$start, $end] = self::window($p);
        if ($end !== null && $end < time()) {
            return 'ended';
        }
        if ($start !== null && $start > time()) {
            return 'scheduled';
        }
        return 'active';
    }

    /** One line about where a popup shows (lists, MCP). */
    public static function describeRules(array $p): string
    {
        return $p['show_on'] === 'conditions' ? Conditions::summary((array)$p['conditions'], 'Every page') : 'Where placed';
    }

    /** One line about what opens it. */
    public static function describeTriggers(array $p): string
    {
        $t = ['Click'];
        if ($p['on_load']) {
            $t[] = $p['delay'] ? "After {$p['delay']} s" : 'On load';
        }
        if ($p['on_scroll']) {
            $t[] = "Scroll {$p['scroll_percent']} %";
        }
        if ($p['on_exit']) {
            $t[] = 'Exit intent';
        }
        return implode(' · ', $t);
    }

    // ------------------------------------------------------------------ front end

    public static function boot(): void
    {
        Hooks::add('template_tag', [self::class, 'tag']);
        Hooks::add('the_content', [self::class, 'shortcode'], 20);
        Hooks::add('html_output', [self::class, 'inject'], 1); // before modules expand [form …] in the page
    }

    /** {{popup:slug}}: places the popup on this page (prints nothing). */
    public static function tag(mixed $value, string $name = '', string $arg = ''): mixed
    {
        if ($name !== 'popup') {
            return $value;
        }
        $slug = (string)preg_replace('/[^a-z0-9-]/', '', strtolower($arg));
        if ($slug !== '') {
            self::$placed[$slug] = true;
        }
        return '';
    }

    /** [popup slug="…"] in content: places the popup on this page. */
    public static function shortcode(mixed $html): mixed
    {
        if (!is_string($html) || !str_contains($html, '[popup')) {
            return $html;
        }
        return (string)preg_replace_callback('/\[popup\s+slug=["\']?([a-z0-9-]+)["\']?\s*\/?\]/i', static function ($m) {
            self::$placed[strtolower($m[1])] = true;
            return '';
        }, $html);
    }

    /** Slugs this HTML opens: data-popup="slug", href="#popup-slug". */
    public static function references(string $html): array
    {
        $found = [];
        if (preg_match_all('/\sdata-popup\s*=\s*["\']?([a-z0-9-]+)/i', $html, $m)) {
            foreach ($m[1] as $s) {
                $found[strtolower($s)] = true;
            }
        }
        if (preg_match_all('/\shref\s*=\s*["\']?[^"\'\s>]*#popup-([a-z0-9-]+)/i', $html, $m)) {
            foreach ($m[1] as $s) {
                $found[strtolower($s)] = true;
            }
        }
        return array_keys($found);
    }

    /** Do the display conditions show the popup on this request? */
    public static function matches(array $p, string $path, ?array $post, string $kind): bool
    {
        if ($p['show_on'] !== 'conditions') {
            return false;
        }
        $h = Conditions::here($path);
        $h['kind'] = $kind;
        $h['post'] = $kind === 'single' ? $post : null;
        $h['front'] = $kind === 'home' || ($h['post'] && Seo::isFrontPage($h['post']));
        return Conditions::fit((array)$p['conditions'], $h) !== null;
    }

    /** html_output: add the popups this page uses before </body>. */
    public static function inject(mixed $html): mixed
    {
        if (!is_string($html) || ($pos = strripos($html, '</body>')) === false) {
            return $html;
        }
        $preview = self::previewPopup();
        $all = self::all();
        if (!$all && !$preview) {
            return $html;
        }
        // A team member who can edit this page on the site: buttons and previews work, nothing opens by itself over the editor.
        $editing = class_exists(PageEditor::class) && PageEditor::active();
        $bySlug = [];
        foreach ($all as $p) {
            $p = self::clean([], $p, true);
            if (in_array(self::status($p), ['active', 'scheduled'], true)) {
                $bySlug[$p['slug']] = $p; // scheduled ones wait in the browser (the page may be cached until they start)
            }
        }
        $path = App::path();
        $post = Frontend::$data['post'] ?? null;
        $kind = (string)(Frontend::$data['kind'] ?? '');
        $use = []; // slug => auto (bool)
        foreach ($bySlug as $slug => $p) {
            if (isset(self::$placed[$slug]) || self::matches($p, $path, is_array($post) ? $post : null, $kind)) {
                $use[$slug] = !$editing;
            }
        }
        $scan = substr($html, 0, $pos);
        $rendered = [];
        if ($preview) {
            $bySlug[$preview['slug']] = $preview;
            $use[$preview['slug']] = 'preview';
        }
        // Click triggers on the page (and inside popups, which may open each other).
        for ($round = 0; $round < 5; $round++) {
            foreach (self::references($scan) as $slug) {
                if (isset($bySlug[$slug]) && !isset($use[$slug])) {
                    $use[$slug] = false;
                }
            }
            $scan = '';
            foreach ($use as $slug => $auto) {
                if (!isset($rendered[$slug])) {
                    $rendered[$slug] = self::markup($bySlug[$slug], $auto === true, $auto === 'preview');
                    $scan .= $rendered[$slug];
                }
            }
            if ($scan === '') {
                break;
            }
        }
        if (!$rendered) {
            return $html;
        }
        $out = "\n<link rel=\"stylesheet\" href=\"" . e(asset_url('core/assets/popups.css')) . "\">\n" . implode("\n", $rendered)
            . "\n<script src=\"" . e(asset_url('core/assets/popups.js')) . "\" defer></script>\n";
        return substr($html, 0, $pos) . $out . substr($html, $pos);
    }

    /** The popup's HTML (hidden until opened by core/assets/popups.js). */
    public static function markup(array $p, bool $auto = true, bool $preview = false): string
    {
        $slug = $p['slug'];
        [$start, $end] = self::window($p);
        $ctx = ['post' => Frontend::$data['post'] ?? null, 'term' => Frontend::$data['term'] ?? null, 'result' => Frontend::$data['result'] ?? null,
            'archive' => Frontend::$data['archive'] ?? []];
        $body = Templates::render((string)$p['content'], $ctx);
        $modal = $p['layout'] === 'fullscreen' || ($p['overlay'] && !in_array($p['layout'], ['bar-top', 'bar-bottom'], true));
        $data = [
            'data-slate-popup' => $slug,
            'data-layout' => $p['layout'],
            'data-modal' => $modal ? '1' : '0',
            'data-auto' => $auto && ($p['on_load'] || $p['on_scroll'] || $p['on_exit']) ? '1' : '0',
            'data-delay' => $p['on_load'] ? (string)$p['delay'] : '',
            'data-scroll' => $p['on_scroll'] ? (string)$p['scroll_percent'] : '',
            'data-exit' => $p['on_exit'] ? '1' : '',
            'data-freq' => $p['frequency'],
            'data-days' => (string)$p['frequency_days'],
            'data-start' => $start !== null ? (string)($start * 1000) : '',
            'data-end' => $end !== null ? (string)($end * 1000) : '',
            'data-close-overlay' => $p['close_overlay'] ? '1' : '0',
            'data-preview' => $preview ? '1' : '',
        ];
        $attrs = '';
        foreach (array_filter($data, static fn($v) => $v !== '') as $k => $v) {
            $attrs .= ' ' . $k . '="' . e($v) . '"';
        }
        $classes = 'slate-popup slate-popup--' . $p['layout'] . ' slate-popup--' . $p['size'] . ($p['layout'] === 'slide-in' ? ' slate-popup--' . $p['position'] : '')
            . ' slate-popup--' . $p['format'] . ' slate-popup-' . $slug;
        $style = $p['width'] > 0 ? ' style="--slate-popup-width:' . (int)$p['width'] . 'px"' : '';
        $label = e($p['name'] ?: $slug);
        $html = '<div class="' . e($classes) . '" id="popup-' . e($slug) . '"' . $attrs . $style . ' hidden>';
        if ($p['css'] !== '') {
            $html .= '<style>' . $p['css'] . '</style>';
        }
        if ($modal && $p['layout'] !== 'fullscreen') {
            $html .= '<div class="slate-popup__overlay"' . ($p['close_overlay'] ? ' data-popup-close' : '') . ' aria-hidden="true"></div>';
        }
        $html .= '<div class="slate-popup__dialog" role="dialog"' . ($modal ? ' aria-modal="true"' : '') . ' aria-label="' . $label . '" tabindex="-1">';
        if ($p['close_button']) {
            $html .= '<button type="button" class="slate-popup__close" data-popup-close aria-label="Close"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>';
        }
        return $html . '<div class="slate-popup__body">' . $body . '</div></div></div>';
    }

    // ------------------------------------------------------------------ preview (team members only)

    /** Keep the editor's unsaved popup for its preview (this user's session only). */
    public static function putDraft(array $in): array
    {
        Session::start();
        $p = self::clean(['id' => 'draft'] + $in, null, Auth::can('unfiltered_html'));
        $p['slug'] = $p['slug'] !== '' ? $p['slug'] : 'preview';
        $_SESSION['popup_draft'] = $p;
        return $p;
    }

    /** Address that shows a popup (saved id or "draft") on the site. */
    public static function previewUrl(string $id, string $path = '/'): string
    {
        return url(ltrim($path, '/')) . '?slate_popup_preview=' . rawurlencode($id);
    }

    /** ?slate_popup_preview=<id|draft> for people who manage popups: that popup opens at once. */
    private static function previewPopup(): ?array
    {
        $key = (string)preg_replace('/[^a-z0-9]/', '', (string)($_GET['slate_popup_preview'] ?? ''));
        if ($key === '' || !self::canManage()) {
            return null;
        }
        PageCache::skip();
        if ($key === 'draft') {
            Session::start();
            $p = is_array($_SESSION['popup_draft'] ?? null) ? $_SESSION['popup_draft'] : null;
        } else {
            $p = self::all()[$key] ?? null;
        }
        return $p ? self::clean([], $p, true) : null;
    }
}
