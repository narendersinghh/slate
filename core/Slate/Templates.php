<?php
declare(strict_types=1);

namespace Slate;

/**
 * Site-wide templates managed in the admin (Templates): HTML + simple tags, no PHP.
 *
 * Kinds & targets:
 *   single  : <post type>   e.g. single/product, single/page, single/post
 *   archive : <post type>   listing at /products/, blog listing (post)
 *   term    : <taxonomy>    e.g. term/category, term/brand
 *   special : 404 | search, and pages that modules register (filter template_special_pages)
 *
 * Tags (all output is HTML-escaped unless written with triple braces {{{ }}}):
 *   {{title}} {{{content}}} {{excerpt}} {{url}} {{date}} {{date:Y-m-d}} {{modified}} {{author}} {{image}} {{image:thumb}} {{image_url}} {{id}} {{slug}} {{type}}
 *   {{field:name}}  {{{field:name}}}  {{field:name|image}}  {{field:name|date:F j, Y}}  {{field:name|url}}  {{field:name|nl2br}}
 *   {{terms:taxonomy}} (linked list)   {{terms:taxonomy|plain}}
 *   {{form:contact}}  (a form from Content → Forms, by slug or id)
 *   {{popup:newsletter}}  (places a popup from Marketing → Popups on the page; open it with data-popup="newsletter" or href="#popup-newsletter")
 *   {{term.name}} {{term.url}} {{{term.description}}} {{term.field:name|image}} {{#each term.field:repeater}}  (on taxonomy archives)
 *   {{item.fields.color}} (dotted paths into loop items)   filters: |slug |pad2 |host |strip |upper |number |texturize (curly quotes)
 *   Modules add their own tags and blocks (hooks "template_tag", "template_lookup", "template_block").
 *   {{field:name|terms}} (taxonomy field: linked term names)
 *   {{site.name}} {{site.tagline}} {{site.url}} {{site.privacy_url}} {{year}}  {{menu:primary}}  {{{breadcrumbs}}}  {{{pagination}}}
 *   {{{toc}}} {{{toc:4}}} (table of contents from the item's h2 sections; empty below 3, or the given minimum)
 *   {{link:123}} (address of content item 123, follows slug changes)   {{template:header}} {{template:footer}} (the site's active header/footer template)   {{image:thumb|priority}} (main image above the fold)
 *   {{archive.title}} {{{archive.description}}} {{archive.count}}
 *   {{author.name}} {{author.bio}} {{{author.bio}}} (line breaks kept) {{author.image}} {{author.image:full}} {{author.image_url}} {{author.url}}
 *     {{author.job_title}} {{author.website}}  (from the author's profile; {{#if author.image}} … {{/if}})
 *   {{reviewed}} {{reviewed:F j, Y}} (date the item was last reviewed, set in the editor)  {{#if reviewed}} … {{/if}}
 *   {{#if updated}} … {{/if}} (the item was changed at least a day after it was published)
 *   {{data.key}} {{#each data.list}} {{item.name}} {{/each}} {{#if data.key}}  (values a module passes to its own special page)
 *   {{edit:title}} {{edit:content}} {{edit:field:name}}   (editable on the live site for team members)
 *   {{#if field:name}} … {{else}} … {{/if}}   {{#unless …}} … {{/unless}}
 *   {{#each field:repeater}} {{item:sub}} {{{item:sub}}} {{index}} {{/each}}
 *   {{#each terms:taxonomy}} {{item.name}} {{item.url}} {{item.count}} {{/each}}
 *   {{#each related:field}} … post tags … {{/each}}      (relationship field posts)
 *   {{#posts}} … post tags … {{else}} No items {{/posts}}  (items of the current archive / term / search)
 *   {{#query type=product limit=6 orderby=title order=asc term=category:featured}} … {{/query}}
 *     more {{#query}} args (all optional, unknown keys are ignored):
 *       offset=3                     skip the first items
 *       terms=category:news,events   in any of these terms      not_terms=category:old   in none of them
 *       same_term=category           shares a term of this taxonomy with the current item
 *       author=7 | author=current    by this author / by the current item's author
 *       after=2026-01-01 before=2026-12-31   within=30d (7d, 12w, 6m, 1y: the last…)   upcoming=1 (from today on)
 *       date_field=event_date        the date filters use this date field instead of the publish date
 *       field=price op=gt value=10   op: eq (default) ne contains gt gte lt lte
 *       has_image=1   exclude_current=1   orderby=published_at|updated_at|title|menu_order|random|field:name  numeric=1
 *   {{#posts per_page=12 orderby=title order=asc}} on archives sets that page's list (per page, order), see postsArgs()
 *   {{#terms taxonomy=category limit=12 orderby=name|count|id|slug order=asc hide_empty=1}} {{item.name}} {{item.url}} {{item.count}}
 *       {{item.description|strip}} {{item.fields.photo|image_url}} {{/terms}}   (all terms of a taxonomy)
 */
final class Templates
{
    public const KINDS = ['single' => 'Single item', 'archive' => 'Archive / listing', 'term' => 'Taxonomy archive', 'special' => 'Special page', 'header' => 'Header', 'footer' => 'Footer'];
    /** Kinds that design a part around every page (target "site", or one content type's pages) instead of a page. */
    public const PARTS = ['header', 'footer'];
    public const SPECIAL = ['404' => 'Not found (404)', 'search' => 'Search results'];

    /**
     * Display conditions: rules a template shows on ("show") and never shows on ("hide"), stored as "rule" or "rule:value".
     * No show rule means everywhere its kind applies. When several templates in use fit a page, the most specific wins
     * (a specific item before its type, the front page before the whole site), then the most recently saved.
     */
    public const RULES = [
        'all' => 'Entire site', 'front' => 'Front page', 'type' => 'All items of a type', 'item' => 'One item', 'children' => 'Child pages of',
        'in_term' => 'Items in a category or tag', 'archive' => 'Listing of a type', 'tax' => 'Archives of a taxonomy', 'term' => 'Archive of one term',
        'search' => 'Search results', '404' => 'Not found (404)', 'url' => 'Address',
    ];

    /** Rules that fit a kind of template (the target already picks the type, taxonomy or special page). */
    public static function rulesFor(string $kind): array
    {
        return match ($kind) {
            'header', 'footer' => array_keys(self::RULES),
            'single' => ['item', 'children', 'in_term', 'url'],
            'archive' => ['url'],
            'term' => ['term', 'url'],
            default => [],
        };
    }

    /** Clean conditions from a form, the editor or an AI tool: ['show' => ["front", "item:12", "url:/services/*"], 'hide' => […]]. */
    public static function cleanConditions(mixed $in, string $kind): array
    {
        $in = is_string($in) ? json_decode($in, true) : $in;
        $allowed = self::rulesFor($kind);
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

    /** A template's conditions (a header or footer saved for one content type reads as "show on that type"). */
    public static function conditions(array $t): array
    {
        $c = (array)($t['conditions'] ?? []);
        $c = ['show' => array_values((array)($c['show'] ?? [])), 'hide' => array_values((array)($c['hide'] ?? []))];
        if (in_array($t['kind'] ?? '', self::PARTS, true) && ($t['target'] ?? 'site') !== 'site' && !$c['show']) {
            $c['show'] = ['type:' . $t['target']];
        }
        return $c;
    }

    /** What the visitor is looking at, for matching conditions. */
    private static function here(): array
    {
        $d = Frontend::$data;
        $kind = (string)($d['kind'] ?? '');
        $post = $kind === 'single' && is_array($d['post'] ?? null) ? $d['post'] : null;
        return ['kind' => $kind, 'post' => $post, 'term' => is_array($d['term'] ?? null) ? $d['term'] : null,
            'type' => (string)(is_array($d['type'] ?? null) ? ($d['type']['slug'] ?? '') : ''),
            'front' => ($kind === 'home') || ($post && Seo::isFrontPage($post)),
            'path' => (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)];
    }

    /** How specifically a rule fits the page (higher is more specific), or null when it does not. */
    private static function ruleWeight(string $rule, array $h): ?int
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

    /** How well a template's conditions fit the page: null when it must not show, 0 when it has no show rule. */
    private static function fit(array $t, array $h): ?int
    {
        $c = self::conditions($t);
        foreach ($c['hide'] as $r) {
            if (self::ruleWeight($r, $h) !== null) {
                return null;
            }
        }
        if (!$c['show']) {
            return 0;
        }
        $best = null;
        foreach ($c['show'] as $r) {
            $w = self::ruleWeight($r, $h);
            if ($w !== null && $w > ($best ?? 0)) {
                $best = $w;
            }
        }
        return $best;
    }

    /** One rule in words, e.g. "Pages under About us". */
    public static function ruleLabel(string $rule): string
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

    /** Where a template shows, in words: "Front page, Pages under “Services”; not on Search results". */
    public static function summary(array $t): string
    {
        $c = self::conditions($t);
        $base = in_array($t['kind'], self::PARTS, true) ? 'Entire site' : 'All of ' . self::label($t['kind'], (string)$t['target']);
        $s = $c['show'] ? implode(', ', array_map([self::class, 'ruleLabel'], $c['show'])) : $base;
        return $s . ($c['hide'] ? '; not on ' . implode(', ', array_map([self::class, 'ruleLabel'], $c['hide'])) : '');
    }

    /** An address where a header or footer shows (for previews), from its first show rule; "/" when it shows everywhere. */
    public static function exampleUrl(array $t): string
    {
        foreach (self::conditions($t)['show'] as $rule) {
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

    /**
     * Special pages: 404, search, and pages modules render through a template when one exists (filter
     * template_special_pages: key => ['label', 'help', 'icon', 'starter', 'tags']). key => definition.
     */
    public static function specialPages(): array
    {
        $out = ['404' => ['label' => self::SPECIAL['404'], 'help' => 'Shown when an address does not exist', 'icon' => 'alert'],
            'search' => ['label' => self::SPECIAL['search'], 'help' => 'Results of a site search', 'icon' => 'search']];
        foreach ((array)Hooks::filter('template_special_pages', []) as $k => $d) {
            if (is_string($k) && preg_match('/^[a-z0-9][a-z0-9-]{0,60}$/', $k) && !isset($out[$k]) && is_array($d)) {
                $out[$k] = ['label' => (string)($d['label'] ?? ucfirst($k)), 'help' => (string)($d['help'] ?? ''), 'icon' => (string)($d['icon'] ?? 'file'),
                    'starter' => (string)($d['starter'] ?? ''), 'tags' => (string)($d['tags'] ?? '')];
            }
        }
        return $out;
    }

    /** key => label of every special page. */
    public static function specials(): array
    {
        return array_map(static fn($d) => $d['label'], self::specialPages());
    }
    private const MAX_DEPTH = 8;

    private static int $depth = 0;

    /** Header/footer templates being rendered right now (a part never prints itself). */
    private static array $inPart = [];

    /**
     * While a team member edits the current item on the page (PageEditor::begin): ['post' => id] or ['term' => id].
     * Values of that item printed as text by the page's template are then marked with data-se-bind, and lists and
     * module output with <!--se:list--> / <!--se:mod--> comments. Visitors never get any of this.
     */
    public static ?array $bind = null;
    /** Bound values found while rendering: key => kind (text|textarea|html|image). */
    public static array $bound = [];
    /** List blocks of the page's template seen while editing: index => ['name', 'args']. */
    public static array $lists = [];
    /** Items shown by lists while editing (for "Comes from …" hints): ['post' => [id => true], 'term' => [id => true]]. */
    public static array $items = ['post' => [], 'term' => []];
    private static bool $binding = false;
    private const BUILTIN_TAGS = ['form', 'title', 'content', 'excerpt', 'url', 'link', 'id', 'slug', 'type', 'date', 'modified', 'author', 'image',
        'image_url', 'index', 'year', 'menu', 'template', 'breadcrumbs', 'toc', 'pagination', 'edit', 'terms', 'field', 'item', 'else', 'reviewed'];

    public static function all(): array
    {
        $t = Options::get('templates');
        return is_array($t) ? $t : [];
    }

    public static function find(string $id): ?array
    {
        return self::all()[$id] ?? null;
    }

    /** The enabled template for a kind/target (or a preview requested by an editor). */
    public static function resolve(string $kind, string $target): ?array
    {
        $preview = (string)($_GET['slate_template'] ?? '');
        if ($preview !== '' && Auth::can('manage_content_model')) {
            // "draft": the unsaved code from the template editor's live preview (this user's session only).
            if ($preview === 'draft') {
                Session::start();
                $t = is_array($_SESSION['tpl_draft'] ?? null) ? $_SESSION['tpl_draft'] : null;
            } else {
                $t = self::find($preview);
            }
            if ($t && $t['kind'] === $kind) {
                return $t;
            }
        }
        // Every template in use for this kind that fits the page; the most specific wins, then the newest.
        $here = self::here();
        $part = in_array($kind, self::PARTS, true);
        $base = explode('__', $target, 2)[0];
        $best = null;
        $score = -1;
        foreach (self::all() as $t) {
            if (empty($t['enabled']) || $t['kind'] !== $kind) {
                continue;
            }
            // "page__about-us" (one item) comes before "page" (every page).
            $tw = $part ? 0 : ($t['target'] === $target ? ($target !== $base ? 100 : 0) : ($t['target'] === $base ? 0 : null));
            if ($tw === null || ($fit = self::fit($t, $here)) === null) {
                continue;
            }
            if ($tw + $fit > $score || ($tw + $fit === $score && ($t['updated_at'] ?? '') > ($best['updated_at'] ?? ''))) {
                [$best, $score] = [$t, $tw + $fit];
            }
        }
        return $best;
    }

    /** Templates in use for a header or footer, each with where it shows. */
    public static function partsInUse(string $part): array
    {
        return array_values(array_filter(self::all(), static fn($t) => !empty($t['enabled']) && $t['kind'] === $part));
    }

    /**
     * The site's header or footer designed as a template, rendered for the current page, or null when none is active
     * (the theme then prints its own). Themes call it through site_part().
     */
    public static function sitePart(string $part): ?string
    {
        if (!in_array($part, self::PARTS, true)) {
            return null;
        }
        $post = Frontend::$data['post'] ?? null;
        $tpl = self::resolve($part, 'site');
        if (!$tpl) {
            return null;
        }
        self::$inPart[$part] = true;
        try {
            $html = ($tpl['css'] !== '' ? '<style id="tpl-css-' . e($tpl['id']) . '">' . $tpl['css'] . '</style>' : '')
                . self::render($tpl['html'], is_array($post) ? ['post' => $post] : []);
        } finally {
            unset(self::$inPart[$part]);
        }
        return '<div class="site-part site-part-' . $part . '" data-site-part="' . $part . '">' . $html . '</div>';
    }

    /** Keep the editor's unsaved template for its live preview (see resolve()). */
    public static function putDraft(array $in): void
    {
        Session::start();
        $kind = array_key_exists($in['kind'] ?? '', self::KINDS) ? $in['kind'] : 'single';
        $_SESSION['tpl_draft'] = [
            'id' => 'draft', 'name' => 'Preview', 'kind' => $kind, 'target' => preg_replace('/[^a-z0-9_-]/', '', (string)($in['target'] ?? '')),
            'html' => str_replace("\r\n", "\n", (string)($in['html'] ?? '')), 'css' => str_ireplace('</style', '', (string)($in['css'] ?? '')),
            'wrap' => !empty($in['wrap']), 'enabled' => false, 'updated_at' => now(),
        ];
    }

    public static function save(array $in): string
    {
        $all = self::all();
        $id = preg_replace('/[^a-z0-9]/', '', (string)($in['id'] ?? '')) ?: 't' . bin2hex(random_bytes(4));
        if ($id === 'draft') {
            $id = 't' . bin2hex(random_bytes(4));
        }
        $kind = array_key_exists($in['kind'] ?? '', self::KINDS) ? $in['kind'] : 'single';
        $target = preg_replace('/[^a-z0-9_-]/', '', (string)($in['target'] ?? ''));
        // Conditions: kept as they are when not given; a header or footer always targets the site (a type becomes a rule).
        $cond = array_key_exists('conditions', $in) ? self::cleanConditions($in['conditions'], $kind)
            : self::cleanConditions(isset($all[$id]) ? self::conditions($all[$id]) : [], $kind);
        if (in_array($kind, self::PARTS, true)) {
            if ($target !== 'site' && $target !== '' && !$cond['show']) {
                $cond['show'] = ['type:' . $target];
            }
            $target = 'site';
        }
        if (!empty($in['enabled'])) {
            foreach ($all as $k => $t) {
                // One template in use per kind, target and conditions: a new one with the same conditions replaces the old.
                if ($k !== $id && $t['kind'] === $kind && $t['target'] === $target && self::cleanConditions(self::conditions($t), $kind) == $cond) {
                    $all[$k]['enabled'] = false;
                }
            }
        }
        // Keep the previous html/css (last 20 versions) so a change can be undone.
        if (isset($all[$id]) && empty($in['_no_version']) && (($all[$id]['html'] ?? '') !== str_replace("\r\n", "\n", (string)($in['html'] ?? ''))
            || ($all[$id]['css'] ?? '') !== str_replace("\r\n", "\n", (string)($in['css'] ?? '')))) {
            self::pushVersion($id, $all[$id]);
        }
        $all[$id] = [
            'id' => $id,
            'name' => mb_substr(trim(strip_tags((string)($in['name'] ?? ''))) ?: self::label($kind, $target), 0, 120),
            'kind' => $kind,
            'target' => $target,
            'html' => str_replace("\r\n", "\n", (string)($in['html'] ?? '')),
            'css' => str_ireplace('</style', '', str_replace("\r\n", "\n", (string)($in['css'] ?? ''))),
            'wrap' => !empty($in['wrap']),
            'enabled' => !empty($in['enabled']),
            'conditions' => $cond,
            'updated_at' => now(),
        ];
        Options::set('templates', $all);
        PageCache::clear();
        return $id;
    }

    private const VERSIONS = 20;

    /** Earlier versions of a template (newest last): [['html', 'css', 'wrap', 'saved_at', 'user_id'], …]. Stored per template, not autoloaded. */
    public static function versions(string $id): array
    {
        $name = 'template_versions_' . preg_replace('/[^a-z0-9]/', '', $id);
        Options::lazy($name);
        $v = Options::get($name, []);
        return is_array($v) ? array_values($v) : [];
    }

    private static function pushVersion(string $id, array $old): void
    {
        $v = self::versions($id);
        $v[] = ['html' => (string)($old['html'] ?? ''), 'css' => (string)($old['css'] ?? ''), 'wrap' => !empty($old['wrap']),
            'saved_at' => (string)($old['updated_at'] ?? now()), 'user_id' => Auth::id() ?: null];
        Options::set('template_versions_' . preg_replace('/[^a-z0-9]/', '', $id), array_slice($v, -self::VERSIONS), false);
    }

    /** Put back the newest earlier version (and drop it from the list). Returns false when there is none. */
    public static function undo(string $id): bool
    {
        $t = self::find($id);
        $v = self::versions($id);
        if (!$t || !$v) {
            return false;
        }
        $last = array_pop($v);
        Options::set('template_versions_' . preg_replace('/[^a-z0-9]/', '', $id), $v, false);
        self::save(['id' => $id, 'name' => $t['name'], 'kind' => $t['kind'], 'target' => $t['target'], 'html' => $last['html'], 'css' => $last['css'],
            'wrap' => $last['wrap'], 'enabled' => $t['enabled'], '_no_version' => true]);
        return true;
    }

    public static function delete(string $id): void
    {
        $all = self::all();
        unset($all[$id]);
        Options::set('templates', $all);
        PageCache::clear();
    }

    public static function label(string $kind, string $target): string
    {
        if ($kind === 'single' && str_contains($target, '__')) {
            [$ty, $slug] = explode('__', $target, 2);
            $p = Posts::findBySlug($ty, $slug, false);
            return (ContentModel::type($ty)['singular'] ?? ucfirst($ty)) . ' “' . ($p['title'] ?? $slug) . '”, single';
        }
        if (in_array($kind, self::PARTS, true)) {
            return self::KINDS[$kind] . ', ' . ($target === 'site' ? 'whole site' : strtolower(ContentModel::type($target)['plural'] ?? $target));
        }
        return match ($kind) {
            'single' => (ContentModel::type($target)['singular'] ?? ucfirst($target)) . ', single',
            'archive' => (ContentModel::type($target)['plural'] ?? ucfirst($target)) . ', archive',
            'term' => (ContentModel::taxonomy($target)['singular'] ?? ucfirst($target)) . ', archive',
            default => self::specials()[$target] ?? ucfirst($target),
        };
    }

    // ------------------------------------------------------------------ rendering

    /** Render a full page with the template (inside the theme's header/footer when "wrap" is on). */
    public static function renderPage(array $tpl, array $ctx): string
    {
        $body = '';
        if ($tpl['css'] !== '') {
            $body .= '<style id="tpl-css-' . e($tpl['id']) . '">' . $tpl['css'] . '</style>';
        }
        // A team member editing this template on the page gets its static parts marked (PageEditor::templateForEditor).
        $src = PageEditor::templateForEditor($tpl);
        $inner = $src === null ? self::render($tpl['html'], $ctx) : '<!--se:tpl-->' . self::render($src, $ctx) . '<!--/se:tpl-->';
        $body .= '<div class="site-template site-template-' . e($tpl['kind']) . '-' . e($tpl['target']) . '">' . $inner . '</div>';
        if (empty($tpl['wrap'])) {
            ob_start();
            echo '<!doctype html><html ' . html_attrs() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
            slate_head();
            echo '</head><body>';
            slate_body_open();
            echo $body;
            slate_footer();
            echo '</body></html>';
            return (string)ob_get_clean();
        }
        ob_start();
        Theme::wrap($body);
        return (string)ob_get_clean();
    }

    /** Render a template string with a context: ['post'=>?, 'result'=>?, 'term'=>?, 'archive'=>[]]. */
    public static function render(string $tpl, array $ctx): string
    {
        if (++self::$depth > self::MAX_DEPTH) {
            self::$depth--;
            return '';
        }
        // Only the page's own template (not modules' nested templates) marks editable values.
        $prev = self::$binding;
        self::$binding = self::$bind !== null && self::$depth === 1;
        try {
            return self::renderNodes(self::parse($tpl, self::$binding), $ctx);
        } finally {
            self::$binding = $prev;
            self::$depth--;
        }
    }

    /** Parse into a tree: text | var | raw | block(name, args, children, else). */
    private static function parse(string $src, bool $track = false): array
    {
        preg_match_all('/\{\{\{\s*(.+?)\s*\}\}\}|\{\{\s*([#\/]?)([^{}]*?)\s*\}\}/s', $src, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        $tokens = [];
        $pos = 0;
        foreach ($m as $tok) {
            $offset = $tok[0][1];
            if ($offset > $pos) {
                $tokens[] = ['text', substr($src, $pos, $offset - $pos)];
                if ($track) {
                    $hs = self::scanHtml($tokens[count($tokens) - 1][1], $hs ?? ['m' => 'text', 'q' => '', 'raw' => '']);
                }
            }
            $pos = $offset + strlen($tok[0][0]);
            $where = $track ? ($hs ?? ['m' => 'text'])['m'] : '';
            if (isset($tok[1]) && $tok[1][1] !== -1 && $tok[1][0] !== '') {
                $tokens[] = ['raw', trim($tok[1][0]), $where];
                continue;
            }
            $sigil = $tok[2][0] ?? '';
            $expr = trim($tok[3][0] ?? '');
            if ($sigil === '#') {
                [$name, $args] = array_pad(preg_split('/\s+/', $expr, 2), 2, '');
                $tokens[] = ['open', $name, trim((string)$args), $where, in_array($name, ['if', 'unless'], true) ? null : ($bi = ($bi ?? -1) + 1)];
            } elseif ($sigil === '/') {
                $tokens[] = ['close'];
            } elseif ($expr === 'else') {
                $tokens[] = ['else'];
            } else {
                $tokens[] = ['var', $expr, $where];
            }
        }
        if ($pos < strlen($src)) {
            $tokens[] = ['text', substr($src, $pos)];
        }
        $i = 0;
        return self::build($tokens, $i, false, $track)['children'];
    }

    /**
     * Follow where template text leaves us in HTML: 'text' (between tags), 'tag' (inside a tag: attributes), 'raw'
     * (inside <script>, <style>, <title>, <textarea>) or 'comment'. Only values in 'text' can be marked.
     */
    private static function scanHtml(string $t, array $st): array
    {
        $len = strlen($t);
        $i = 0;
        while ($i < $len) {
            if ($st['m'] === 'comment') {
                $e = strpos($t, '-->', $i);
                if ($e === false) {
                    return $st;
                }
                $i = $e + 3;
                $st['m'] = 'text';
            } elseif ($st['m'] === 'raw') {
                $e = stripos($t, '</' . $st['raw'], $i);
                if ($e === false) {
                    return $st;
                }
                $i = $e;
                $st['m'] = 'text';
            } elseif ($st['m'] === 'tag') {
                for (; $i < $len; $i++) {
                    $c = $t[$i];
                    if ($st['q'] !== '') {
                        if ($c === $st['q']) {
                            $st['q'] = '';
                        }
                    } elseif ($c === '"' || $c === "'") {
                        $st['q'] = $c;
                    } elseif ($c === '>') {
                        $st['m'] = in_array($st['raw'], ['script', 'style', 'title', 'textarea'], true) ? 'raw' : 'text';
                        $i++;
                        break;
                    }
                }
            } else {
                $lt = strpos($t, '<', $i);
                if ($lt === false) {
                    return $st;
                }
                if (substr_compare($t, '<!--', $lt, 4) === 0) {
                    $st['m'] = 'comment';
                    $i = $lt + 4;
                } elseif (preg_match('/\G<(\/?)([A-Za-z][A-Za-z0-9-]*)/', $t, $m, 0, $lt)) {
                    $st['m'] = 'tag';
                    $st['q'] = '';
                    $st['raw'] = $m[1] === '' ? strtolower($m[2]) : '';
                    $i = $lt + strlen($m[0]);
                } else {
                    $i = $lt + 1;
                }
            }
        }
        return $st;
    }

    /** @return array{children: array, else: ?array} */
    private static function build(array $tokens, int &$i, bool $inBlock, bool $bindable = false): array
    {
        $children = [];
        $else = null;
        $n = count($tokens);
        while ($i < $n) {
            $t = $tokens[$i++];
            switch ($t[0]) {
                case 'text':
                case 'var':
                case 'raw':
                    $node = $t[0] === 'text' ? ['t' => 'text', 'v' => $t[1]] : ['t' => $t[0], 'v' => $t[1]];
                    if ($bindable && $t[0] !== 'text' && ($t[2] ?? '') === 'text') {
                        $node['w'] = true;
                    }
                    if ($else !== null) {
                        $else[] = $node;
                    } else {
                        $children[] = $node;
                    }
                    break;
                case 'open':
                    $inner = self::build($tokens, $i, true, $bindable && in_array($t[1], ['if', 'unless'], true));
                    $node = ['t' => 'block', 'name' => $t[1], 'args' => $t[2], 'children' => $inner['children'], 'else' => $inner['else']];
                    if ($bindable && ($t[3] ?? '') === 'text') {
                        $node['w'] = true;
                        if (isset($t[4])) {
                            $node['bi'] = $t[4]; // index among the template's list blocks (blockTokens())
                        }
                    }
                    if ($else !== null) {
                        $else[] = $node;
                    } else {
                        $children[] = $node;
                    }
                    break;
                case 'else':
                    if ($inBlock && $else === null) {
                        $else = [];
                    }
                    break;
                case 'close':
                    if ($inBlock) {
                        return ['children' => $children, 'else' => $else];
                    }
                    break;
            }
        }
        return ['children' => $children, 'else' => $else];
    }

    private static function renderNodes(array $nodes, array $ctx): string
    {
        if (self::$binding) {
            return self::renderBound($nodes, $ctx);
        }
        $out = '';
        foreach ($nodes as $n) {
            $out .= match ($n['t']) {
                'text' => $n['v'],
                'var' => self::value($n['v'], $ctx, false),
                'raw' => self::value($n['v'], $ctx, true),
                'block' => self::block($n, $ctx),
                default => '',
            };
        }
        return $out;
    }

    /** renderNodes() while the current item is edited on the page: marks its values, lists and module output. */
    private static function renderBound(array $nodes, array $ctx): string
    {
        $parts = [];
        // Items of lists (other posts, terms) say where they come from.
        $pid = (int)($ctx['post']['id'] ?? 0);
        if ($pid && $pid !== (int)(self::$bind['post'] ?? 0)) {
            self::$items['post'][$pid] = true;
            $parts[-1] = '<!--se:item:p' . $pid . '-->';
        } elseif (is_array($ctx['item'] ?? null) && !empty($ctx['item']['taxonomy']) && !empty($ctx['item']['id'])) {
            self::$items['term'][(int)$ctx['item']['id']] = true;
            $parts[-1] = '<!--se:item:t' . (int)$ctx['item']['id'] . '-->';
        }
        $count = count($nodes);
        for ($i = 0; $i < $count; $i++) {
            $n = $nodes[$i];
            if ($n['t'] === 'text') {
                $parts[$i] = $n['v'];
                continue;
            }
            if ($n['t'] === 'block') {
                if (isset($n['bi'])) {
                    // A list of the page's template: marked for "List settings"; a preview may try other args.
                    $over = PageEditor::listOverride();
                    if ($over && $over['index'] === $n['bi'] && $over['name'] === $n['name']) {
                        $n['args'] = $over['args'];
                    }
                    self::$lists[$n['bi']] = ['name' => $n['name'], 'args' => $n['args']];
                    $parts[$i] = '<!--se:list:b' . $n['bi'] . '-->' . self::block($n, $ctx) . '<!--/se:list-->';
                    continue;
                }
                $html = self::block($n, $ctx);
                $parts[$i] = !empty($n['w']) && !in_array($n['name'], ['if', 'unless'], true) && $html !== '' ? '<!--se:list-->' . $html . '<!--/se:list-->' : $html;
                continue;
            }
            $raw = $n['t'] === 'raw';
            $html = self::value($n['v'], $ctx, $raw);
            $bind = !empty($n['w']) ? self::bindKey($n['v'], $ctx) : null;
            if (!$bind) {
                $name = strtolower((string)preg_split('/[:|.\s]/', $n['v'], 2)[0]);
                $parts[$i] = !empty($n['w']) && $html !== '' && !in_array($name, self::BUILTIN_TAGS, true) && !in_array($name, ['term', 'site', 'archive'], true)
                    ? '<!--se:mod-->' . $html . '<!--/se:mod-->' : $html;
                continue;
            }
            [$key, $kind] = $bind;
            self::$bound[$key] = $kind;
            $attr = ' data-se-bind="' . e($key) . '"';
            if ($kind === 'image') {
                $parts[$i] = str_starts_with($html, '<img') ? '<img' . $attr . substr($html, 4) : $html;
                continue;
            }
            // Alone in an element (<h1 class="x">{{title}}</h1>): mark that element, the page's markup stays as it is.
            $prev = $i > 0 && ($nodes[$i - 1]['t'] ?? '') === 'text' ? $parts[$i - 1] : null;
            $next = $i + 1 < $count && ($nodes[$i + 1]['t'] ?? '') === 'text' ? $nodes[$i + 1]['v'] : null;
            if ($prev !== null && $next !== null && preg_match('/<([A-Za-z][A-Za-z0-9-]*)\b[^<>]*>\s*$/', $prev, $pm)
                && !str_contains($pm[0], 'data-se-bind') && !preg_match('/\/>\s*$/', $pm[0])
                && !in_array(strtolower($pm[1]), ['br', 'img', 'input', 'hr', 'meta', 'link', 'source', 'wbr'], true)
                && preg_match('/^\s*<\/' . preg_quote($pm[1], '/') . '\s*>/i', $next)) {
                $gt = strrpos($prev, '>');
                $parts[$i - 1] = substr($prev, 0, $gt) . $attr . substr($prev, $gt);
                $parts[$i] = $html;
                continue;
            }
            $parts[$i] = '<span' . $attr . ($kind === 'html' ? ' style="display:contents"' : '') . '>' . $html . '</span>';
        }
        return implode('', $parts);
    }

    /** The bound value an expression prints, when it belongs to the item being edited: [key, kind] or null. */
    private static function bindKey(string $expr, array $ctx): ?array
    {
        $parts = array_map('trim', explode('|', $expr));
        $key = array_shift($parts);
        $filter = explode(':', $parts[0] ?? '', 2)[0];
        $b = self::$bind ?? [];
        $fieldKind = static function (?array $def, string $filter): ?string {
            $k = $def ? PageEditor::fieldKind($def) : null;
            if ($k === 'image') {
                return $filter === 'image' ? 'image' : null;
            }
            return $k !== null && in_array($filter, ['', 'texturize', 'nl2br', 'strip'], true) ? $k : null;
        };
        if (isset($b['post']) && (int)($ctx['post']['id'] ?? 0) === (int)$b['post'] && !isset($ctx['item'])) {
            $id = (int)$b['post'];
            [$name, $arg] = array_pad(explode(':', $key, 2), 2, null);
            if ($name === 'title' && $arg === null && in_array($filter, ['', 'texturize'], true)) {
                return ['post:' . $id . ':title', 'text'];
            }
            if ($name === 'image' && $filter === '') {
                return ['post:' . $id . ':image', 'image'];
            }
            if ($name === 'field' && $arg !== null && preg_match('/^[A-Za-z0-9_]{1,60}$/', $arg)) {
                $k = $fieldKind(ContentModel::fieldsFor('post', (string)$ctx['post']['type'])[$arg] ?? null, $filter);
                return $k ? ['post:' . $id . ':field:' . $arg, $k] : null;
            }
            return null;
        }
        if (isset($b['term']) && (int)($ctx['term']['id'] ?? 0) === (int)$b['term'] && !isset($ctx['item'])) {
            $id = (int)$b['term'];
            if ($key === 'term.name' && in_array($filter, ['', 'texturize'], true)) {
                return ['term:' . $id . ':name', 'text'];
            }
            if (preg_match('/^term\.field:([A-Za-z0-9_]{1,60})$/', $key, $m)) {
                $k = $fieldKind(ContentModel::fieldsFor('term', (string)$ctx['term']['taxonomy'])[$m[1]] ?? null, $filter);
                return $k ? ['term:' . $id . ':field:' . $m[1], $k] : null;
            }
        }
        return null;
    }

    private static function block(array $n, array $ctx): string
    {
        switch ($n['name']) {
            case 'if':
            case 'unless':
                $truthy = self::truthy(self::lookup($n['args'], $ctx));
                if ($n['name'] === 'unless') {
                    $truthy = !$truthy;
                }
                return self::renderNodes($truthy ? $n['children'] : ($n['else'] ?? []), $ctx);

            case 'each':
                $arg = $n['args'];
                $out = '';
                if (str_starts_with($arg, 'related:')) {
                    $ids = array_filter(array_map('intval', (array)(($ctx['post']['fields'] ?? [])[substr($arg, 8)] ?? [])));
                    Posts::prime($ids);
                    $posts = array_values(array_filter(array_map(static fn($id) => Posts::find($id), $ids), static fn($p) => $p && $p['status'] === 'publish'));
                    foreach ($posts as $i => $p) {
                        $out .= self::renderNodes($n['children'], ['post' => $p, 'index' => $i + 1, 'parent' => $ctx] + $ctx);
                    }
                    return $out !== '' ? $out : self::renderNodes($n['else'] ?? [], $ctx);
                }
                if (str_starts_with($arg, 'terms:')) {
                    $terms = self::postTerms($ctx['post'] ?? null, substr($arg, 6));
                    foreach ($terms as $i => $t) {
                        $out .= self::renderNodes($n['children'], ['item' => ['id' => $t['id'], 'name' => $t['name'], 'url' => Terms::link($t), 'slug' => $t['slug'],
                            'count' => $t['count'], 'description' => $t['description'], 'taxonomy' => $t['taxonomy'],
                            'fields' => is_array($t['fields'] ?? null) ? $t['fields'] : (Terms::find((int)$t['id'])['fields'] ?? [])], 'index' => $i + 1, 'count' => count($terms)] + $ctx);
                    }
                    return $out !== '' ? $out : self::renderNodes($n['else'] ?? [], $ctx);
                }
                $list = self::lookup($arg, $ctx);
                if (is_array($list) && $list && array_is_list($list)) {
                    foreach ($list as $i => $item) {
                        $out .= self::renderNodes($n['children'], ['item' => $item, 'index' => $i + 1, 'count' => count($list)] + $ctx);
                    }
                    return $out;
                }
                return self::renderNodes($n['else'] ?? [], $ctx);

            case 'posts':
                $items = $ctx['result']['items'] ?? [];
                $out = '';
                foreach ($items as $i => $p) {
                    $out .= self::renderNodes($n['children'], ['post' => $p, 'index' => $i + 1] + $ctx);
                }
                return $items ? $out : self::renderNodes($n['else'] ?? [], $ctx);

            case 'query':
                $args = self::args($n['args']);
                $q = ['type' => array_values(array_filter(explode(',', (string)($args['type'] ?? 'post')), static fn($t) => ContentModel::type($t) !== null)) ?: ['post'],
                    'limit' => self::queryLimit($args['limit'] ?? 6), 'orderby' => (string)($args['orderby'] ?? 'published_at'),
                    'order' => (string)($args['order'] ?? 'desc'), 'with_terms' => true, 'count' => false];
                if (!empty($args['term']) && str_contains((string)$args['term'], ':')) {
                    [$tax, $slug] = explode(':', (string)$args['term'], 2);
                    $q['taxonomy'] = $tax;
                    $q['term'] = [$slug];
                }
                if (!empty($args['exclude_current']) && !empty($ctx['post']['id'])) {
                    $q['exclude'] = [(int)$ctx['post']['id']];
                }
                $q = self::queryArgs($args, $ctx, $q) + ['all' => $q['limit'] > self::QUERY_MAX];
                $items = Posts::query($q)['items'];
                $out = '';
                foreach ($items as $i => $p) {
                    $out .= self::renderNodes($n['children'], ['post' => $p, 'index' => $i + 1] + $ctx);
                }
                return $items ? $out : self::renderNodes($n['else'] ?? [], $ctx);

            case 'list':
                // Searchable, filterable list with page numbers (ListBlock). Sorted by title unless orderby is given.
                $args = self::args($n['args']);
                $q = ['type' => array_values(array_filter(explode(',', (string)($args['type'] ?? 'post')), static fn($t) => ContentModel::type($t) !== null)) ?: ['post'],
                    'orderby' => (string)($args['orderby'] ?? 'title'), 'order' => (string)($args['order'] ?? (isset($args['orderby']) ? 'desc' : 'asc')), 'with_terms' => true];
                if (!empty($args['term']) && str_contains((string)$args['term'], ':')) {
                    [$tax, $slug] = explode(':', (string)$args['term'], 2);
                    $q['taxonomy'] = $tax;
                    $q['term'] = [$slug];
                }
                $q = self::queryArgs(array_diff_key($args, ['offset' => 1]), $ctx, $q);
                return ListBlock::render($args, $q,
                    fn(array $p, int $i): string => self::renderNodes($n['children'], ['post' => $p, 'index' => $i] + $ctx),
                    fn(): string => self::renderNodes($n['else'] ?? [], $ctx));

            case 'terms':
                // {{#terms taxonomy=role limit=12 orderby=name|count|id|slug order=asc hide_empty=1 parent=slug}} {{item.name}} {{/terms}}
                $args = self::args($n['args']);
                $tax = (string)($args['taxonomy'] ?? '');
                if (!ContentModel::taxonomy($tax)) {
                    return self::renderNodes($n['else'] ?? [], $ctx);
                }
                $terms = Terms::all($tax);
                if (!empty($args['hide_empty'])) {
                    $terms = array_filter($terms, static fn($t) => (int)$t['count'] > 0);
                }
                if (!empty($args['parent'])) {
                    $parent = Terms::findBySlug($tax, (string)$args['parent']);
                    $terms = array_filter($terms, static fn($t) => $parent && (int)$t['parent_id'] === (int)$parent['id']);
                }
                $by = in_array($args['orderby'] ?? '', ['name', 'count', 'id', 'slug'], true) ? $args['orderby'] : 'name';
                $desc = strtolower((string)($args['order'] ?? ($by === 'count' ? 'desc' : 'asc'))) === 'desc';
                usort($terms, static function ($a, $b) use ($by, $desc) {
                    $c = in_array($by, ['count', 'id'], true) ? (int)$a[$by] <=> (int)$b[$by] : strnatcasecmp((string)$a[$by], (string)$b[$by]);
                    return $desc ? -$c : $c;
                });
                $terms = array_slice(array_values($terms), 0, max(1, min(100, (int)($args['limit'] ?? 12))));
                $out = '';
                foreach ($terms as $i => $t) {
                    $out .= self::renderNodes($n['children'], ['item' => ['id' => $t['id'], 'name' => $t['name'], 'url' => Terms::link($t), 'slug' => $t['slug'],
                        'count' => $t['count'], 'description' => $t['description'], 'taxonomy' => $t['taxonomy'], 'fields' => $t['fields'] ?? []],
                        'index' => $i + 1, 'count' => count($terms)] + $ctx);
                }
                return $out !== '' ? $out : self::renderNodes($n['else'] ?? [], $ctx);
        }
        // Blocks provided by modules: {{#my_block a=b}} … {{else}} … {{/my_block}}
        $html = Hooks::filter('template_block', null, $n['name'], self::args($n['args']), $ctx,
            static fn(array $c) => self::renderNodes($n['children'], $c), static fn(array $c) => self::renderNodes($n['else'] ?? [], $c));
        return is_string($html) ? $html : '';
    }

    /** The extra {{#query}} args (see the header) as Posts::query() args. Values are checked; anything else is ignored. */
    /** Items a {{#query}} may list: up to 500, or limit=all for every match (at most 2000, for safety). */
    public const QUERY_MAX = 500;
    public const QUERY_ALL = 2000;

    public static function queryLimit(mixed $limit): int
    {
        return strtolower(trim((string)$limit)) === 'all' ? self::QUERY_ALL : max(1, min(self::QUERY_MAX, (int)$limit ?: 6));
    }

    private static function queryArgs(array $args, array $ctx, array $q): array
    {
        $slugs = static function (string $v): array {
            if (!preg_match('/^([a-z0-9_-]+):([a-z0-9_,-]+)$/i', $v, $m) || !ContentModel::taxonomy($m[1])) {
                return [];
            }
            return array_values(array_filter(array_map(static fn($s) => Terms::findBySlug($m[1], $s)['id'] ?? null, array_filter(explode(',', $m[2])))));
        };
        if (isset($args['offset'])) {
            $q['offset'] = max(0, min(500, (int)$args['offset']));
        }
        if (!empty($args['terms'])) {
            $ids = $slugs((string)$args['terms']);
            $q['term'] = array_values(array_unique(array_merge(is_array($q['term'] ?? null) && isset($q['taxonomy'])
                ? array_values(array_filter(array_map(static fn($s) => Terms::findBySlug($q['taxonomy'], (string)$s)['id'] ?? null, $q['term']))) : [], $ids ?: [0])));
            unset($q['taxonomy']);
        }
        if (!empty($args['not_terms']) && ($ids = $slugs((string)$args['not_terms']))) {
            $q['exclude_term'] = $ids;
        }
        if (!empty($args['same_term']) && ContentModel::taxonomy((string)$args['same_term'])) {
            $mine = array_column(self::postTerms($ctx['post'] ?? null, (string)$args['same_term']), 'id');
            $q['term'] = array_map('intval', $mine ?: [0]);
            unset($q['taxonomy']);
        }
        if (!empty($args['author'])) {
            $a = $args['author'] === 'current' ? (int)($ctx['post']['author_id'] ?? 0) : (int)$args['author'];
            $q['author'] = $a ?: -1;
        }
        $df = (string)($args['date_field'] ?? '');
        if ($df !== '' && preg_match('/^[A-Za-z0-9_]{1,60}$/', $df)) {
            $q['date_field'] = $df;
        }
        $fmt = $df !== '' ? 'Y-m-d' : 'Y-m-d H:i:s';
        foreach (['after' => 'date_from', 'before' => 'date_to'] as $a => $k) {
            if (!empty($args[$a]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$args[$a])) {
                $q[$k] = (string)$args[$a] . ($df === '' ? ($a === 'after' ? ' 00:00:00' : ' 23:59:59') : '');
            }
        }
        if (!empty($args['within']) && preg_match('/^(\d{1,4})([dwmy])$/', (string)$args['within'], $w)) {
            $unit = ['d' => 'day', 'w' => 'week', 'm' => 'month', 'y' => 'year'][$w[2]];
            $q['date_from'] = gmdate($fmt, (int)strtotime('-' . (int)$w[1] . ' ' . $unit));
            $q['date_to'] ??= gmdate($fmt);
        }
        if (!empty($args['upcoming'])) {
            $q['date_from'] = gmdate($fmt);
        }
        if (!empty($args['field']) && preg_match('/^[A-Za-z0-9_]{1,60}$/', (string)$args['field']) && isset($args['value'])) {
            $op = in_array($args['op'] ?? 'eq', ['eq', 'ne', 'contains', 'gt', 'gte', 'lt', 'lte'], true) ? (string)($args['op'] ?? 'eq') : 'eq';
            $q['field_compare'] = [[(string)$args['field'], $op, mb_substr((string)$args['value'], 0, 200)]];
        }
        if (!empty($args['has_image'])) {
            $q['has_image'] = true;
        }
        if (!empty($args['numeric'])) {
            $q['numeric'] = true;
        }
        return $q;
    }

    /**
     * The template's list blocks in source order (everything but if/unless), with the exact bytes of their opening tag:
     * [['index', 'name', 'args', 'start', 'end'], …]. The same order as the block indexes parse() gives while editing.
     */
    public static function blockTokens(string $src): array
    {
        preg_match_all('/\{\{\{\s*(.+?)\s*\}\}\}|\{\{\s*([#\/]?)([^{}]*?)\s*\}\}/s', $src, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        $out = [];
        foreach ($m as $tok) {
            if (isset($tok[1]) && $tok[1][1] !== -1 && $tok[1][0] !== '') {
                continue;
            }
            if (($tok[2][0] ?? '') !== '#') {
                continue;
            }
            [$name, $args] = array_pad(preg_split('/\s+/', trim($tok[3][0]), 2), 2, '');
            if (in_array($name, ['if', 'unless'], true)) {
                continue;
            }
            $out[] = ['index' => count($out), 'name' => $name, 'args' => trim((string)$args), 'start' => $tok[0][1], 'end' => $tok[0][1] + strlen($tok[0][0])];
        }
        return $out;
    }

    /** Parsed args of a block tag ("type=post limit=3 value=\"a b\"") in order. */
    public static function parseArgs(string $s): array
    {
        return self::args($s);
    }

    /**
     * {{#posts per_page=12 orderby=title order=asc}} on an archive template: the archive query's changes, or [] when the
     * template sets none (the archive then stays exactly as before). $override: a preview from the page editor.
     */
    public static function postsArgs(array $tpl, ?array $override = null): array
    {
        foreach (self::blockTokens((string)$tpl['html']) as $b) {
            if ($b['name'] !== 'posts') {
                continue;
            }
            $args = self::args($override && $override['index'] === $b['index'] && $override['name'] === 'posts' ? $override['args'] : $b['args']);
            $q = [];
            if (isset($args['per_page'])) {
                $q['limit'] = max(1, min(100, (int)$args['per_page']));
            }
            if (!empty($args['orderby'])) {
                $ob = (string)$args['orderby'];
                if (in_array($ob, ['published_at', 'updated_at', 'title', 'menu_order', 'created_at', 'random'], true) || preg_match('/^field:[A-Za-z0-9_]{1,60}$/', $ob)) {
                    $q['orderby'] = $ob;
                }
            }
            if (!empty($args['order'])) {
                $q['order'] = strtolower((string)$args['order']) === 'asc' ? 'ASC' : 'DESC';
            }
            if (!empty($args['numeric'])) {
                $q['numeric'] = true;
            }
            return $q;
        }
        return [];
    }

    /** Dotted path into nested arrays: "fields.color". */
    public static function path(mixed $v, string $path): mixed
    {
        foreach (explode('.', $path) as $seg) {
            if (!is_array($v) || !array_key_exists($seg, $v)) {
                return null;
            }
            $v = $v[$seg];
        }
        return $v;
    }

    /** Values of the archive term: name, slug, url, description, count, field:x */
    private static function termValue(?array $term, string $key): mixed
    {
        if (!$term) {
            return null;
        }
        if (str_starts_with($key, 'field:')) {
            return $term['fields'][substr($key, 6)] ?? null;
        }
        return match ($key) {
            'url' => Terms::link($term), 'name' => $term['name'], 'slug' => $term['slug'], 'description' => $term['description'],
            'count' => $term['count'], 'id' => $term['id'], 'taxonomy' => $term['taxonomy'], default => null,
        };
    }

    private static function args(string $s): array
    {
        preg_match_all('/([a-z_]+)=("[^"]*"|\S+)/i', $s, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) {
            $out[strtolower($x[1])] = trim($x[2], '"');
        }
        return $out;
    }

    private static function truthy(mixed $v): bool
    {
        return !($v === null || $v === false || $v === '' || $v === [] || $v === 0 || $v === '0');
    }

    private static function postTerms(?array $post, string $tax): array
    {
        if (!$post) {
            return [];
        }
        if (!isset($post['terms'])) {
            $post['terms'] = Terms::forPosts([(int)$post['id']])[(int)$post['id']] ?? [];
        }
        return $post['terms'][$tax] ?? [];
    }

    /** Raw value lookup (for #if / #each). */
    private static function lookup(string $expr, array $ctx): mixed
    {
        $expr = trim(explode('|', $expr)[0]);
        $post = $ctx['post'] ?? null;
        if (str_starts_with($expr, 'field:')) {
            return $post['fields'][substr($expr, 6)] ?? null;
        }
        if (str_starts_with($expr, 'item:')) {
            return is_array($ctx['item'] ?? null) ? ($ctx['item'][substr($expr, 5)] ?? null) : null;
        }
        if (str_starts_with($expr, 'item.')) {
            return self::path($ctx['item'] ?? null, substr($expr, 5));
        }
        if (str_starts_with($expr, 'term.')) {
            return self::termValue($ctx['term'] ?? null, substr($expr, 5));
        }
        if (str_starts_with($expr, 'terms:')) {
            return self::postTerms($post, substr($expr, 6));
        }
        if (str_starts_with($expr, 'related:')) {
            return array_filter((array)($post['fields'][substr($expr, 8)] ?? []));
        }
        if (str_starts_with($expr, 'archive.')) {
            return $ctx['archive'][substr($expr, 8)] ?? null;
        }
        if (str_starts_with($expr, 'data.')) {
            return self::path($ctx['data'] ?? null, substr($expr, 5));
        }
        if (str_starts_with($expr, 'author.')) {
            $a = Authors::forPost($post);
            $k = explode(':', substr($expr, 7))[0];
            return $a ? ($k === 'same_as' ? $a['same_as'] : ($a[$k] ?? null)) : null;
        }
        return match ($expr) {
            'author' => Authors::forPost($post)['name'] ?? null,
            'date' => $post ? ($post['published_at'] ?: $post['created_at']) : null,
            'modified' => $post['updated_at'] ?? null,
            'reviewed' => $post ? self::reviewedAt($post) : null,
            'updated' => $post && self::isUpdated($post),
            'title' => $post['title'] ?? null, 'content' => $post['content'] ?? null, 'excerpt' => $post ? Posts::excerpt($post) : null,
            'image' => $post['featured_media_id'] ?? null, 'posts' => $ctx['result']['items'] ?? [], 'item' => $ctx['item'] ?? null,
            'first' => ($ctx['index'] ?? 0) === 1, 'last' => ($ctx['index'] ?? 0) === ($ctx['count'] ?? -1),
            default => Hooks::filter('template_lookup', null, $expr, $ctx),
        };
    }

    /** Output value for {{expr}} (escaped) or {{{expr}}} (raw). */
    private static function value(string $expr, array $ctx, bool $raw): string
    {
        $parts = array_map('trim', explode('|', $expr));
        $key = array_shift($parts);
        $filter = $parts[0] ?? '';
        $post = $ctx['post'] ?? null;
        $esc = static fn($v) => $raw ? (string)$v : e($v);

        // Simple keys with optional ":arg"
        [$name, $arg] = array_pad(explode(':', $key, 2), 2, null);
        switch ($name) {
            case 'form':
                return '[form slug="' . preg_replace('/[^\w-]/', '', (string)$arg) . '"]';
            case 'title':
                return $filter === 'texturize' ? texturize(e($post['title'] ?? '')) : $esc($post['title'] ?? '');
            case 'content':
                return $post ? ($raw ? the_content($post) : e(strip_tags(the_content($post)))) : '';
            case 'excerpt':
                return $post ? $esc(Posts::excerpt($post, (int)($arg ?: 160))) : '';
            case 'url':
                return $post ? e(Posts::permalink($post)) : '';
            case 'link':
                // {{link:123}}: address of content item 123 (any type). Links by id keep working when its slug changes.
                $target = ctype_digit((string)$arg) ? Posts::find((int)$arg) : null;
                return $target && $target['status'] === 'publish' ? e(Posts::permalink($target)) : '';
            case 'id':
                return (string)(int)($post['id'] ?? 0);
            case 'slug':
                return e($post['slug'] ?? '');
            case 'type':
                return e($post['type'] ?? '');
            case 'date':
                return $post ? e(local_date($post['published_at'] ?: $post['created_at'], $arg ?: null)) : '';
            case 'modified':
                return $post ? e(local_date($post['updated_at'], $arg ?: null)) : '';
            case 'reviewed':
                // {{reviewed:F j, Y}}: the "Last reviewed" date of the item (editor, Publish box); empty when not set.
                $rv = $post ? self::reviewedAt($post) : null;
                return $rv ? e(date($arg ?: (string)Options::get('date_format', 'M j, Y'), (int)strtotime($rv))) : '';
            case 'author':
                return e(Authors::forPost($post)['name'] ?? '');
            case 'image':
                // {{image:size}}; |priority for the main image above the fold (loads first, never lazy). Alt text comes from the media library.
                return $post && $post['featured_media_id'] ? image((int)$post['featured_media_id'], ['size' => $arg ?: 'full', 'priority' => $filter === 'priority']) : '';
            case 'image_url':
                return $post && $post['featured_media_id'] ? e(media_url((int)$post['featured_media_id'], $arg ?: 'full')) : '';
            case 'index':
                return (string)(int)($ctx['index'] ?? 0);
            case 'year':
                return date('Y');
            case 'menu':
                return menu((string)$arg, 'menu');
            case 'template':
                // {{template:header}} / {{template:footer}}: the site's active header or footer template (designed pages place them where they like).
                return in_array($arg, self::PARTS, true) && !isset(self::$inPart[$arg]) ? (self::sitePart((string)$arg) ?? '') : '';
            case 'toc':
                return toc($post, ctype_digit((string)$arg) ? (int)$arg : 3);
            case 'breadcrumbs':
                return breadcrumbs();
            case 'pagination':
                return paginate($ctx['result'] ?? null);
            case 'edit':
                return $post ? editable((string)$arg, str_starts_with((string)$arg, 'field:') ? 'div' : ($arg === 'title' ? 'h1' : 'div'), $post) : '';
            case 'terms':
                $terms = self::postTerms($post, (string)$arg);
                if ($filter === 'plain') {
                    return e(implode(', ', array_column($terms, 'name')));
                }
                return implode(', ', array_map(static fn($t) => '<a href="' . e(Terms::link($t)) . '">' . e($t['name']) . '</a>', $terms));
            case 'field':
            case 'item':
                $v = $name === 'field' ? ($post['fields'][(string)$arg] ?? null) : (is_array($ctx['item'] ?? null) ? ($ctx['item'][(string)$arg] ?? null) : null);
                return self::format($v, $filter, $raw);
        }
        if (str_starts_with($key, 'item.')) {
            return self::format(self::path($ctx['item'] ?? null, substr($key, 5)), $filter, $raw);
        }
        if (str_starts_with($key, 'term.')) {
            $tk = substr($key, 5);
            $v = self::termValue($ctx['term'] ?? null, $tk);
            return $tk === 'url' ? e((string)$v) : self::format($v, $filter, $raw);
        }
        if (str_starts_with($key, 'site.')) {
            return e(match (substr($key, 5)) {
                'name' => site_name(), 'tagline' => site_tagline(), 'url' => url(), 'privacy_url' => privacy_url(), default => '',
            });
        }
        if (str_starts_with($key, 'archive.')) {
            $v = $ctx['archive'][substr($key, 8)] ?? '';
            return $raw ? (string)$v : e($v);
        }
        if (str_starts_with($key, 'data.')) {
            return self::format(self::path($ctx['data'] ?? null, substr($key, 5)), $filter, $raw);
        }
        if (str_starts_with($key, 'author.')) {
            [$ak, $aarg] = array_pad(explode(':', substr($key, 7), 2), 2, null);
            return Authors::tag($post, $ak, $aarg, $raw);
        }
        // Tags provided by modules, e.g. {{ll:flag}}; they return ready HTML.
        $v = Hooks::filter('template_tag', null, (string)$name, (string)$arg, $ctx, $raw, $filter);
        return $v === null ? '' : (string)$v;
    }

    /** "Last reviewed" date (Y-m-d) of an item, or null. */
    public static function reviewedAt(array $post): ?string
    {
        $seo = is_array($post['seo'] ?? null) ? $post['seo'] : (json_decode((string)($post['seo'] ?? ''), true) ?: []);
        $d = (string)($seo['reviewed_at'] ?? '');
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
    }

    /** True when an item was changed at least a day after it was published (for "Updated on" lines). */
    public static function isUpdated(array $post): bool
    {
        $pub = strtotime((string)($post['published_at'] ?: $post['created_at']) . ' UTC');
        $mod = strtotime((string)$post['updated_at'] . ' UTC');
        return $pub && $mod && $mod - $pub >= 86400;
    }

    private static function format(mixed $v, string $filter, bool $raw): string
    {
        [$f, $farg] = array_pad(explode(':', $filter, 2), 2, null);
        if ($f === 'image') {
            return is_numeric($v) ? image((int)$v, ['size' => $farg ?: 'full']) : '';
        }
        if ($f === 'terms' || $f === 'terms_plain') {
            $terms = array_filter(array_map(static fn($id) => Terms::find((int)$id), is_array($v) ? $v : []));
            return $f === 'terms_plain' ? e(implode(', ', array_column($terms, 'name')))
                : implode(', ', array_map(static fn($t) => '<a href="' . e(Terms::link($t)) . '">' . e($t['name']) . '</a>', $terms));
        }
        if ($f === 'image_url') {
            return is_numeric($v) ? e(media_url((int)$v, $farg ?: 'full')) : '';
        }
        if ($f === 'date') {
            $ts = is_string($v) && $v !== '' ? strtotime($v) : false;
            return $ts ? e(date($farg ?: (string)Options::get('date_format', 'M j, Y'), $ts)) : '';
        }
        if ($f === 'url') {
            return e(ContentModel::cleanUrl((string)$v));
        }
        if ($f === 'texturize') {
            return texturize($raw ? (is_scalar($v) ? (string)$v : '') : e(is_scalar($v) ? (string)$v : ''));
        }
        if ($f === 'slug') {
            return e(slugify(is_scalar($v) ? (string)$v : ''));
        }
        if ($f === 'pad2') {
            return e(sprintf('%02d', (int)$v));
        }
        if ($f === 'host') {
            return e(preg_replace('/^www\./', '', (string)parse_url(is_scalar($v) ? (string)$v : '', PHP_URL_HOST)));
        }
        if ($f === 'strip') {
            return e(trim(html_entity_decode(strip_tags(is_scalar($v) ? (string)$v : ''), ENT_QUOTES)));
        }
        if ($f === 'upper') {
            return e(mb_strtoupper(is_scalar($v) ? (string)$v : ''));
        }
        if ($f === 'number') {
            return e(number_format((float)(is_scalar($v) ? $v : 0)));
        }
        if ($f === 'nl2br') {
            return nl2br(e(is_scalar($v) ? $v : ''));
        }
        if ($f === 'embed' && is_string($v)) {
            if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/)([\w-]{11})#', $v, $m)) {
                return '<iframe class="slate-embed" src="https://www.youtube-nocookie.com/embed/' . $m[1] . '" title="Video" loading="lazy" allowfullscreen></iframe>';
            }
            return '';
        }
        if (is_bool($v)) {
            return $v ? 'Yes' : '';
        }
        if (is_array($v)) {
            $v = implode(', ', array_filter($v, 'is_scalar'));
        }
        return $raw ? (string)$v : e((string)$v);
    }

    // ------------------------------------------------------------------ starters

    /** A working starter template that shows every field of the target. */
    /** Starting CSS for a new template of this kind (header and footer come styled with the design system's colours). */
    public static function starterCss(string $kind): string
    {
        return match ($kind) {
            'header' => ".site-head{background:var(--color-background,#fff);border-bottom:1px solid var(--color-border,#e5e7eb)}\n.site-head-inner{display:flex;align-items:center;justify-content:space-between;gap:24px;min-height:72px}\n.site-head-brand{font-weight:700;font-size:1.2rem;color:var(--color-heading,inherit);text-decoration:none;white-space:nowrap}\n.site-head-nav ul{list-style:none;margin:0;padding:0}\n.site-head-nav .menu{display:flex;flex-wrap:wrap;gap:6px 24px}\n.site-head-nav li{position:relative}\n.site-head-nav a{color:var(--color-text,inherit);text-decoration:none}\n.site-head-nav a:hover,.site-head-nav .current>a,.site-head-nav .current-parent>a{color:var(--color-primary,inherit)}\n.site-head-nav .sub-menu{position:absolute;top:100%;left:-12px;z-index:50;min-width:200px;padding:8px 0;background:var(--color-background,#fff);border:1px solid var(--color-border,#e5e7eb);border-radius:8px;box-shadow:0 10px 30px rgba(0,0,0,.08);opacity:0;visibility:hidden;transition:opacity .15s}\n.site-head-nav li:hover>.sub-menu,.site-head-nav li:focus-within>.sub-menu{opacity:1;visibility:visible}\n.site-head-nav .sub-menu a{display:block;padding:6px 14px}\n@media (max-width:720px){.site-head-inner{flex-wrap:wrap;padding-block:12px}.site-head-nav .sub-menu{position:static;opacity:1;visibility:visible;box-shadow:none;border:0;padding:4px 0 0 12px;min-width:0}}\n",
            'footer' => ".site-foot{background:var(--color-surface,#f8fafc);border-top:1px solid var(--color-border,#e5e7eb);padding:32px 0;font-size:.95rem}\n.site-foot-inner{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:16px}\n.site-foot p{margin:0;color:var(--color-muted,inherit)}\n.site-foot ul{list-style:none;margin:0;padding:0}\n.site-foot .menu{display:flex;flex-wrap:wrap;gap:6px 20px}\n.site-foot .sub-menu{display:none}\n.site-foot a{color:inherit;text-decoration:none}\n",
            default => '',
        };
    }

    public static function starter(string $kind, string $target): string
    {
        if ($kind === 'header') {
            return "<header class=\"site-head\">\n  <div class=\"container site-head-inner\">\n    <a class=\"site-head-brand\" href=\"{{site.url}}\" rel=\"home\">{{site.name}}</a>\n    <nav class=\"site-head-nav\" aria-label=\"Primary\">{{menu:primary}}</nav>\n  </div>\n</header>\n";
        }
        if ($kind === 'footer') {
            return "<footer class=\"site-foot\">\n  <div class=\"container site-foot-inner\">\n    <p>© {{year}} {{site.name}}. {{site.tagline}}</p>\n    <nav aria-label=\"Footer\">{{menu:footer}}</nav>\n  </div>\n</footer>\n";
        }
        if ($kind === 'single') {
            $type = ContentModel::type($target);
            $lines = ["<article class=\"container section\">", "  {{{breadcrumbs}}}", "  <header>", "    {{edit:title}}"];
            if ($target !== 'page') {
                $lines[] = "    <p class=\"muted\">{{date}}</p>";
            }
            $lines[] = "  </header>";
            $lines[] = "  {{#if image}}<figure>{{image}}</figure>{{/if}}";
            if (in_array('editor', $type['supports'] ?? ['editor'], true)) {
                $lines[] = "  <div class=\"entry-content\">{{edit:content}}</div>";
            }
            foreach (ContentModel::fieldsFor('post', $target) as $f) {
                $lines = array_merge($lines, self::fieldSnippet($f));
            }
            foreach (ContentModel::taxonomiesFor($target) as $tx => $t) {
                $lines[] = "  {{#if terms:$tx}}<p><strong>" . e($t['plural']) . ":</strong> {{{terms:$tx}}}</p>{{/if}}";
            }
            $lines[] = "</article>";
            return implode("\n", $lines) . "\n";
        }
        if ($kind === 'special' && ($own = self::specialPages()[$target]['starter'] ?? '') !== '') {
            return $own;
        }
        if ($kind === 'archive' || $kind === 'term' || ($kind === 'special' && $target === 'search')) {
            $head = $kind === 'term' ? "  <h1>{{archive.title}}</h1>\n  {{#if archive.description}}<div class=\"lead\">{{{archive.description}}}</div>{{/if}}" : "  <h1>{{archive.title}}</h1>";
            return "<section class=\"container section\">\n  {{{breadcrumbs}}}\n$head\n  <div class=\"grid\">\n  {{#posts}}\n    <article class=\"card\">\n      <a href=\"{{url}}\">{{image:thumb}}</a>\n      <h2><a href=\"{{url}}\">{{title}}</a></h2>\n      <p>{{excerpt}}</p>\n    </article>\n  {{else}}\n    <p>Nothing found.</p>\n  {{/posts}}\n  </div>\n  {{{pagination}}}\n</section>\n";
        }
        return "<section class=\"container section\" style=\"text-align:center\">\n  <h1>Page not found</h1>\n  <p>The page you are looking for doesn’t exist.</p>\n  <p><a class=\"btn\" href=\"{{site.url}}\">Back to homepage</a></p>\n</section>\n";
    }

    private static function fieldSnippet(array $f): array
    {
        $n = $f['name'];
        $label = e($f['label']);
        return match ($f['type']) {
            'image' => ["  {{#if field:$n}}<figure class=\"field-$n\">{{field:$n|image}}</figure>{{/if}}"],
            'richtext' => ["  {{#if field:$n}}<section class=\"field-$n\"><h2>$label</h2>{{{field:$n}}}</section>{{/if}}"],
            'textarea' => ["  {{#if field:$n}}<p class=\"field-$n\">{{field:$n|nl2br}}</p>{{/if}}"],
            'date' => ["  {{#if field:$n}}<p class=\"field-$n\"><strong>$label:</strong> {{field:$n|date}}</p>{{/if}}"],
            'url' => ["  {{#if field:$n}}<p class=\"field-$n\"><a href=\"{{field:$n|url}}\" rel=\"noopener\">$label</a></p>{{/if}}"],
            'toggle' => [],
            'gallery' => ["  {{#if field:$n}}<div class=\"gallery field-$n\">{{#each field:$n}}{{item:0}}{{/each}}</div>{{/if}}"],
            'relation' => ["  {{#if field:$n}}<section class=\"field-$n\"><h2>$label</h2><ul>{{#each related:$n}}<li><a href=\"{{url}}\">{{title}}</a></li>{{/each}}</ul></section>{{/if}}"],
            'repeater' => array_merge(
                ["  {{#if field:$n}}<section class=\"field-$n\"><h2>$label</h2>", "    {{#each field:$n}}<div class=\"item\">"],
                array_map(static fn($sf) => '      ' . match ($sf['type']) {
                    'richtext' => '{{{item:' . $sf['name'] . '}}}',
                    'image' => '{{item:' . $sf['name'] . '|image}}',
                    'url' => '<a href="{{item:' . $sf['name'] . '|url}}">{{item:' . $sf['name'] . '}}</a>',
                    default => '<p>{{item:' . $sf['name'] . '}}</p>',
                }, $f['sub_fields'] ?? []),
                ["    </div>{{/each}}", "  </section>{{/if}}"]
            ),
            default => ["  {{#if field:$n}}<p class=\"field-$n\"><strong>$label:</strong> {{field:$n}}</p>{{/if}}"],
        };
    }
}
