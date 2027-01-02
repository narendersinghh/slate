<?php
declare(strict_types=1);

namespace Slate;

/**
 * Built-in SEO: titles, meta description, robots, canonical, Open Graph / Twitter,
 * verification tags, JSON-LD schema graph, analytics integrations and custom code.
 */
final class Seo
{
    public const SCHEMA_TYPES = ['WebPage' => 'Web page', 'Article' => 'Article', 'BlogPosting' => 'Blog post', 'NewsArticle' => 'News article',
        'Product' => 'Product', 'Service' => 'Service', 'Event' => 'Event', 'Recipe' => 'Recipe', 'FAQPage' => 'FAQ page',
        'AboutPage' => 'About page', 'ContactPage' => 'Contact page', 'CollectionPage' => 'Collection page',
        'LocalBusiness' => 'Local business', 'Organization' => 'Organization', 'Person' => 'Person', 'Place' => 'Place',
        'JobPosting' => 'Job posting', 'Course' => 'Course', 'Book' => 'Book', 'Movie' => 'Movie', 'CreativeWork' => 'Creative work',
        'None' => 'No schema'];

    /** Request context set by the frontend router. */
    public static array $ctx = ['kind' => 'home'];

    public static function typeDefaults(string $type): array
    {
        $all = Options::get('seo_types') ?: [];
        return ($all[$type] ?? []) + [
            'title_template' => '',
            'robots' => 'index',
            'schema' => $type === 'post' ? 'BlogPosting' : ($type === 'page' ? 'WebPage' : 'Article'),
            'sitemap' => true,
        ];
    }

    /** Per-item SEO from input (editor SEO panel, MCP): every key cleaned, unknown schema types dropped, custom JSON-LD only for unfiltered_html. */
    public static function cleanItemSeo(array $in): array
    {
        $schema = trim((string)($in['schema_custom'] ?? ''));
        if ($schema !== '' && json_decode($schema) === null) {
            $schema = '';
        }
        return [
            'title' => trim(strip_tags((string)($in['title'] ?? ''))),
            'description' => trim(strip_tags((string)($in['description'] ?? ''))),
            'focus_keyword' => trim(strip_tags((string)($in['focus_keyword'] ?? ''))),
            'canonical' => ContentModel::cleanUrl((string)($in['canonical'] ?? '')),
            'robots_index' => in_array($in['robots_index'] ?? 'default', ['default', 'index', 'noindex'], true) ? ($in['robots_index'] ?? 'default') : 'default',
            'nofollow' => !empty($in['nofollow']),
            'og_title' => trim(strip_tags((string)($in['og_title'] ?? ''))),
            'og_description' => trim(strip_tags((string)($in['og_description'] ?? ''))),
            'og_image' => (int)($in['og_image'] ?? 0) ?: null,
            'schema_type' => array_key_exists($in['schema_type'] ?? '', self::SCHEMA_TYPES) ? $in['schema_type'] : '',
            'schema_custom' => Auth::can('unfiltered_html') ? $schema : '',
            // Date the item was last checked for accuracy ({{reviewed}} in templates, lastReviewed in schema).
            'reviewed_at' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $rv = substr(trim((string)($in['reviewed_at'] ?? '')), 0, 10)) && strtotime($rv) ? $rv : '',
        ];
    }

    /** One content type's SEO defaults (SEO › Content types). */
    public static function cleanTypeSettings(array $d): array
    {
        return [
            'title_template' => trim(strip_tags((string)($d['title_template'] ?? ''))),
            'description_template' => trim(preg_replace('/\s+/u', ' ', strip_tags((string)($d['description_template'] ?? '')))),
            'robots' => ($d['robots'] ?? 'index') === 'noindex' ? 'noindex' : 'index',
            'schema' => array_key_exists($d['schema'] ?? '', self::SCHEMA_TYPES) ? $d['schema'] : 'WebPage',
            'sitemap' => !empty($d['sitemap']),
        ];
    }

    /** Save SEO › Content types: [type => settings], [taxonomy => settings] (unknown types and taxonomies are dropped). */
    public static function saveTypeSettings(array $types, array $taxonomies): void
    {
        $out = [];
        foreach ($types as $slug => $d) {
            if (ContentModel::type((string)$slug)) {
                $out[$slug] = self::cleanTypeSettings((array)$d);
            }
        }
        Options::set('seo_types', $out);
        $taxes = [];
        foreach ($taxonomies as $slug => $d) {
            if (ContentModel::taxonomy((string)$slug)) {
                $c = self::cleanTypeSettings((array)$d);
                $taxes[$slug] = ['title_template' => $c['title_template'], 'description_template' => $c['description_template'], 'robots' => $c['robots'], 'sitemap' => $c['sitemap']];
            }
        }
        Options::set('seo_taxonomies', $taxes);
        PageCache::clear();
    }

    /** Clean redirect rules ([from, to, code, regex]); rows without a source, or without a target unless 410 Gone, are dropped. */
    public static function cleanRedirects(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            if (!is_array($r)) {
                continue;
            }
            $from = trim((string)($r['from'] ?? ''));
            $to = trim((string)($r['to'] ?? ''));
            $code = (int)($r['code'] ?? 301);
            if ($from === '' || ($to === '' && $code !== 410)) {
                continue;
            }
            $out[] = ['from' => $from, 'to' => $to, 'code' => in_array($code, [301, 302, 307, 308, 410], true) ? $code : 301, 'regex' => !empty($r['regex'])];
        }
        return $out;
    }

    public static function saveRedirects(array $rows): void
    {
        Options::set('redirects', self::cleanRedirects($rows));
        PageCache::clear();
    }

    public static function taxDefaults(string $tax): array
    {
        $all = Options::get('seo_taxonomies') ?: [];
        return ($all[$tax] ?? []) + ['title_template' => '', 'description_template' => '', 'robots' => $tax === 'tag' ? 'noindex' : 'index', 'sitemap' => $tax !== 'tag'];
    }

    /**
     * Template variables offered in SEO panels and SEO settings: token => [label, example]. $kind 'post' or 'term', $object the item
     * being edited (or null), $sub its post type or taxonomy. Modules add their own with the seo_variables filter (and fill them
     * in on the page with the seo_title / seo_description filters).
     */
    public static function variables(string $kind, ?array $object = null, string $sub = ''): array
    {
        $title = (string)($object['title'] ?? $object['name'] ?? ($kind === 'term' ? 'Term name' : 'Page title'));
        $v = ['%title%' => ['Title', $title], '%site%' => ['Site name', (string)Options::get('site_title')], '%sep%' => ['Separator', (string)Options::get('seo_separator', '-')],
            '%tagline%' => ['Tagline', (string)Options::get('tagline')], '%year%' => ['Year', date('Y')]];
        if ($kind === 'term') {
            $v['%term%'] = ['Term name', $title];
        }
        $sub = $sub !== '' ? $sub : (string)($object['taxonomy'] ?? $object['type'] ?? '');
        return (array)Hooks::filter('seo_variables', $v, $kind, $object, $sub);
    }

    /**
     * Example values for live previews: token => example. Includes the aliases templates may use that are not offered as
     * buttons (%sitename%, %sitedesc%, %page%), so a preview never shows a raw %token% that the page itself fills in.
     */
    public static function previewMap(array $variables): array
    {
        $map = array_map(static fn($v) => (string)($v[1] ?? ''), $variables);
        return $map + ['%sitename%' => (string)Options::get('site_title'), '%sitedesc%' => (string)Options::get('tagline'), '%page%' => ''];
    }

    /** What a term page shows when its own SEO fields are empty: the taxonomy templates, or the term description. */
    public static function termDefaults(array $term): array
    {
        $d = self::taxDefaults((string)$term['taxonomy']);
        return ['title_template' => $d['title_template'] ?: (string)Options::get('seo_title_template', '%title% %sep% %site%'),
            'description_template' => (string)$d['description_template'],
            'description_auto' => str_limit(self::stripCodes((string)($term['description'] ?? '')), 158)];
    }

    public static function vars(string $template, array $extra = []): string
    {
        // Aliases used by imported SEO templates (e.g. %term%, %sitedesc%).
        $extra += ['%term%' => $extra['%title%'] ?? '', '%sitedesc%' => (string)Options::get('tagline')];
        $out = strtr($template, $extra + [
            '%site%' => (string)Options::get('site_title'),
            '%sitename%' => (string)Options::get('site_title'),
            '%tagline%' => (string)Options::get('tagline'),
            '%sep%' => (string)Options::get('seo_separator', '–'),
            '%year%' => date('Y'),
            '%page%' => (self::$ctx['page'] ?? 1) > 1 ? 'Page ' . self::$ctx['page'] : '',
            '%title%' => '',
            '%category%' => '',
        ]);
        $sep = preg_quote((string)Options::get('seo_separator', '–'), '/');
        $out = preg_replace('/\s+/', ' ', $out);
        $out = preg_replace("/^(\s*$sep\s*)+|(\s*$sep\s*)+$/u", '', trim($out));
        return trim((string)$out);
    }

    public static function title(): string
    {
        $c = self::$ctx;
        $global = (string)Options::get('seo_title_template', '%title% %sep% %site%');
        $title = match ($c['kind']) {
            'home' => self::vars((string)Options::get('seo_home_title', '%site% %sep% %tagline%')),
            'single' => self::postTitle($c['post']),
            'term' => self::vars(($c['term']['seo']['title'] ?? '') ?: (self::taxDefaults($c['term']['taxonomy'])['title_template'] ?: $global), ['%title%' => $c['term']['name']]),
            'archive' => self::vars(($c['seo']['title'] ?? '') ?: $global, ['%title%' => $c['title'] ?? '']),
            'search' => self::vars($global, ['%title%' => 'Search results for “' . ($c['query'] ?? '') . '”']),
            '404' => self::vars($global, ['%title%' => 'Page not found']),
            default => (string)Options::get('site_title'),
        };
        if (($c['page'] ?? 1) > 1 && $c['kind'] !== 'single') {
            $title .= ' ' . Options::get('seo_separator', '–') . ' Page ' . $c['page'];
        }
        return Hooks::filter('seo_title', $title, $c);
    }

    public static function postTitle(array $post): string
    {
        if (!empty($post['seo']['title'])) {
            return self::vars($post['seo']['title'], ['%title%' => $post['title']]);
        }
        if (self::isFrontPage($post)) {
            return self::vars((string)Options::get('seo_home_title', '%site% %sep% %tagline%'), ['%title%' => $post['title']]);
        }
        $tpl = self::typeDefaults($post['type'])['title_template'] ?: (string)Options::get('seo_title_template', '%title% %sep% %site%');
        return self::vars($tpl, ['%title%' => $post['title']]);
    }

    public static function description(): string
    {
        $c = self::$ctx;
        $auto = (bool)Options::get('seo_auto_description', true);
        $d = match ($c['kind']) {
            'home' => (string)Options::get('seo_home_description') ?: (string)Options::get('tagline'),
            'single' => ($c['post']['seo']['description'] ?? '') ?: (self::isFrontPage($c['post']) && Options::get('seo_home_description')
                ? (string)Options::get('seo_home_description')
                : ($auto ? self::excerpt($c['post'], 158) : '')),
            'term' => ($c['term']['seo']['description'] ?? '')
                ?: (self::taxDefaults($c['term']['taxonomy'])['description_template'] !== ''
                    ? strtr(self::taxDefaults($c['term']['taxonomy'])['description_template'], ['%title%' => $c['term']['name'], '%term%' => $c['term']['name']])
                    : ($auto ? str_limit(self::stripCodes((string)$c['term']['description']), 158) : '')),
            'archive' => (string)($c['seo']['description'] ?? ''),
            default => '',
        };
        // Page 2 and later of a listing: its own description ("Page 2: …"), unless the text places %page% itself.
        if (($c['page'] ?? 1) > 1 && $c['kind'] !== 'single' && trim($d) !== '' && !str_contains($d, '%page%')) {
            $d = 'Page ' . (int)$c['page'] . ': ' . $d;
        }
        return Hooks::filter('seo_description', self::vars($d), $c);
    }

    public static function robots(): string
    {
        $c = self::$ctx;
        if (Options::get('seo_noindex_site') || PreviewLinks::$active) {
            return 'noindex, nofollow';
        }
        $index = 'index';
        $follow = 'follow';
        switch ($c['kind']) {
            case 'single':
                $seo = $c['post']['seo'];
                $index = ($seo['robots_index'] ?? 'default') === 'default' ? self::typeDefaults($c['post']['type'])['robots'] : $seo['robots_index'];
                $follow = !empty($seo['nofollow']) ? 'nofollow' : 'follow';
                if ($c['post']['status'] !== 'publish') {
                    $index = 'noindex';
                }
                break;
            case 'term':
                $seo = $c['term']['seo'];
                $index = ($seo['robots_index'] ?? 'default') === 'default' ? self::taxDefaults($c['term']['taxonomy'])['robots'] : $seo['robots_index'];
                break;
            case 'search':
                $index = Options::get('seo_noindex_search', true) ? 'noindex' : 'index';
                break;
            case '404':
                $index = 'noindex';
                break;
            case 'archive':
                // Module pages pass ['seo' => ['description' => …, 'robots_index' => 'noindex']] in Seo::$ctx.
                if (in_array($c['seo']['robots_index'] ?? '', ['index', 'noindex'], true)) {
                    $index = $c['seo']['robots_index'];
                }
                break;
        }
        if (($c['page'] ?? 1) > 1 && Options::get('seo_noindex_paged')) {
            $index = 'noindex';
        }
        $out = "$index, $follow";
        if ($index === 'index' && Options::get('seo_max_snippet', true)) {
            $out .= ', max-snippet:-1, max-image-preview:large, max-video-preview:-1';
        }
        return Hooks::filter('seo_robots', $out, $c);
    }

    /**
     * Published content and terms whose own robots setting differs from their type's default (noindex where the type
     * is indexed, index where it is not, nofollow): often values a migration brought from the previous site.
     * @return array{total:int, items:list<array{ref:string, kind:string, id:int, title:string, type:string, url:string, edit:string, robots:string, default:string}>}
     */
    public static function robotsOverrides(int $limit = 200): array
    {
        $items = [];
        $types = [];
        foreach (ContentModel::types() as $slug => $t) {
            $types[$slug] = (string)($t['singular'] ?? $slug);
        }
        foreach (self::overrideRows() as [$kind, $row, $seo]) {
            $default = $kind === 'post' ? self::typeDefaults($row['type'])['robots'] : self::taxDefaults($row['taxonomy'])['robots'];
            $index = ($seo['robots_index'] ?? 'default') === 'default' ? $default : $seo['robots_index'];
            $nofollow = $kind === 'post' && !empty($seo['nofollow']);
            if (count($items) < $limit || $limit === 0) {
                $post = $kind === 'post' ? Posts::hydrate($row) : null;
                $items[] = ['ref' => $kind . ':' . $row['id'], 'kind' => $kind, 'id' => (int)$row['id'],
                    'title' => (string)($kind === 'post' ? $row['title'] : $row['name']),
                    'type' => $kind === 'post' ? ($types[$row['type']] ?? $row['type']) : ucfirst(str_replace(['-', '_'], ' ', (string)$row['taxonomy'])),
                    'url' => $post ? Posts::permalink($post) : Terms::link($row),
                    'edit' => $kind === 'post' ? 'content/' . $row['type'] . '/' . $row['id'] : 'terms/' . $row['taxonomy'] . '/' . $row['id'],
                    'robots' => $index . ', ' . ($nofollow ? 'nofollow' : 'follow'), 'default' => $default . ', follow'];
            }
        }
        return ['total' => count(self::overrideRows()), 'items' => $items];
    }

    /**
     * Set the robots of published content and terms back to their type's default. $refs: ["post:12", "term:5"] to reset
     * only those; null resets every item robotsOverrides() lists. Returns the number of items changed.
     */
    public static function resetRobots(?array $refs = null): int
    {
        $want = $refs === null ? null : array_flip(array_map('strval', $refs));
        $n = 0;
        foreach (self::overrideRows() as [$kind, $row, $seo]) {
            if ($want !== null && !isset($want[$kind . ':' . $row['id']])) {
                continue;
            }
            $seo['robots_index'] = 'default';
            unset($seo['nofollow']);
            if ($kind === 'post') {
                $seo['nofollow'] = false;
            }
            DB::update($kind === 'post' ? 'posts' : 'terms', ['seo' => json_encode($seo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)], ['id' => $row['id']]);
            $n++;
        }
        if ($n) {
            self::$overrideRows = null;
            Posts::flush();
            Terms::flush();
            PageCache::clear();
            log_activity('seo_robots_reset', $n . ' item' . ($n === 1 ? '' : 's') . ' back to the default of their type');
        }
        return $n;
    }

    /**
     * Content with its own custom JSON-LD (SEO › Custom schema). After a migration this is often the previous SEO plugin's
     * whole graph (WebSite, Organization, WebPage, Article, author), which repeats and contradicts what Slate already outputs.
     */
    public static function customSchemaItems(int $limit = 200): array
    {
        $rows = DB::all("SELECT id, type, title, slug, status, seo FROM {{posts}} WHERE seo LIKE '%\"schema_custom\":\"%' AND seo NOT LIKE '%\"schema_custom\":\"\"%' ORDER BY type, title");
        $items = [];
        foreach ($rows as $row) {
            $seo = json_decode((string)$row['seo'], true) ?: [];
            $json = trim((string)($seo['schema_custom'] ?? ''));
            if ($json === '') {
                continue;
            }
            if (count($items) < $limit || $limit === 0) {
                $d = json_decode($json, true);
                $nodes = is_array($d) ? ($d['@graph'] ?? (array_is_list($d) ? $d : [$d])) : [];
                $items[] = ['ref' => 'post:' . $row['id'], 'id' => (int)$row['id'], 'type' => $row['type'], 'title' => $row['title'], 'status' => $row['status'],
                    'schema_types' => array_values(array_unique(array_filter(array_map(static fn($n) => is_array($n) ? implode('/', (array)($n['@type'] ?? '')) : '', (array)$nodes)))),
                    'bytes' => strlen($json)];
            }
        }
        return ['total' => count(array_filter($rows, static fn($r) => trim((string)((json_decode((string)$r['seo'], true) ?: [])['schema_custom'] ?? '')) !== '')), 'items' => $items];
    }

    /** Empty the custom JSON-LD of content. $refs: ["post:12"] for only those; null empties every item customSchemaItems() lists. */
    public static function clearCustomSchema(?array $refs = null): int
    {
        $want = $refs === null ? null : array_flip(array_map('strval', $refs));
        $n = 0;
        foreach (DB::all("SELECT id, seo FROM {{posts}} WHERE seo LIKE '%\"schema_custom\":\"%'") as $row) {
            if ($want !== null && !isset($want['post:' . $row['id']])) {
                continue;
            }
            $seo = json_decode((string)$row['seo'], true) ?: [];
            if (trim((string)($seo['schema_custom'] ?? '')) === '') {
                continue;
            }
            $seo['schema_custom'] = '';
            DB::update('posts', ['seo' => json_encode($seo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)], ['id' => $row['id']]);
            $n++;
        }
        if ($n) {
            Posts::flush();
            PageCache::clear();
            log_activity('seo_custom_schema_cleared', $n . ' item' . ($n === 1 ? '' : 's'));
        }
        return $n;
    }

    private static ?array $overrideRows = null;

    /** [kind, row, seo] of published content and terms whose robots differ from the default of their type (one query each). */
    private static function overrideRows(): array
    {
        if (self::$overrideRows !== null) {
            return self::$overrideRows;
        }
        // A preselection on the stored JSON (written without spaces), checked exactly below.
        $like = "(seo LIKE '%\"robots_index\":\"noindex\"%' OR seo LIKE '%\"robots_index\":\"index\"%' OR seo LIKE '%\"nofollow\":true%')";
        $out = [];
        foreach (DB::all("SELECT * FROM {{posts}} WHERE status = 'publish' AND $like ORDER BY type, title") as $row) {
            $seo = json_decode((string)$row['seo'], true) ?: [];
            $own = $seo['robots_index'] ?? 'default';
            if (($own !== 'default' && $own !== self::typeDefaults($row['type'])['robots']) || !empty($seo['nofollow'])) {
                $out[] = ['post', $row, $seo];
            }
        }
        foreach (DB::all("SELECT * FROM {{terms}} WHERE $like ORDER BY taxonomy, name") as $row) {
            $seo = json_decode((string)$row['seo'], true) ?: [];
            $own = $seo['robots_index'] ?? 'default';
            if ($own !== 'default' && $own !== self::taxDefaults($row['taxonomy'])['robots']) {
                $out[] = ['term', $row, $seo];
            }
        }
        return self::$overrideRows = $out;
    }

    public static function canonical(): string
    {
        $c = self::$ctx;
        $url = match ($c['kind']) {
            'home' => site_url(),
            'single' => ($c['post']['seo']['canonical'] ?? '') ?: Posts::permalink($c['post'], true),
            'term' => Terms::link($c['term'], true),
            'archive' => $c['url'] ?? site_url(),
            default => '',
        };
        if ($url && ($c['page'] ?? 1) > 1 && $c['kind'] !== 'single') {
            $url = rtrim($url, '/') . '/page/' . $c['page'] . '/';
        }
        return $url;
    }

    public static function image(): ?array
    {
        $c = self::$ctx;
        $id = 0;
        if ($c['kind'] === 'single') {
            $id = (int)($c['post']['seo']['og_image'] ?? 0) ?: (int)($c['post']['featured_media_id'] ?? 0)
                ?: StructuredData::typeImage((string)$c['post']['type']);
        }
        $id = $id ?: (int)Options::get('seo_og_default_image');
        $m = $id ? Media::find($id) : null;
        return $m ? ['url' => site_url('content/uploads/' . $m['path']), 'width' => $m['width'], 'height' => $m['height'], 'alt' => $m['alt'], 'mime' => $m['mime']] : null;
    }

    /** Shortcodes ([form slug="x"], [/x]) and template tags ({{form:x}}) never belong in descriptions. */
    public static function stripCodes(string $text): string
    {
        if (!str_contains($text, '[') && !str_contains($text, '{{')) {
            return $text;
        }
        $text = (string)preg_replace('/\{\{.*?\}\}/s', ' ', $text);
        return (string)preg_replace('/\[\/?[a-z][a-z0-9_-]*(?:\s[^\]]*)?\]/i', ' ', $text);
    }

    /** Posts::excerpt() without shortcodes and template tags, for meta, social and schema descriptions. */
    public static function excerpt(array $post, int $length = 160): string
    {
        return str_limit(self::stripCodes((string)($post['excerpt'] ?: $post['content'])), $length);
    }

    public static function isFrontPage(array $post): bool
    {
        return Options::get('front_page') === 'page' && (int)Options::get('front_page_id') === (int)$post['id'];
    }

    /** Everything printed in <head>. */
    public static function head(): string
    {
        $h = [];
        $title = self::title();
        $desc = self::description();
        $h[] = '<title>' . e($title) . '</title>';
        if ($desc !== '') {
            $h[] = '<meta name="description" content="' . e($desc) . '">';
        }
        $h[] = '<meta name="robots" content="' . e(self::robots()) . '">';
        if (Options::get('seo_canonical', true) && ($canonical = self::canonical())) {
            $h[] = '<link rel="canonical" href="' . e($canonical) . '">';
        }
        foreach (['gsc_verification' => 'google-site-verification', 'bing_verification' => 'msvalidate.01',
                     'yandex_verification' => 'yandex-verification', 'pinterest_verification' => 'p:domain_verify'] as $opt => $name) {
            if ($v = trim((string)Options::get($opt))) {
                // Accept either the value or the full meta tag pasted by the user.
                if (preg_match('/content=["\']([^"\']+)/', $v, $m)) {
                    $v = $m[1];
                }
                $h[] = '<meta name="' . $name . '" content="' . e($v) . '">';
            }
        }
        if ($icon = (int)Options::get('site_icon')) {
            $h[] = '<link rel="icon" href="' . e(Media::url($icon)) . '">';
            $h[] = '<link rel="apple-touch-icon" href="' . e(Media::url($icon)) . '">';
        }
        if (Options::get('seo_sitemap_enabled', true)) {
            $h[] = '<link rel="sitemap" type="application/xml" href="' . e(url('sitemap.xml')) . '">';
        }
        foreach (array_filter(array_map('trim', explode("\n", (string)Options::get('perf_preconnect')))) as $origin) {
            $h[] = '<link rel="preconnect" href="' . e($origin) . '" crossorigin>';
        }
        if (Options::get('seo_og_enabled', true)) {
            $h = array_merge($h, self::openGraph($title, $desc));
        }
        if (Options::get('seo_schema_enabled', true) && self::$ctx['kind'] !== '404') {
            $graph = self::schema();
            if ($graph) {
                $h[] = '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@graph' => $graph],
                        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
            }
        }
        $h[] = self::trackingHead();
        $h[] = (string)Options::get('code_head');
        return Hooks::filter('seo_head', implode("\n", array_filter($h)));
    }

    private static function openGraph(string $title, string $desc): array
    {
        $c = self::$ctx;
        $isArticle = $c['kind'] === 'single' && $c['post']['type'] !== 'page';
        $ogTitle = $c['kind'] === 'single' ? (($c['post']['seo']['og_title'] ?? '') ?: $title) : $title;
        $ogDesc = $c['kind'] === 'single' ? (($c['post']['seo']['og_description'] ?? '') ?: $desc) : $desc;
        $o = [
            '<meta property="og:locale" content="' . e(str_replace('-', '_', (string)Options::get('language', 'en'))) . '">',
            '<meta property="og:type" content="' . ($isArticle ? 'article' : 'website') . '">',
            '<meta property="og:title" content="' . e($ogTitle) . '">',
            '<meta property="og:site_name" content="' . e((string)Options::get('site_title')) . '">',
        ];
        if ($ogDesc) {
            $o[] = '<meta property="og:description" content="' . e($ogDesc) . '">';
        }
        if ($canonical = self::canonical()) {
            $o[] = '<meta property="og:url" content="' . e($canonical) . '">';
        }
        if ($img = self::image()) {
            $o[] = '<meta property="og:image" content="' . e($img['url']) . '">';
            if ($img['width']) {
                $o[] = '<meta property="og:image:width" content="' . (int)$img['width'] . '">';
                $o[] = '<meta property="og:image:height" content="' . (int)$img['height'] . '">';
            }
            if ($img['alt']) {
                $o[] = '<meta property="og:image:alt" content="' . e($img['alt']) . '">';
            }
            $o[] = '<meta property="og:image:type" content="' . e($img['mime']) . '">';
        }
        if ($isArticle) {
            $o[] = '<meta property="article:published_time" content="' . e(gmdate('c', strtotime($c['post']['published_at'] . ' UTC'))) . '">';
            $o[] = '<meta property="article:modified_time" content="' . e(gmdate('c', strtotime($c['post']['updated_at'] . ' UTC'))) . '">';
        }
        if ($fb = Options::get('seo_facebook_app_id')) {
            $o[] = '<meta property="fb:app_id" content="' . e($fb) . '">';
        }
        $o[] = '<meta name="twitter:card" content="' . e((string)Options::get('seo_twitter_card', 'summary_large_image')) . '">';
        if ($tw = Options::get('seo_twitter_site')) {
            $o[] = '<meta name="twitter:site" content="' . e('@' . ltrim($tw, '@')) . '">';
        }
        return $o;
    }

    public static function schema(): array
    {
        $c = self::$ctx;
        $home = site_url();
        $entityType = (string)Options::get('seo_schema_entity', 'Organization');
        $entityId = $home . '#' . ($entityType === 'Person' ? 'person' : 'organization');
        $graph = [];

        $entity = ['@type' => $entityType, '@id' => $entityId, 'name' => Options::get('seo_schema_name') ?: Options::get('site_title'), 'url' => $home];
        if ($logo = (int)(Options::get('seo_schema_logo') ?: Options::get('site_logo'))) {
            $m = Media::find($logo);
            if ($m) {
                $entity[$entityType === 'Person' ? 'image' : 'logo'] = ['@type' => 'ImageObject', 'url' => site_url('content/uploads/' . $m['path']),
                    'width' => (int)$m['width'], 'height' => (int)$m['height']];
            }
        }
        if ($phone = Options::get('seo_schema_phone')) {
            $entity['telephone'] = $phone;
        }
        if ($addr = trim((string)Options::get('seo_schema_address'))) {
            $entity['address'] = preg_replace('/\s*\n\s*/', ', ', $addr);
        }
        $sameAs = array_values(array_filter(array_map('trim', explode("\n", (string)Options::get('seo_schema_same_as')))));
        if ($sameAs) {
            $entity['sameAs'] = $sameAs;
        }
        $graph[] = $entity;

        $website = ['@type' => 'WebSite', '@id' => $home . '#website', 'url' => $home, 'name' => Options::get('site_title'),
            'description' => Options::get('tagline'), 'publisher' => ['@id' => $entityId], 'inLanguage' => Options::get('language', 'en')];
        if (Options::get('seo_schema_sitelinks_search', true)) {
            $website['potentialAction'] = ['@type' => 'SearchAction', 'target' => ['@type' => 'EntryPoint', 'urlTemplate' => $home . '?s={search_term_string}'],
                'query-input' => 'required name=search_term_string'];
        }
        $graph[] = $website;

        $canonical = self::canonical() ?: $home;
        $page = ['@type' => 'WebPage', '@id' => $canonical . '#webpage', 'url' => $canonical, 'name' => self::title(),
            'isPartOf' => ['@id' => $home . '#website'], 'inLanguage' => Options::get('language', 'en')];
        if ($d = self::description()) {
            $page['description'] = $d;
        }
        if ($c['kind'] === 'term' || $c['kind'] === 'archive') {
            $page['@type'] = 'CollectionPage';
        }

        if ($c['kind'] === 'single') {
            $post = $c['post'];
            $type = ($post['seo']['schema_type'] ?? '') ?: self::typeDefaults($post['type'])['schema'];
            $img = self::image();
            if ($img) {
                $page['primaryImageOfPage'] = ['@type' => 'ImageObject', 'url' => $img['url']];
            }
            $page['datePublished'] = $post['published_at'] ? gmdate('c', strtotime($post['published_at'] . ' UTC')) : null;
            $page['dateModified'] = gmdate('c', strtotime($post['updated_at'] . ' UTC'));
            if ($reviewed = Templates::reviewedAt($post)) {
                $page['lastReviewed'] = $reviewed;
            }
            if (in_array($type, ['AboutPage', 'ContactPage', 'FAQPage', 'CollectionPage'], true)) {
                $page['@type'] = $type;
            } elseif ($type !== 'WebPage' && $type !== 'None') {
                // Mapped schema types (SEO › Schema by type). Null: a pre-existing type without a mapping keeps its original output.
                $node = StructuredData::node($type, $post, $canonical, $entityId);
                if ($node === null) {
                    $node = ['@type' => $type, '@id' => $canonical . '#' . strtolower($type), 'mainEntityOfPage' => ['@id' => $canonical . '#webpage']];
                    if (in_array($type, ['Article', 'BlogPosting', 'NewsArticle'], true)) {
                        $author = Authors::forPost($post);
                        $node += ['headline' => mb_substr($post['title'], 0, 110), 'datePublished' => $page['datePublished'], 'dateModified' => $page['dateModified'],
                            'publisher' => ['@id' => $entityId], 'author' => Options::get('seo_article_author', 'person') === 'organization'
                                ? ['@id' => $entityId]
                                : ($author ? Authors::schema($author) : ['@type' => 'Person', 'name' => (string)Options::get('site_title')])];
                        // Section (first category), keywords (tags) and length help search engines classify the article.
                        $terms = $post['terms'] ?? (Terms::forPosts([(int)$post['id']])[(int)$post['id']] ?? []);
                        $cats = array_column($terms['category'] ?? [], 'name');
                        $tags = array_column($terms['tag'] ?? [], 'name');
                        if ($cats) {
                            $node['articleSection'] = $cats[0];
                        }
                        if ($tags) {
                            $node['keywords'] = implode(', ', $tags);
                        }
                        $node['wordCount'] = str_word_count(strip_tags((string)$post['content']));
                    } else {
                        $node['name'] = $post['title'];
                    }
                    if ($d = self::description()) {
                        $node['description'] = $d;
                    }
                    if ($img) {
                        $node['image'] = $img['url'];
                    }
                }
                // The author as a full Person (profile link, bio, photo, job title, profiles), also for mapped schema types.
                if (is_array($node['author'] ?? null) && ($node['author']['@type'] ?? '') === 'Person' && ($ai = Authors::forPost($post))
                    && ($node['author']['name'] ?? '') === $ai['name']) {
                    $node['author'] = Authors::schema($ai) + $node['author'];
                }
                $graph[] = Hooks::filter('seo_schema_node', $node, $post);
            }
            // FAQ found in the content (question headings ending in "?"), when turned on.
            if ($type !== 'None' && Options::get('seo_schema_faq') && ($faq = StructuredData::faq((string)$post['content']))) {
                if ($page['@type'] === 'FAQPage') {
                    $page['mainEntity'] = $faq;
                } else {
                    $graph[] = ['@type' => 'FAQPage', '@id' => $canonical . '#faq', 'isPartOf' => ['@id' => $canonical . '#webpage'], 'mainEntity' => $faq];
                }
            }
            if ($type === 'None') {
                $page = null;
            }
        }
        if ($page && $c['kind'] === 'term' && StructuredData::taxMode((string)$c['term']['taxonomy']) === 'itemlist'
            && ($list = StructuredData::itemList((array)($c['items'] ?? []), $canonical, (int)($c['page'] ?? 1), (int)($c['per_page'] ?? 0)))) {
            $page['mainEntity'] = ['@id' => $list['@id']];
            $graph[] = array_filter($page, static fn($v) => $v !== null);
            $graph[] = $list;
            $page = null;
        }
        if ($page) {
            $graph[] = array_filter($page, static fn($v) => $v !== null);
        }

        if (Options::get('seo_schema_breadcrumbs', true) && $c['kind'] !== 'home') {
            $crumbs = self::breadcrumbs();
            if (count($crumbs) > 1) {
                $items = [];
                foreach ($crumbs as $i => $cr) {
                    $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $cr['label'], 'item' => $cr['url']];
                }
                $graph[] = ['@type' => 'BreadcrumbList', '@id' => $canonical . '#breadcrumb', 'itemListElement' => $items];
            }
        }

        // Custom JSON-LD entered on the post.
        if ($c['kind'] === 'single' && !empty($c['post']['seo']['schema_custom'])) {
            $custom = json_decode($c['post']['seo']['schema_custom'], true);
            if (is_array($custom)) {
                $custom = isset($custom['@graph']) ? $custom['@graph'] : (array_is_list($custom) ? $custom : [$custom]);
                $own = array_flip(array_filter(array_map(static fn($n) => $n['@id'] ?? '', $graph)));
                foreach ($custom as $node) {
                    // A node with the @id of one Slate already outputs (#website, #organization, #webpage…) would repeat it with
                    // other values, typically left over from a migration: Slate's own wins.
                    if (is_array($node) && !isset($own[$node['@id'] ?? "\0"])) {
                        unset($node['@context']);
                        $graph[] = $node;
                    }
                }
            }
        }
        return Hooks::filter('seo_schema', $graph, $c);
    }

    /** Breadcrumb trail for the current request: [['label','url']]. */
    public static function breadcrumbs(): array
    {
        $c = self::$ctx;
        $crumbs = [['label' => 'Home', 'url' => site_url()]];
        if ($c['kind'] === 'single') {
            $post = $c['post'];
            $type = ContentModel::type($post['type']);
            if ($post['type'] === 'page') {
                $chain = [];
                $p = $post['parent_id'] ? Posts::find((int)$post['parent_id']) : null;
                $guard = 0;
                while ($p && $guard++ < 10) {
                    array_unshift($chain, ['label' => $p['title'], 'url' => Posts::permalink($p, true)]);
                    $p = $p['parent_id'] ? Posts::find((int)$p['parent_id']) : null;
                }
                $crumbs = array_merge($crumbs, $chain);
            } elseif ($post['type'] === 'post') {
                // Home › Blog › post, when a page lists the posts (Settings › Reading).
                if (Options::get('front_page') === 'page' && ($pp = Posts::find((int)Options::get('posts_page_id'))) && $pp['status'] === 'publish') {
                    $crumbs[] = ['label' => $pp['title'], 'url' => Posts::permalink($pp, true)];
                }
            } elseif (!empty($type['has_archive']) && $type['rewrite'] !== '' && !str_contains($type['rewrite'], '%')) {
                // (an address base with a placeholder, e.g. "%nationality%/profile", has no archive page of its own)
                $crumbs[] = ['label' => $type['plural'], 'url' => site_url(Posts::trail('/' . $type['rewrite']))];
            }
            if (!self::isFrontPage($post)) {
                $crumbs[] = ['label' => $post['title'], 'url' => Posts::permalink($post, true)];
            }
        } elseif ($c['kind'] === 'term') {
            if (Options::get('seo_breadcrumb_parents') && !empty($c['term']['parent_id'])) {
                $chain = [];
                $t = Terms::find((int)$c['term']['parent_id']);
                $guard = 0;
                while ($t && $guard++ < 10) {
                    array_unshift($chain, ['label' => $t['name'], 'url' => Terms::link($t, true)]);
                    $t = $t['parent_id'] ? Terms::find((int)$t['parent_id']) : null;
                }
                $crumbs = array_merge($crumbs, $chain);
            }
            $crumbs[] = ['label' => $c['term']['name'], 'url' => Terms::link($c['term'], true)];
        } elseif ($c['kind'] === 'archive') {
            $crumbs[] = ['label' => $c['title'] ?? '', 'url' => $c['url'] ?? ''];
        }
        // Modules adjust the trail of their own pages (e.g. a country level): [['label' => …, 'url' => …], …]
        return (array)Hooks::filter('seo_breadcrumbs', $crumbs, $c);
    }

    private static function trackingAllowed(): bool
    {
        return !(Options::get('tracking_skip_logged_in', true) && isset($_COOKIE[Session::FLAG]));
    }

    public static function trackingHead(): string
    {
        if (!self::trackingAllowed()) {
            return '<!-- Tracking disabled for logged-in users -->';
        }
        // A consent module prints its defaults here, before any tracker (e.g. Google consent mode).
        $o = [(string)Hooks::filter('tracking_prelude', '')];
        // Trackers without a consent mode of their own can be held until the visitor agrees: tracker => category.
        // A held tracker is printed as <script type="text/plain" data-slate-consent="category">; the module runs it later.
        $gate = (array)Hooks::filter('tracking_consent_gate', []);
        $held = static function (string $tag, string $tracker) use ($gate): string {
            $cat = (string)($gate[$tracker] ?? '');
            if ($cat === '' || !preg_match('/^[a-z-]{1,30}$/', $cat)) {
                return $tag;
            }
            return (string)preg_replace('#<script(?![^>]*\bsrc=)([^>]*)>#i', '<script type="text/plain" data-slate-consent="' . $cat . '"$1>',
                (string)preg_replace('#<script\b([^>]*)\bsrc=#i', '<script type="text/plain" data-slate-consent="' . $cat . '"$1data-src=', $tag));
        };
        if ($gtm = Options::get('gtm_id')) {
            $o[] = "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','" . e($gtm) . "');</script>";
        }
        if ($ga = Options::get('ga4_id')) {
            $o[] = '<script async src="https://www.googletagmanager.com/gtag/js?id=' . e($ga) . '"></script>';
            $o[] = "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','" . e($ga) . "');</script>";
        }
        if ($ads = Options::get('adsense_client')) {
            $o[] = $held('<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . e($ads) . '" crossorigin="anonymous"></script>', 'adsense');
        }
        if ($px = Options::get('meta_pixel_id')) {
            $o[] = $held("<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','" . e($px) . "');fbq('track','PageView');</script>", 'meta_pixel');
        }
        if ($cl = Options::get('clarity_id')) {
            $o[] = $held('<script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script","' . e($cl) . '");</script>', 'clarity');
        }
        return implode("\n", array_filter($o));
    }

    public static function bodyOpen(): string
    {
        $o = [];
        if (self::trackingAllowed() && ($gtm = Options::get('gtm_id'))) {
            $o[] = '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . e($gtm) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
        }
        $o[] = (string)Options::get('code_body');
        return implode("\n", array_filter($o));
    }

    public static function footer(): string
    {
        $o = [];
        if (self::trackingAllowed() && ($li = Options::get('linkedin_partner_id'))) {
            $o[] = '<script>_linkedin_partner_id="' . e($li) . '";window._linkedin_data_partner_ids=window._linkedin_data_partner_ids||[];window._linkedin_data_partner_ids.push(_linkedin_partner_id);(function(l){if(!l){window.lintrk=function(a,b){window.lintrk.q.push([a,b])};window.lintrk.q=[]}var s=document.getElementsByTagName("script")[0];var b=document.createElement("script");b.type="text/javascript";b.async=true;b.src="https://snap.licdn.com/li.lms-analytics/insight.min.js";s.parentNode.insertBefore(b,s);})(window.lintrk);</script>';
        }
        $o[] = (string)Options::get('code_footer');
        return implode("\n", array_filter($o));
    }

    public static function robotsTxt(): string
    {
        if (Options::get('seo_noindex_site')) {
            return "User-agent: *\nDisallow: /\n";
        }
        $txt = (string)Options::get('seo_robots_txt');
        // A private dashboard address is not published here: the login page sends noindex itself. The default /admin/ stays.
        if (admin_slug() !== 'admin') {
            $txt = (string)preg_replace('#^\s*(?:Dis)?allow:\s*/admin(?:/.*)?\s*$\R?#mi', '', $txt);
        }
        $sitemap = Options::get('seo_sitemap_enabled', true) ? site_url('sitemap.xml') : '';
        $txt = str_replace('{sitemap}', $sitemap, $txt);
        if (!$sitemap) {
            $txt = preg_replace('/^Sitemap:\s*$/m', '', $txt);
        }
        return rtrim((string)$txt) . "\n";
    }
}
