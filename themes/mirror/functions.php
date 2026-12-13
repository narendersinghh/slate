<?php
/**
 * Site Mirror theme helpers. Data comes from the site migration (option "wpm_site").
 */
declare(strict_types=1);

use Slate\Options;

require_once __DIR__ . '/rebrand.php';

function wpm_site(): array
{
    return Options::get('wpm_site') ?: ['head' => [], 'foot' => [], 'header' => '', 'footer' => '', 'popups' => [], 'body_class' => '', 'lang' => 'en', 'wrap_open' => '', 'wrap_close' => ''];
}

/**
 * Settings › Logo in the imported header or footer. The captured markup prints the old site's name as a link to the
 * homepage; when a logo is set, the first such link whose text is the site name (or that already holds an image)
 * shows the logo instead, at the logo height set for the header or the footer. The link keeps an accessible name.
 */
function wpm_with_logo(string $html, string $where): string
{
    if ($html === '' || !(int)Options::get('site_logo', 0)) {
        return $html;
    }
    $logo = site_logo($where);
    $name = mb_strtolower(trim(html_entity_decode(site_name(), ENT_QUOTES, 'UTF-8')));
    $home = preg_quote(rtrim(home_url(), '/'), '#');
    $done = false;
    return (string)preg_replace_callback('#(<a\b[^>]*\bhref=(["\'])(?:' . $home . ')?/?\2[^>]*>)(.*?)</a>#is',
        static function (array $m) use ($logo, $name, &$done): string {
            $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[3]), ENT_QUOTES, 'UTF-8'))));
            if ($done || ($text !== $name && stripos($m[3], '<img') === false)) {
                return $m[0];
            }
            $done = true;
            $open = preg_replace('#^<a\b#i', '<a data-slate-logo aria-label="' . e(site_name()) . '"', $m[1]);
            return $open . $logo . '</a>';
        }, $html);
}

/**
 * The imported header or footer as printed: template tags in it are rendered ({{site.name}}, {{{component:…}}}, tags
 * from modules), then Settings › Logo replaces the old site name. Edit the markup with the edit_site_part tool.
 */
function wpm_part(string $where): string
{
    $html = (string)(wpm_site()[$where] ?? '');
    if ($html !== '' && str_contains($html, '{{')) {
        $html = \Slate\Templates::render($html, ['post' => post()]);
    }
    return wpm_with_logo($html, $where);
}

/** Print captured <link>/<style>/<script> entries. */
function wpm_assets(array $items): void
{
    foreach ($items as $a) {
        switch ($a['t'] ?? '') {
            case 'css':
                echo '<link rel="stylesheet"' . (!empty($a['id']) ? ' id="' . e($a['id']) . '"' : '') . ' href="' . e($a['href']) . '" media="' . e($a['media'] ?? 'all') . '">', "\n";
                break;
            case 'style':
                echo '<style' . (!empty($a['id']) ? ' id="' . e($a['id']) . '"' : '') . '>' . str_ireplace('</style', '<\/style', (string)$a['css']) . '</style>', "\n";
                break;
            case 'js':
                echo '<script' . (!empty($a['id']) ? ' id="' . e($a['id']) . '"' : '') . ' src="' . e($a['src']) . '"' . (!empty($a['defer']) ? ' defer' : '') . (!empty($a['async']) ? ' async' : '') . (!empty($a['module']) ? ' type="module"' : '') . '></script>', "\n";
                break;
            case 'inline':
                $type = (string)($a['type'] ?? '');
                $js = (string)$a['js'];
                // WordPress's "<handle>-js-before/after" snippets use the script of that handle (jQuery, wp.i18n…). When a
                // visitor's browser blocks or fails to load it, they would throw "jQuery is not defined": run them guarded.
                // (Snippets declaring let/const/class stay as they are, a block would hide those names.)
                if (preg_match('/-js-(before|after)$/', (string)($a['id'] ?? '')) && ($type === '' || $type === 'text/javascript')
                    && !preg_match('/(^|[;{}\s])(let|const|class)\s/', $js)) {
                    $js = "try{\n" . $js . "\n}catch(e){}";
                }
                echo '<script' . (!empty($a['id']) ? ' id="' . e($a['id']) . '"' : '') . ($type !== '' && $type !== 'text/javascript' ? ' type="' . e($type) . '"' : '') . '>'
                    . str_ireplace('</script', '<\/script', $js) . '</script>', "\n";
                break;
        }
    }
}

/** Page-level asset bundle: the current post's captured fields, or an archive snapshot's sidecar. */
function wpm_page_fields(): array
{
    if (isset($GLOBALS['wpm_page_fields'])) {
        return (array)$GLOBALS['wpm_page_fields'];
    }
    $keys = ['_wpm_css' => 1, '_wpm_js' => 1, '_wpm_style' => 1, '_wpm_body_class' => 1];
    $p = post();
    if ($p) {
        $f = (array)($p['fields'] ?? []);
        // Imported items carry their own captured assets (pages may rely on the captured site head alone).
        if (!empty($f['_wpm_css']) || array_key_exists('_wpm_style', $f) || $p['type'] === 'page') {
            return $f;
        }
        // Created in Slate: use the design assets of another item of the same type.
        $row = \Slate\DB::row("SELECT fields FROM {{posts}} WHERE type = :t AND fields LIKE :q ORDER BY id LIMIT 1", ['t' => $p['type'], 'q' => '%"_wpm_css"%']);
        $sib = $row ? (json_decode((string)$row['fields'], true) ?: []) : [];
        return $GLOBALS['wpm_page_fields'] = $f + array_intersect_key($sib, $keys);
    }
    // Listings rendered by a Template: the captured assets of that kind of listing.
    $term = page_data('term');
    $kind = page_data('kind');
    $file = null;
    if ($term) {
        $file = SLATE_CONTENT . '/wpm/archive/term-' . $term['taxonomy'] . '-' . $term['slug'] . '.assets.html';
        if (!is_file($file)) {
            $file = (glob(SLATE_CONTENT . '/wpm/archive/term-' . preg_replace('/[^a-z0-9_-]/', '', $term['taxonomy']) . '-*.assets.html') ?: [null])[0];
        }
    } elseif ($kind === 'archive' || $kind === 'home') {
        $file = SLATE_CONTENT . '/wpm/archive/type-' . preg_replace('/[^a-z0-9_-]/', '', (string)(page_data('type')['slug'] ?? 'post')) . '.assets.html';
    } elseif ($kind === '404') {
        $file = SLATE_CONTENT . '/wpm/archive/special-404.assets.html';
    }
    $data = $file && is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
    return $GLOBALS['wpm_page_fields'] = $data;
}

/**
 * The captured site <head> plus this page's layout CSS in the original cascade order.
 * The head was captured from one page (e.g. the home page, post 1279), so it carries that page's
 * global-1279 / local-1279 files. On another page those slots must hold the page's own
 * global-N / local-N files; appending them at the end lets generic rules beat per-element ones.
 */
function wpm_head_items(): array
{
    $head = wpm_site()['head'] ?? [];
    $re = '#/(?:elementor|generated)/css/(global|local)-(\d+)-frontend-(desktop|tablet|mobile)\.css#';
    $captured = null;
    foreach ($head as $a) {
        if (($a['t'] ?? '') === 'css' && preg_match($re, (string)$a['href'], $m) && $m[1] === 'global') {
            $captured = $m[2];
            break;
        }
    }
    $own = []; // "global/desktop" => [href, ...] in the page's original order
    foreach ((array)(wpm_page_fields()['_wpm_css'] ?? []) as $href) {
        if (preg_match($re, (string)$href, $m) && $m[2] !== $captured) {
            $own[$m[1] . '/' . $m[3]][] = (string)$href;
        }
    }
    if ($captured === null || !$own) {
        $GLOBALS['wpm_css_placed'] = [];
        return $head;
    }
    $placed = [];
    $out = [];
    foreach ($head as $a) {
        if (($a['t'] ?? '') === 'css' && preg_match($re, (string)$a['href'], $m) && $m[2] === $captured) {
            $key = $m[1] . '/' . $m[3];
            if (!empty($own[$key])) {
                foreach ($own[$key] as $href) {
                    $out[] = ['t' => 'css', 'href' => $href, 'media' => $a['media'] ?? 'all'];
                    $placed[$href] = true;
                }
            } elseif ($m[1] === 'global') {
                $out[] = $a; // global classes are site-wide; keep them when the page has no copy
            }
            continue; // the captured page's own local-N CSS does not belong on this page
        }
        $out[] = $a;
    }
    $GLOBALS['wpm_css_placed'] = $placed;
    return $out;
}

function wpm_page_assets(): void
{
    $f = wpm_page_fields();
    if (!$f) {
        return;
    }
    $p = ['fields' => $f];
    $placed = $GLOBALS['wpm_css_placed'] ?? [];
    foreach ((array)($p['fields']['_wpm_css'] ?? []) as $href) {
        if (isset($placed[$href])) {
            continue;
        }
        echo '<link rel="stylesheet" href="' . e((string)$href) . '">', "\n";
    }
    if (!empty($p['fields']['_wpm_style'])) {
        echo '<style>' . str_ireplace('</style', '<\/style', (string)$p['fields']['_wpm_style']) . '</style>', "\n";
    }
}

function wpm_body_class(): string
{
    $classes = wpm_site()['body_class'] . ' ' . (wpm_page_fields()['_wpm_body_class'] ?? '') . ' slate-mirror kind-' . page_data('kind', 'page');
    return trim(preg_replace('/\s+/', ' ', $classes));
}

/** True when the content is a full-page layout (renders without theme chrome around it). */
function wpm_is_layout(?array $p = null): bool
{
    $p ??= post();
    return $p && (str_contains((string)$p['content'], 'data-slatekit-type') || str_contains((string)$p['content'], 'data-elementor-type'));
}

/** Stored snapshot of the original rendered page (dynamic templates, loops, custom field output). */
function wpm_snapshot(string $bucket, string $key): ?string
{
    $f = SLATE_CONTENT . '/wpm/' . preg_replace('/[^a-z0-9_-]/i', '', $bucket) . '/' . preg_replace('/[^a-z0-9_.-]/i', '_', $key) . '.html';
    return is_file($f) ? (string)file_get_contents($f) : null;
}

/** Page-specific scripts captured from the original page (loaded after the global ones). */
function wpm_page_scripts(): void
{
    $p = ['fields' => wpm_page_fields()];
    $global = array_column(wpm_site()['foot'] ?? [], 'src');
    foreach ((array)($p['fields']['_wpm_js'] ?? []) as $js) {
        if (!empty($js['src']) && !in_array($js['src'], $global, true)) {
            echo '<script src="' . e((string)$js['src']) . '"' . (!empty($js['id']) ? ' id="' . e((string)$js['id']) . '"' : '') . '></script>', "\n";
        }
    }
}

/** Use an archive snapshot (and its CSS/JS sidecar) for the current listing, if one exists. */
function wpm_archive_snapshot(string $key): ?string
{
    $snap = wpm_snapshot('archive', $key);
    if ($snap !== null) {
        $meta = wpm_snapshot('archive', $key . '.assets');
        $GLOBALS['wpm_page_fields'] = $meta ? (json_decode($meta, true) ?: []) : [];
    }
    return $snap;
}

/** Snapshot of a single item, unless it was edited in Slate after the import. */
function wpm_single_snapshot(array $p): ?string
{
    $file = SLATE_CONTENT . '/wpm/single/' . (int)$p['id'] . '.html';
    if (!is_file($file) || strtotime($p['updated_at'] . ' UTC') > filemtime($file) + 5) {
        return null;
    }
    return (string)file_get_contents($file);
}
