<?php
declare(strict_types=1);

namespace Slate;

/** XML sitemaps: /sitemap.xml (index) → /sitemap-{type}-{n}.xml, /sitemap-tax-{taxonomy}.xml */
final class Sitemap
{
    public static function includedTypes(): array
    {
        return array_keys(array_filter(ContentModel::types(), static fn($t, $slug) => !empty($t['public']) && Seo::typeDefaults($slug)['sitemap']
            && Seo::typeDefaults($slug)['robots'] !== 'noindex', ARRAY_FILTER_USE_BOTH));
    }

    public static function includedTaxonomies(): array
    {
        return array_keys(array_filter(ContentModel::taxonomies(), static fn($t, $slug) => !empty($t['public']) && Seo::taxDefaults($slug)['sitemap']
            && Seo::taxDefaults($slug)['robots'] !== 'noindex', ARRAY_FILTER_USE_BOTH));
    }

    /** SQL for an item's last change: its last edit, or the moment it went live when that is later (scheduled content). */
    private const CHANGED = "CASE WHEN published_at IS NOT NULL AND published_at > updated_at THEN published_at ELSE updated_at END";

    /** The newest change of the published items of each term of a taxonomy: [term id => 'Y-m-d H:i:s']. */
    private static function termDates(string $tax): array
    {
        $out = [];
        foreach (DB::all("SELECT tr.term_id t, MAX(" . str_replace(['published_at', 'updated_at'], ['p.published_at', 'p.updated_at'], self::CHANGED) . ") m FROM {{term_relationships}} tr
            INNER JOIN {{terms}} tt ON tt.id = tr.term_id INNER JOIN {{posts}} p ON p.id = tr.post_id WHERE tt.taxonomy = :x AND p.status = 'publish' GROUP BY tr.term_id", ['x' => $tax]) as $r) {
            $out[(int)$r['t']] = (string)$r['m'];
        }
        return $out;
    }

    private static function lastmod(?string $date): string
    {
        return $date ? '<lastmod>' . gmdate('c', strtotime($date . ' UTC')) . '</lastmod>' : '';
    }

    public static function index(): string
    {
        $per = (int)Options::get('seo_sitemap_per_page', 1000);
        $x = ['<?xml version="1.0" encoding="UTF-8"?>', '<?xml-stylesheet type="text/xsl" href="' . e(url('core/assets/sitemap.xsl')) . '"?>',
            '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        foreach (self::includedTypes() as $type) {
            $row = DB::row("SELECT COUNT(*) c, MAX(" . self::CHANGED . ") m FROM {{posts}} WHERE type = :t AND status = 'publish'", ['t' => $type]);
            $pages = (int)ceil(((int)$row['c']) / $per);
            for ($i = 1; $i <= $pages; $i++) {
                $x[] = '<sitemap><loc>' . e(site_url("sitemap-$type-$i.xml")) . '</loc>' . self::lastmod($row['m']) . '</sitemap>';
            }
        }
        foreach (self::includedTaxonomies() as $tax) {
            if (DB::val('SELECT COUNT(*) FROM {{terms}} WHERE taxonomy = :t AND count > 0', ['t' => $tax])) {
                $dates = self::termDates($tax);
                $x[] = '<sitemap><loc>' . e(site_url("sitemap-tax-$tax.xml")) . '</loc>' . self::lastmod($dates ? max($dates) : null) . '</sitemap>';
            }
        }
        $x[] = '</sitemapindex>';
        return implode("\n", $x);
    }

    public static function posts(string $type, int $page): ?string
    {
        if (!in_array($type, self::includedTypes(), true)) {
            return null;
        }
        $per = (int)Options::get('seo_sitemap_per_page', 1000);
        $offset = (max(1, $page) - 1) * $per;
        $rows = DB::all(
            "SELECT * FROM {{posts}} WHERE type = :t AND status = 'publish' ORDER BY published_at DESC LIMIT $per OFFSET $offset",
            ['t' => $type]
        );
        $rows = (array)Hooks::filter('sitemap_posts', $rows, $type, $page);
        if (!$rows && $page > 1) {
            return null;
        }
        $posts = array_map([Posts::class, 'hydrate'], $rows);
        $withImages = Options::get('seo_sitemap_images', true);
        if ($withImages) {
            Media::prime(array_column($posts, 'featured_media_id'));
        }
        $parents = array_filter(array_column($posts, 'parent_id'));
        Posts::prime($parents);
        $x = ['<?xml version="1.0" encoding="UTF-8"?>', '<?xml-stylesheet type="text/xsl" href="' . e(url('core/assets/sitemap.xsl')) . '"?>',
            (string)Hooks::filter('sitemap_urlset', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">')];
        foreach ($posts as $p) {
            $robots = $p['seo']['robots_index'] ?? 'default';
            if ($robots === 'noindex' || !empty($p['seo']['canonical'])) {
                continue;
            }
            // One <url> entry as lines; modules may add lines (e.g. <xhtml:link hreflang>) or return [] to leave it out.
            $entry = ['<url><loc>' . e(Posts::permalink($p, true)) . '</loc>' . self::lastmod(max((string)$p['updated_at'], (string)($p['published_at'] ?? '')))];
            if ($withImages && $p['featured_media_id'] && ($m = Media::find((int)$p['featured_media_id']))) {
                $entry[] = '<image:image><image:loc>' . e(site_url('content/uploads/' . $m['path'])) . '</image:loc></image:image>';
            }
            $entry[] = '</url>';
            foreach ((array)Hooks::filter('sitemap_entry', $entry, $p) as $line) {
                $x[] = (string)$line;
            }
        }
        $x[] = '</urlset>';
        return implode("\n", $x);
    }

    public static function taxonomy(string $tax): ?string
    {
        if (!in_array($tax, self::includedTaxonomies(), true)) {
            return null;
        }
        $x = ['<?xml version="1.0" encoding="UTF-8"?>', '<?xml-stylesheet type="text/xsl" href="' . e(url('core/assets/sitemap.xsl')) . '"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        $dates = self::termDates($tax);
        foreach (Terms::all($tax) as $t) {
            if ($t['count'] > 0 && ($t['seo']['robots_index'] ?? 'default') !== 'noindex') {
                // Modules list every address a term page has (e.g. one per country) with "sitemap_term_urls".
                foreach ((array)Hooks::filter('sitemap_term_urls', [Terms::link($t, true)], $t) as $u) {
                    $x[] = '<url><loc>' . e((string)$u) . '</loc>' . self::lastmod($dates[(int)$t['id']] ?? null) . '</url>';
                }
            }
        }
        $x[] = '</urlset>';
        return implode("\n", $x);
    }
}
