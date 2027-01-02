<?php
/**
 * Template API for themes. Short, readable helpers:
 *   <?= e(post()['title']) ?>   <?= field('price') ?>   <?php foreach (query(['type'=>'project']) as $p): ?>
 */
declare(strict_types=1);

use Slate\Auth;
use Slate\ContentModel;
use Slate\Csrf;
use Slate\Frontend;
use Slate\Media;
use Slate\Menus;
use Slate\Options;
use Slate\Posts;
use Slate\Seo;
use Slate\Terms;
use Slate\Theme;

function site_name(): string
{
    return (string)Options::get('site_title');
}

function site_tagline(): string
{
    return (string)Options::get('tagline');
}

function home_url(string $path = ''): string
{
    return url($path);
}

function theme_url(string $file = ''): string
{
    return Theme::url($file);
}

function partial(string $name, array $vars = []): void
{
    Theme::partial($name, $vars);
}

/** Current post on single views. */
function post(): ?array
{
    return Frontend::$data['post'] ?? null;
}

/**
 * Print the site's header or footer when one is designed under Design › Templates (Header / Footer) and return true;
 * return false when none is active, so the theme prints its own.
 */
function site_part(string $part): bool
{
    $html = \Slate\Templates::sitePart($part);
    if ($html === null) {
        return false;
    }
    echo $html;
    return true;
}

function page_data(string $key, mixed $default = null): mixed
{
    return Frontend::$data[$key] ?? $default;
}

/**
 * May the older "Edit on page" regions (editable(), {{edit:…}}) be used on this request? Not where the page editor
 * (core/Slate/PageEditor.php) is active: themes then print exactly what visitors get and the page editor does the rest.
 */
function can_frontend_edit(): bool
{
    return Auth::can('frontend_edit') && Auth::can('edit_posts') && !\Slate\PageEditor::context();
}

/**
 * The site logo (Settings › Site identity › Logo) as an <img>, at the logo height set for the header or the footer.
 * Empty when no logo is set.
 */
function site_logo(string $where = 'header', array $attrs = []): string
{
    $id = (int)Options::get('site_logo', 0);
    if (!$id) {
        return '';
    }
    $h = $where === 'footer' ? (int)Options::get('logo_height_footer', 64) : (int)Options::get('logo_height', 48);
    $h = max(16, min(320, $h ?: 48));
    return image($id, $attrs + ['class' => 'site-logo site-logo-' . ($where === 'footer' ? 'footer' : 'header'), 'alt' => site_name(),
        'loading' => $where === 'footer' ? 'lazy' : 'eager', 'sizes' => null, 'srcset' => null, 'style' => 'height:' . $h . 'px;width:auto;max-width:none;display:block']);
}

/** Settings › Appearance › Custom CSS, made safe to print inside <style> (no tags). */
function custom_css(): string
{
    $css = trim((string)Options::get('custom_css', ''));
    return $css === '' ? '' : str_replace('<', '', $css);
}

/** Everything that belongs in <head>: SEO meta, schema, analytics, custom code. */
function slate_head(): void
{
    echo \Slate\ErrorLog::script('frontend'), Seo::head(), "\n";
    $ownDesign = \Slate\HtmlPages::$rendering;
    if (!$ownDesign) {
        echo \Slate\DesignSystem::head(), "\n"; // imported/AI pages keep exactly their own styles
    } elseif (($tokens = \Slate\DesignSystem::designedPageHead(post())) !== '') {
        echo $tokens, "\n"; // AI pages that use the design-system variables get them (not the element styles)
    }
    if (Auth::can('frontend_edit') && Auth::can('edit_posts') && Options::get('admin_bar_frontend', true)) {
        // Admin bar styles (scoped to #slate-bar), also on pages that keep their own design.
        echo '<link rel="stylesheet" href="' . e(asset_url('admin/assets/frontend-edit.css')) . '">' . "\n";
    }
    \Slate\Hooks::action('head');
    if (($css = custom_css()) !== '') {
        echo '<style id="slate-custom-css">', $css, "</style>\n"; // last, so it can adjust imported and theme styles
    }
}

function slate_body_open(): void
{
    echo Seo::bodyOpen(), "\n";
    if (Auth::can('access_admin') && Options::get('admin_bar_frontend', true)) {
        $p = post();
        $edit = $p && Auth::can('edit_posts') ? admin_url('content/' . $p['type'] . '/' . $p['id']) : '';
        echo '<div id="slate-bar" role="toolbar" aria-label="Slate admin bar">'
            . '<a class="sb-logo" href="' . e(admin_url()) . '">' . \Slate\Icons::logo(22) . ' Slate</a>'
            . ($edit ? '<a href="' . e($edit) . '">' . icon('edit', 15) . ' Edit in dashboard</a>' : '')
            . ($p && !\Slate\HtmlPages::$rendering && !\Slate\PageEditor::context() && can_frontend_edit() && ContentModel::supports($p['type'], 'frontend_edit')
                ? '<button type="button" id="sb-edit" data-id="' . (int)$p['id'] . '">' . icon('sparkles', 15) . ' Edit on page</button>'
                . '<button type="button" id="sb-save" hidden>' . icon('check', 15) . ' Save changes</button>'
                . '<button type="button" id="sb-cancel" hidden>Cancel</button>' : '')
            . '<span class="sb-spacer"></span>'
            . '<a href="' . e(admin_url('content/post/new')) . '">' . icon('plus', 15) . ' New</a>'
            . '<a href="' . e(admin_url('logout')) . '?_csrf=' . e(Csrf::token()) . '">' . icon('logout', 15) . '</a>'
            . '</div>';
    }
    \Slate\Hooks::action('body_open');
}

function slate_footer(): void
{
    echo Seo::footer(), "\n";
    if (!\Slate\HtmlPages::$rendering && \Slate\PageEditor::active()) {
        echo \Slate\PageEditor::footerAssets(); // the page editor replaces the older "Edit on page" regions here
    } elseif (!\Slate\HtmlPages::$rendering && can_frontend_edit() && Options::get('admin_bar_frontend', true)) {
        echo '<script>window.SLATE={api:' . json_encode(admin_url('api')) . ',csrf:' . json_encode(Csrf::token())
            . ',media:' . json_encode(admin_url('api/media')) . '};</script>';
        echo '<script src="' . e(asset_url('admin/assets/frontend-edit.js')) . '" defer></script>';
    }
    \Slate\Hooks::action('footer');
}

/** Run a content query and return the items. */
function query(array $args = []): array
{
    $args += ['with_terms' => true, 'count' => false];
    return Posts::query($args)['items'];
}

/** Custom field value of the current (or given) post. */
function field(string $name, ?array $post = null, mixed $default = null): mixed
{
    $post ??= post();
    return $post['fields'][$name] ?? $default;
}

function permalink(?array $post = null): string
{
    $post ??= post();
    return $post ? Posts::permalink($post) : '';
}

function excerpt(?array $post = null, int $length = 160): string
{
    $post ??= post();
    return $post ? Posts::excerpt($post, $length) : '';
}

function post_date(?array $post = null, ?string $format = null): string
{
    $post ??= post();
    return $post ? local_date($post['published_at'] ?: $post['created_at'], $format) : '';
}

/** Terms of a post: terms($post, 'category') */
function terms(?array $post, string $taxonomy): array
{
    $post ??= post();
    if (!$post) {
        return [];
    }
    if (!isset($post['terms'])) {
        $post['terms'] = Terms::forPosts([$post['id']])[$post['id']] ?? [];
    }
    return $post['terms'][$taxonomy] ?? [];
}

function term_link(array $term): string
{
    return Terms::link($term);
}

function menu(string $location, string $class = 'menu'): string
{
    return Menus::render($location, $class);
}

/** URL of a media file; $size full, thumb, or a width (800: the smallest copy at least 800 wide). */
function media_url(?int $id, string $size = 'full'): string
{
    if (!$id) {
        return '';
    }
    return ctype_digit($size) && ($m = Media::find($id)) ? Media::urlFor($m, (int)$size) : Media::url($id, $size);
}

/**
 * Responsive, lazy <img> with alt text (from the media library) and dimensions (prevents layout shift).
 * $attrs: size (full, thumb, or a width such as 800: the smallest copy at least that wide), sizes (how wide it shows,
 * default "(max-width: 800px) 100vw, 800px"), priority (true for the main image above the fold: loads first, never lazy),
 * any HTML attribute. With AVIF copies (Settings) it becomes a <picture> with an AVIF source.
 */
function image(?int $id, array $attrs = []): string
{
    $m = $id ? Media::find($id) : null;
    if (!$m) {
        return '';
    }
    $size = $attrs['size'] ?? 'full';
    $priority = !empty($attrs['priority']);
    unset($attrs['size'], $attrs['priority']);
    if ($priority) {
        $attrs += ['loading' => null, 'fetchpriority' => 'high'];
    }
    $a = [
        'src' => is_numeric($size) ? Media::urlFor($m, (int)$size) : Media::url($m, $size),
        'alt' => $attrs['alt'] ?? $m['alt'],
        'width' => $m['width'] ?: null,
        'height' => $m['height'] ?: null,
        'loading' => Options::get('media_lazy', true) ? 'lazy' : null,
        'decoding' => 'async',
    ];
    $avif = '';
    if ($size !== 'thumb' && ($set = Media::srcset($m))) {
        $a['srcset'] = $set;
        $a['sizes'] = $attrs['sizes'] ?? '(max-width: 800px) 100vw, 800px';
        $avif = Media::srcset($m, true);
    }
    $a = array_merge($a, $attrs);
    $html = '<img';
    foreach ($a as $k => $v) {
        if ($v !== null && $v !== false) {
            $html .= ' ' . e($k) . '="' . e($v) . '"';
        }
    }
    $html .= '>';
    return $avif ? '<picture><source type="image/avif" srcset="' . e($avif) . '" sizes="' . e((string)$a['sizes']) . '">' . $html . '</picture>' : $html;
}

function featured_image(?array $post = null, array $attrs = []): string
{
    $post ??= post();
    return $post && $post['featured_media_id'] ? image((int)$post['featured_media_id'], $attrs) : '';
}

/**
 * Output an editable region. When a team member turns on "Edit on page" it becomes editable in place.
 *   editable('title', 'h1')   editable('content')   editable('field:subtitle', 'p')   editable('field:hero', 'img')
 */
function editable(string $what, string $tag = 'div', ?array $post = null, array $attrs = []): string
{
    $post ??= post();
    if (!$post) {
        return '';
    }
    $tag = preg_replace('/[^a-z0-9]/', '', strtolower($tag)) ?: 'div';
    $fieldDef = null;
    // The page editor is active for this item: same markup as visitors get, the value marked for editing in place.
    $bind = \Slate\PageEditor::bindFor($what, $post);
    if ($what === 'title') {
        $value = e($post['title']);
        $kind = 'text';
    } elseif ($what === 'content') {
        $value = ($bind === '' ? null : \Slate\PageEditor::contentForEditor($post)) ?? (string)$post['content'];
        $kind = 'html';
    } elseif ($what === 'excerpt') {
        $value = e((string)$post['excerpt']);
        $kind = 'text';
    } elseif (str_starts_with($what, 'field:')) {
        $name = substr($what, 6);
        $fieldDef = ContentModel::fieldsFor('post', $post['type'])[$name] ?? ['type' => 'text'];
        $raw = $post['fields'][$name] ?? '';
        $kind = match ($fieldDef['type']) {
            'richtext' => 'html', 'image' => 'image', 'textarea' => 'textarea', default => 'text',
        };
        if ($kind === 'image') {
            $img = image((int)$raw, $attrs);
            if (!can_frontend_edit()) {
                return $bind !== '' && str_starts_with($img, '<img') ? '<img' . $bind . substr($img, 4) : $img;
            }
            return '<span class="slate-editable-img" data-slate-edit="' . e($what) . '" data-slate-kind="image" data-post="' . (int)$post['id'] . '">' . ($img ?: '<span class="slate-img-placeholder">Add image</span>') . '</span>';
        }
        $value = $kind === 'html' ? (string)$raw : ($kind === 'textarea' ? nl2br(e(is_scalar($raw) ? $raw : '')) : e(is_scalar($raw) ? $raw : ''));
    } else {
        return '';
    }
    $attrHtml = '';
    foreach ($attrs as $k => $v) {
        $attrHtml .= ' ' . e($k) . '="' . e($v) . '"';
    }
    if (can_frontend_edit() && ContentModel::supports($post['type'], 'frontend_edit')) {
        $attrHtml .= ' data-slate-edit="' . e($what) . '" data-slate-kind="' . $kind . '" data-post="' . (int)$post['id'] . '"';
    }
    if ($what !== 'content') {
        $attrHtml .= $bind;
    }
    return "<$tag$attrHtml>$value</$tag>";
}

/**
 * Address of page $n of a listing: /blog/ for page 1, /blog/page/2/ after that. $base is the listing's path (default: the
 * current one). Themes and modules build page links with it, so every listing uses the same clean form.
 */
function page_url(int $n, ?string $base = null): string
{
    $base ??= parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = rtrim((string)preg_replace('#/page/\d+/?$#', '', rtrim($base, '/')), '/');
    return $base . '/' . ($n > 1 ? 'page/' . $n . '/' : '');
}

/** Page number of the current listing (1 on its first page). */
function current_page(): int
{
    return Frontend::$page;
}

/**
 * Numbered pagination for a listing: arrow links, then a group of page numbers ("Page numbers shown" in Settings,
 * Reading; 5 by default). Pages 1 to 4 show 1-5, reaching the last number of a group shows the next group (5-9, 9-13),
 * and an ellipsis before or after the group links to the neighbouring pages.
 *
 * $result: ['page' => current page, 'pages' => total] (default: the current listing's query result).
 * $opts:   base   => listing path for the links (default: the current address)
 *          args   => query arguments every page link keeps, e.g. a listing's filters (search "s" is kept anyway)
 *          anchor => fragment added to every link, without "#"
 *          class  => extra classes for the <nav>
 *          window => page numbers shown (default: the Reading setting)
 *          param  => page numbers as this query argument (?pg=2) instead of /page/2/, for lists inside a page
 * Modules add arguments to every listing's links with the "pagination_args" filter.
 */
function paginate(?array $result = null, array $opts = []): string
{
    $result ??= page_data('result');
    $pages = (int)($result['pages'] ?? 1);
    if (!$result || $pages <= 1) {
        return '';
    }
    $cur = max(1, min($pages, (int)($result['page'] ?? 1)));
    $args = (array)($opts['args'] ?? []);
    if (isset($_GET['s'])) {
        $args += ['s' => (string)$_GET['s']];
    }
    $args = (array)\Slate\Hooks::filter('pagination_args', $args, $result);
    $qs = $args ? '?' . http_build_query($args) : '';
    $hash = ($a = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($opts['anchor'] ?? ''))) !== '' ? '#' . $a : '';
    $base = $opts['base'] ?? null;
    if (($param = preg_replace('/[^A-Za-z0-9_]/', '', (string)($opts['param'] ?? ''))) !== '') {
        $path = $base ?? strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?');
        $link = static function (int $n) use ($path, $args, $param, $hash): string {
            $q = $n > 1 ? $args + [$param => $n] : $args;
            return e($path . ($q ? '?' . http_build_query($q) : '') . $hash);
        };
    } else {
        $link = static fn(int $n): string => e(page_url($n, $base) . $qs . $hash);
    }

    // The group of numbers: consecutive groups share their edge page, so the last number of one group opens the next.
    $size = max(3, min(15, (int)($opts['window'] ?? Options::get('pagination_window', 5))));
    $step = $size - 1;
    $start = 1 + $step * intdiv($cur - 1, $step);
    $end = min($pages, $start + $step);
    if ($end - $start < $step) {
        $start = max(1, $end - $step);
    }

    $arrow = static fn(string $d): string => '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="'
        . ($d === 'prev' ? 'M15 5l-7 7 7 7' : 'M9 5l7 7-7 7') . '" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    $class = trim('pagination ' . (string)($opts['class'] ?? ''));
    $out = '<nav class="' . e($class) . '" aria-label="Pagination">';
    $out .= $cur > 1
        ? '<a class="pagination-prev" rel="prev" href="' . $link($cur - 1) . '" aria-label="Previous page">' . $arrow('prev') . '</a>'
        : '<span class="pagination-prev is-disabled" aria-hidden="true">' . $arrow('prev') . '</span>';
    if ($start > 1) {
        $out .= '<a class="pagination-gap" href="' . $link($start - 1) . '" aria-label="Earlier pages">…</a>';
    }
    for ($i = $start; $i <= $end; $i++) {
        $out .= $i === $cur
            ? '<span class="pagination-num is-current" aria-current="page">' . $i . '</span>'
            : '<a class="pagination-num" href="' . $link($i) . '" aria-label="Page ' . $i . '">' . $i . '</a>';
    }
    if ($end < $pages) {
        $out .= '<a class="pagination-gap" href="' . $link($end + 1) . '" aria-label="More pages">…</a>';
    }
    $out .= $cur < $pages
        ? '<a class="pagination-next" rel="next" href="' . $link($cur + 1) . '" aria-label="Next page">' . $arrow('next') . '</a>'
        : '<span class="pagination-next is-disabled" aria-hidden="true">' . $arrow('next') . '</span>';
    return $out . '</nav>';
}

/**
 * Gives every h2 and h3 without an id one made from its text (unique in the page), so sections can be linked
 * (/post/#why-goals-fail) and listed by {{{toc}}}. Ids already in the content are kept.
 */
function heading_ids(string $html): string
{
    $used = [];
    preg_match_all('/\bid="([^"]+)"/i', $html, $m);
    foreach ($m[1] as $id) {
        $used[$id] = true;
    }
    return preg_replace_callback('/<(h[23])(\s[^>]*)?>(.*?)<\/\1>/is', static function ($h) use (&$used) {
        $attrs = $h[2] ?? '';
        if (preg_match('/\bid=/i', $attrs)) {
            return $h[0];
        }
        $base = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(html_entity_decode(strip_tags($h[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), '-');
        $base = mb_substr($base !== '' ? $base : 'section', 0, 60);
        $id = $base;
        for ($n = 2; isset($used[$id]); $n++) {
            $id = $base . '-' . $n;
        }
        $used[$id] = true;
        return '<' . $h[1] . $attrs . ' id="' . e($id) . '">' . $h[3] . '</' . $h[1] . '>';
    }, $html) ?? $html;
}

/**
 * Author of a content item from the user's profile: ['name', 'bio', 'job_title', 'image' (media id), 'image_url', 'url',
 * 'website', 'same_as', 'page_id'], or null. Templates use {{author.name}}, {{author.bio}}, {{author.image}}, {{author.url}}.
 */
function author_info(?array $post = null): ?array
{
    return \Slate\Authors::forPost($post ?? (Frontend::$data['post'] ?? null));
}

/** "Last reviewed" date of a content item (Y-m-d), or null. Templates use {{reviewed}} / {{reviewed:F j, Y}}. */
function reviewed_date(?array $post = null): ?string
{
    $post ??= Frontend::$data['post'] ?? null;
    return $post ? \Slate\Templates::reviewedAt($post) : null;
}

/**
 * Table of contents of the current item: a list of its h2 sections linking to their ids. Empty when the item has
 * fewer than $min sections. Templates use {{{toc}}} or {{{toc:4}}} (minimum sections).
 */
function toc(?array $post = null, int $min = 3, string $title = 'On this page'): string
{
    $post ??= post();
    if (!$post) {
        return '';
    }
    $html = heading_ids((string)$post['content']);
    if (!preg_match_all('/<h2\b[^>]*\bid="([^"]+)"[^>]*>(.*?)<\/h2>/is', $html, $m, PREG_SET_ORDER) || count($m) < max(1, $min)) {
        return '';
    }
    $out = '<nav class="toc" aria-label="' . e($title) . '"><p class="toc-title">' . e($title) . '</p><ol>';
    foreach ($m as $h) {
        $out .= '<li><a href="#' . e(html_entity_decode($h[1], ENT_QUOTES)) . '">' . e(html_entity_decode(trim(strip_tags($h[2])), ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</a></li>';
    }
    return $out . '</ol></nav>';
}

function breadcrumbs(string $sep = '/'): string
{
    $crumbs = Seo::breadcrumbs();
    if (count($crumbs) < 2) {
        return '';
    }
    $out = '<nav class="breadcrumbs" aria-label="Breadcrumb"><ol>';
    $last = count($crumbs) - 1;
    foreach ($crumbs as $i => $c) {
        $out .= '<li>' . ($i === $last ? '<span aria-current="page">' . e($c['label']) . '</span>' : '<a href="' . e($c['url']) . '">' . e($c['label']) . '</a>')
            . ($i < $last ? ' <span class="sep" aria-hidden="true">' . e($sep) . '</span> ' : '') . '</li>';
    }
    return $out . '</ol></nav>';
}

/** Render post content (hook-filterable for modules: shortcodes, forms, etc.). */
function the_content(?array $post = null): string
{
    $post ??= post();
    if (!$post) {
        return '';
    }
    // A team member editing this item on the page gets the same content with editable ids (every other byte unchanged).
    $stored = \Slate\PageEditor::contentForEditor($post) ?? (string)$post['content'];
    $html = \Slate\Hooks::filter('the_content', $stored, $post);
    if (Options::get('content_heading_ids', true)) {
        $html = heading_ids($html);
    }
    if (Options::get('media_lazy', true)) {
        $html = preg_replace('/<img(?![^>]*\bloading=)/i', '<img loading="lazy" decoding="async"', $html);
    }
    return $html;
}
