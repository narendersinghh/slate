<?php
declare(strict_types=1);

namespace Slate;

/**
 * Reusable components (global sections) and reusable loop items: a design (HTML + optional CSS) defined once, placed on
 * many pages, each placement with its own content. Changing the component changes every placement; the content stays.
 *
 * Stored in the option "components" (name => definition), earlier versions in "component_versions_<name>" (last 20):
 *   ['name' => 'cta-band', 'label', 'kind' => 'section'|'item', 'description', 'html' (one root element), 'css',
 *    'scoped' (prefix the CSS with the component), 'css_out' (the CSS as printed), 'slots' => [name => [type, tag, default]],
 *    'created_at', 'updated_at', 'user_id']
 *
 * Slots are the parts that differ per placement, marked in the design with data-slot="name" (optional
 * data-slot-type="text|rich|image|link|list"; by default img = image, a = link, ul/ol = list, a block with blocks = rich):
 *   <section class="cta-band"><h2 data-slot="title">Ready?</h2><a class="btn" data-slot="button" href="/contact/">Talk to us</a></section>
 *
 * Placing a component:
 *   - designed pages (write_page, Goraiya, imports): an element with data-component="name"; its data-slot children are
 *     the placement's content (missing slots keep the design's default):
 *       <div data-component="cta-band"><h2 data-slot="title">Grow with us</h2><a data-slot="button" href="/start/">Start</a></div>
 *     (also <slate-component name="cta-band"> … </slate-component> and {{component:cta-band title="…"}}). When the page is
 *     saved the placement is stored as the full component markup, so the on-page editor, get_page_structure and edit_page
 *     edit its slots like any other text, link or image (data-se ids). Parts outside the slots get no id: they come from
 *     the component. Visitors always get the component's current design with the placement's slot content (expand()).
 *   - templates: {{component:cta-band}} (defaults; slot="value" args replace texts, image src or link href) or
 *     {{#component name=cta-band}}<h2 data-slot="title">{{title}}</h2>{{/component}}.
 *   - loops: every item of a repeating group is a placement of a component of kind "item" and the group carries
 *     data-component-item="name". The page editor op {op: "loop_component", id: "l1", component: "team-card"} turns the
 *     items of a group into placements (their texts, images and links move into the slots), {save_as: "team-card"} first
 *     saves the group's first item as a new item component. Dynamic groups (loop_dynamic) keep working: the bound item
 *     is a placement whose slots hold the template tags.
 */
final class Components
{
    public const KINDS = ['section' => 'Section', 'item' => 'Loop item'];
    public const SLOT_TYPES = ['text' => 'Text', 'rich' => 'Rich text', 'image' => 'Image', 'link' => 'Link', 'list' => 'List'];
    private const MAX = 300;
    public const MAX_HTML = 200_000;
    public const MAX_CSS = 200_000;
    private const MAX_SLOTS = 60;
    private const VERSIONS = 20;
    private const NAME = '/^[a-z][a-z0-9-]{1,39}$/';
    private const SLOT_NAME = '/^[a-z][a-z0-9_-]{0,39}$/';
    /** Attributes a placement keeps on its slots (per element kind of the design's slot). */
    private const KEEP_IMG = ['src', 'srcset', 'sizes', 'alt', 'width', 'height', 'title', 'data-media-id'];
    private const KEEP_LINK = ['href', 'target', 'rel', 'title', 'aria-label'];
    private const EDITOR_ATTRS = ['data-se', 'data-se-loop', 'data-se-item', 'data-se-source', 'data-se-bind'];

    /** Parsed designs of this request (name => root element, nested components expanded). */
    private static array $designs = [];
    /** Components placed on the page being rendered (their CSS is printed once). */
    private static array $used = [];
    private static array $printed = [];
    /** While a designed page renders, the CSS goes into its <head> (styles()) instead of next to each placement. */
    private static bool $deferCss = false;
    private static array $stack = [];

    // ------------------------------------------------------------------ storage

    public static function all(): array
    {
        $c = Options::get('components');
        return is_array($c) ? $c : [];
    }

    public static function find(string $name): ?array
    {
        $c = self::all()[$name] ?? null;
        return is_array($c) ? $c : null;
    }

    public static function validName(string $name): bool
    {
        return (bool)preg_match(self::NAME, $name) && !in_array($name, ['new', 'save'], true); // dashboard addresses
    }

    /**
     * Create or change a component. $in: name, label, kind, description, html, css, scoped (keys not sent keep their value).
     * A changed design is copied into the pages that use it, so new slots become editable there (one revision per page).
     * @return array{name: string, created: bool, synced: int}
     * @throws \InvalidArgumentException with a message for people
     */
    public static function save(array $in, bool $sync = true): array
    {
        $name = strtolower(trim((string)($in['name'] ?? '')));
        if (!self::validName($name)) {
            throw new \InvalidArgumentException('The name must be 2 to 40 characters: lowercase letters, numbers and dashes, starting with a letter (e.g. "cta-band").');
        }
        $all = self::all();
        $old = $all[$name] ?? null;
        if (!$old && count($all) >= self::MAX) {
            throw new \InvalidArgumentException('A site can have at most ' . self::MAX . ' components.');
        }
        $html = trim(str_replace("\r\n", "\n", (string)($in['html'] ?? ($old['html'] ?? ''))));
        $css = str_replace("\r\n", "\n", (string)($in['css'] ?? ($old['css'] ?? '')));
        if ($html === '') {
            throw new \InvalidArgumentException('The component needs HTML.');
        }
        if (strlen($html) > self::MAX_HTML || strlen($css) > self::MAX_CSS) {
            throw new \InvalidArgumentException('The component is too large (HTML and CSS up to 200 KB each).');
        }
        if (!Auth::can('unfiltered_html') && PHP_SAPI !== 'cli') {
            $html = HtmlPages::stripScripts($html);
        }
        $css = trim(str_ireplace('</style', '', $css));
        [$html, $slots, $root] = self::normalize($html, $name);
        $kind = isset(self::KINDS[$in['kind'] ?? '']) ? (string)$in['kind'] : (string)($old['kind'] ?? 'section');
        $scoped = array_key_exists('scoped', $in) ? (bool)$in['scoped'] : ($old ? !empty($old['scoped']) : true);
        $label = mb_substr(trim(strip_tags((string)($in['label'] ?? ($old['label'] ?? '')))), 0, 120) ?: ucfirst(str_replace('-', ' ', $name));
        $desc = mb_substr(trim(strip_tags((string)($in['description'] ?? ($old['description'] ?? '')))), 0, 500);
        if ($old && empty($in['_no_version']) && ($old['html'] !== $html || $old['css'] !== $css || !empty($old['scoped']) !== $scoped)) {
            self::pushVersion($name, $old);
        }
        $all[$name] = [
            'name' => $name, 'label' => $label, 'kind' => $kind, 'description' => $desc,
            'html' => $html, 'css' => $css, 'scoped' => $scoped,
            'css_out' => $css === '' ? '' : ($scoped ? self::scopeCss($css, $name, $root) : $css),
            'slots' => $slots,
            'created_at' => $old['created_at'] ?? now(), 'updated_at' => now(), 'user_id' => Auth::id() ?: null,
        ];
        Options::set('components', $all);
        self::$designs = [];
        PageCache::clear();
        $synced = $sync && (!$old || $old['html'] !== $html) ? self::syncPages($name) : 0;
        return ['name' => $name, 'created' => !$old, 'synced' => $synced];
    }

    /** Delete a component. Placements keep their last markup (without the component's CSS) and stop following it. */
    public static function delete(string $name): void
    {
        $all = self::all();
        unset($all[$name]);
        Options::set('components', $all);
        Options::delete('component_versions_' . $name);
        self::$designs = [];
        PageCache::clear();
    }

    /** Earlier versions (newest last): [['html', 'css', 'scoped', 'saved_at', 'user_id'], …]. */
    public static function versions(string $name): array
    {
        $key = 'component_versions_' . preg_replace('/[^a-z0-9-]/', '', $name);
        Options::lazy($key);
        $v = Options::get($key, []);
        return is_array($v) ? array_values($v) : [];
    }

    private static function pushVersion(string $name, array $old): void
    {
        $v = self::versions($name);
        $v[] = ['html' => (string)$old['html'], 'css' => (string)$old['css'], 'scoped' => !empty($old['scoped']),
            'saved_at' => (string)($old['updated_at'] ?? now()), 'user_id' => Auth::id() ?: null];
        Options::set('component_versions_' . $name, array_slice($v, -self::VERSIONS), false);
    }

    /** Put back the newest earlier version (and drop it from the list). False when there is none. */
    public static function undo(string $name): bool
    {
        $c = self::find($name);
        $v = self::versions($name);
        if (!$c || !$v) {
            return false;
        }
        $last = array_pop($v);
        Options::set('component_versions_' . $name, $v, false);
        self::save(['name' => $name, 'html' => $last['html'], 'css' => $last['css'], 'scoped' => $last['scoped'], '_no_version' => true]);
        return true;
    }

    /**
     * Check and tidy a design: one root element (several are wrapped in a <div>), no editor ids, unique slot names,
     * no slot inside a slot. @return array{0: string, 1: array, 2: array{tag: string, classes: string[]}}
     */
    private static function normalize(string $html, string $name): array
    {
        [$doc, $root] = HtmlPages::fragment($html);
        $kids = [];
        $text = false;
        foreach ($root->childNodes as $c) {
            if ($c instanceof \DOMElement) {
                $kids[] = $c;
            } elseif ($c instanceof \DOMText && trim($c->data) !== '') {
                $text = true;
            }
        }
        if (!$kids) {
            throw new \InvalidArgumentException('The component needs at least one HTML element.');
        }
        if (count($kids) > 1 || $text) {
            $wrap = $doc->createElement('div');
            while ($root->firstChild) {
                $wrap->appendChild($root->firstChild);
            }
            $root->appendChild($wrap);
            $el = $wrap;
        } else {
            $el = $kids[0];
            while ($root->firstChild && $root->firstChild !== $el) {
                $root->removeChild($root->firstChild);
            }
            while ($root->lastChild && $root->lastChild !== $el) {
                $root->removeChild($root->lastChild);
            }
        }
        if ($el->hasAttribute('data-slot')) {
            throw new \InvalidArgumentException('The outer element of a component cannot be a slot; put the slots inside it.');
        }
        $el->removeAttribute('data-component');
        foreach (array_merge([$el], iterator_to_array($el->getElementsByTagName('*'))) as $n) {
            foreach (self::EDITOR_ATTRS as $a) {
                $n->removeAttribute($a);
            }
            if ($n !== $el && $n->getAttribute('data-component') === $name) {
                throw new \InvalidArgumentException('A component cannot contain itself.');
            }
        }
        $slots = [];
        foreach (iterator_to_array($el->getElementsByTagName('*')) as $n) {
            if (!$n->hasAttribute('data-slot')) {
                continue;
            }
            $sn = $n->getAttribute('data-slot');
            for ($p = $n->parentNode; $p instanceof \DOMElement && $p !== $el; $p = $p->parentNode) {
                if ($p->hasAttribute('data-slot')) {
                    throw new \InvalidArgumentException('Slot "' . mb_substr($sn, 0, 40) . '" is inside slot "' . mb_substr($p->getAttribute('data-slot'), 0, 40) . '": slots cannot be nested.');
                }
                if ($p->hasAttribute('data-component')) {
                    continue 2; // a slot of a component placed inside this one
                }
            }
            if (!preg_match(self::SLOT_NAME, $sn)) {
                throw new \InvalidArgumentException('Slot name "' . mb_substr($sn, 0, 40) . '" is not valid: use lowercase letters, numbers, dashes or underscores, starting with a letter.');
            }
            if (isset($slots[$sn])) {
                throw new \InvalidArgumentException('Slot "' . $sn . '" is used twice; slot names must be unique.');
            }
            $type = $n->getAttribute('data-slot-type');
            if ($type !== '' && !isset(self::SLOT_TYPES[$type])) {
                throw new \InvalidArgumentException('Slot "' . $sn . '": data-slot-type must be one of ' . implode(', ', array_keys(self::SLOT_TYPES)) . '.');
            }
            $type = self::slotType($n);
            $tag = strtolower($n->tagName);
            if ($type === 'image' && $tag !== 'img') {
                throw new \InvalidArgumentException('Slot "' . $sn . '" is an image slot, so it must be an <img>.');
            }
            if ($type === 'link' && $tag !== 'a') {
                throw new \InvalidArgumentException('Slot "' . $sn . '" is a link slot, so it must be an <a>.');
            }
            $slots[$sn] = ['type' => $type, 'tag' => $tag, 'default' => match ($type) {
                'image' => $n->getAttribute('src'),
                'link' => trim(mb_substr((string)preg_replace('/\s+/', ' ', $n->textContent), 0, 80)) . ' → ' . $n->getAttribute('href'),
                default => mb_substr(trim((string)preg_replace('/\s+/', ' ', $n->textContent)), 0, 120),
            }];
            if (count($slots) > self::MAX_SLOTS) {
                throw new \InvalidArgumentException('A component can have at most ' . self::MAX_SLOTS . ' slots.');
            }
        }
        $classes = array_values(array_filter(preg_split('/\s+/', $el->getAttribute('class')) ?: []));
        return [HtmlPages::inner($doc, $root), $slots, ['tag' => strtolower($el->tagName), 'classes' => $classes]];
    }

    /** text | rich | image | link | list */
    public static function slotType(\DOMElement $el): string
    {
        $t = $el->getAttribute('data-slot-type');
        if (isset(self::SLOT_TYPES[$t])) {
            return $t;
        }
        $tag = strtolower($el->tagName);
        if ($tag === 'img') {
            return 'image';
        }
        if ($tag === 'a') {
            return 'link';
        }
        if ($tag === 'ul' || $tag === 'ol') {
            return 'list';
        }
        foreach ($el->childNodes as $c) {
            if ($c instanceof \DOMElement && in_array(strtolower($c->tagName), ['div', 'p', 'ul', 'ol', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'section', 'table', 'blockquote', 'figure'], true)) {
                return 'rich';
            }
        }
        return 'text';
    }

    // ------------------------------------------------------------------ where components are used

    /** Pages, templates and other components using a component: ['pages' => [...], 'templates' => [...], 'components' => [...]]. */
    public static function usage(string $name): array
    {
        $pages = [];
        if (self::validName($name)) {
            $re = '/data-component=(["\']?)' . preg_quote($name, '/') . '\1(?=[\s>\/])/';
            $rows = DB::all("SELECT id, type, title, status, fields FROM {{posts}} WHERE status <> 'trash' AND fields LIKE :a AND fields LIKE :b ORDER BY title LIMIT 1000",
                ['a' => '%data-component%', 'b' => '%' . $name . '%']);
            foreach ($rows as $r) {
                $f = json_decode((string)$r['fields'], true);
                $body = is_array($f) ? (string)($f['_html']['body'] ?? '') : '';
                if ($body !== '' && ($n = preg_match_all($re, $body))) {
                    $pages[] = ['id' => (int)$r['id'], 'type' => (string)$r['type'], 'title' => (string)$r['title'], 'status' => (string)$r['status'], 'placements' => $n];
                }
            }
        }
        $templates = [];
        $q = preg_quote($name, '/');
        foreach (Templates::all() as $t) {
            if (preg_match('/\{\{\s*component:' . $q . '(?![a-z0-9-])|\{\{\s*#component\s+name=["\']?' . $q . '(?![a-z0-9-])|data-component=["\']?' . $q . '["\'\s>]/', (string)($t['html'] ?? ''))) {
                $templates[] = ['id' => (string)$t['id'], 'name' => (string)$t['name'], 'active' => !empty($t['enabled'])];
            }
        }
        $comps = [];
        foreach (self::all() as $c) {
            if ($c['name'] !== $name && preg_match('/data-component=["\']?' . $q . '["\'\s>]/', (string)$c['html'])) {
                $comps[] = ['name' => $c['name'], 'label' => $c['label']];
            }
        }
        return ['pages' => $pages, 'templates' => $templates, 'components' => $comps];
    }

    /** Copy a changed design into every page that uses it (new slots get ids). Returns the number of pages saved. */
    private static function syncPages(string $name): int
    {
        $n = 0;
        foreach (array_slice(self::usage($name)['pages'], 0, 300) as $p) {
            $post = Posts::find($p['id']);
            $data = $post ? HtmlPages::data($post) : null;
            if (!$data) {
                continue;
            }
            $state = ['next' => max(1, (int)($data['next'] ?? 1))];
            $body = self::expand((string)$data['body'], $state);
            if ($body !== (string)$data['body']) {
                $data['body'] = $body;
                $data['next'] = $state['next'];
                HtmlPages::save((int)$post['id'], $data, [], true);
                $n++;
            }
        }
        return $n;
    }

    // ------------------------------------------------------------------ rendering

    /** Hooks: {{component:name}} and {{#component name=…}}…{{/component}} in templates and designs. */
    public static function boot(): void
    {
        Hooks::add('template_tag', static function ($v, string $name = '', string $arg = '', array $ctx = []) {
            if ($v !== null || $name !== 'component') {
                return $v;
            }
            [$cname, $rest] = array_pad(preg_split('/\s+/', trim($arg), 2) ?: [''], 2, '');
            return self::renderTag((string)$cname, self::args((string)$rest), $ctx);
        });
        Hooks::add('template_block', static function ($v, string $name = '', array $args = [], array $ctx = [], ?callable $children = null) {
            if ($v !== null || $name !== 'component' || !$children) {
                return $v;
            }
            return self::renderInstance((string)($args['name'] ?? ''), (string)$children($ctx), $ctx);
        });
    }

    /** The body of a designed page for visitors: every placement in its component's current design (CSS in the head, see styles()). */
    public static function forPage(string $body): string
    {
        self::$deferCss = true;
        return self::expand($body);
    }

    /**
     * Put every placement (data-component) of a body into its component's current design, keeping the placement's slot
     * content and ids. $state ['next' => int]: also give slots without an id a fresh one (when the body is stored).
     */
    public static function expand(string $body, ?array &$state = null): string
    {
        if (!str_contains($body, 'data-component')) {
            return $body;
        }
        [$doc, $root] = HtmlPages::fragment($body);
        if (!self::expandIn($doc, $root, $state)) {
            return $body;
        }
        return HtmlPages::inner($doc, $root);
    }

    /**
     * A body written by an agent or imported: <slate-component name="x"> and {{component:x a="b"}} become placements
     * (<div data-component="x">), then every placement gets its component's markup. Ids are added by HtmlPages::annotate().
     */
    public static function materialize(string $body): string
    {
        if (!str_contains($body, 'component')) {
            return $body;
        }
        // {{component:name slot="value"}} standing alone in a designed page: an editable placement.
        $body = (string)preg_replace_callback('/\{\{\s*component:([a-z][a-z0-9-]{1,39})((?:\s+[a-z][a-z0-9_-]*=(?:"[^"]*"|\'[^\']*\'|[^\s}]+))*)\s*\}\}/',
            static function ($m) {
                if (!self::find($m[1])) {
                    return $m[0];
                }
                $out = '<div data-component="' . e($m[1]) . '">';
                foreach (self::args($m[2]) as $k => $v) {
                    $out .= '<div data-slot="' . e($k) . '">' . e($v) . '</div>';
                }
                return $out . '</div>';
            }, $body);
        if (!str_contains($body, 'data-component') && stripos($body, '<slate-component') === false) {
            return $body;
        }
        [$doc, $root] = HtmlPages::fragment($body);
        foreach (iterator_to_array($root->getElementsByTagName('slate-component')) as $sc) {
            /** @var \DOMElement $sc */
            $div = $doc->createElement('div');
            $div->setAttribute('data-component', strtolower(trim($sc->getAttribute('name') ?: $sc->getAttribute('data-component'))));
            while ($sc->firstChild) {
                $div->appendChild($sc->firstChild);
            }
            $sc->parentNode->replaceChild($div, $sc);
        }
        // Slots given as data-slot children; values of image/link slots from an agent are checked like editor input.
        foreach ((new \DOMXPath($doc))->query('.//*[@data-component]//*[@data-slot]', $root) ?: [] as $s) {
            /** @var \DOMElement $s */
            foreach (['src', 'href'] as $a) {
                if ($s->hasAttribute($a) && !str_contains($s->getAttribute($a), '{{') && !PageEditor::safeUrl($s->getAttribute($a), $a === 'src')) {
                    $s->removeAttribute($a);
                }
            }
        }
        $null = null;
        self::expandIn($doc, $root, $null);
        return HtmlPages::inner($doc, $root);
    }

    /** @return bool whether anything changed */
    private static function expandIn(\DOMDocument $doc, \DOMElement $root, ?array &$state): bool
    {
        $q = (new \DOMXPath($doc))->query('.//*[@data-component][not(ancestor::template)]', $root);
        $list = $q ? iterator_to_array($q) : [];
        $changed = false;
        // Innermost first: a placement inside another placement's slot is done before the outer one copies it.
        foreach (array_reverse($list) as $inst) {
            /** @var \DOMElement $inst */
            $name = $inst->getAttribute('data-component');
            if (!self::find($name)) {
                continue;
            }
            $new = self::reskin($doc, $inst, $name, null, $state !== null);
            if ($new) {
                self::$used[$name] = true;
                $changed = true;
                if ($state !== null) {
                    self::assignIds($new, $state);
                }
            }
        }
        return $changed;
    }

    /**
     * Replace a placement with a copy of the design holding the placement's slot content. Returns the new element.
     * $keep (stored pages): content of slots the design no longer has is kept in a <template data-slots-kept>, so it
     * comes back if the slot does (undo); visitors and the editor never see it.
     */
    private static function reskin(\DOMDocument $doc, \DOMElement $inst, string $name, ?string $designHtml = null, bool $keep = false): ?\DOMElement
    {
        $design = self::design($name, $designHtml);
        if (!$design || !$inst->parentNode) {
            return null;
        }
        $new = $doc->importNode($design, true);
        /** @var \DOMElement $new */
        $new->setAttribute('data-component', $name);
        foreach (['data-se-item', 'id'] as $a) {
            if ($inst->hasAttribute($a)) {
                $new->setAttribute($a, $inst->getAttribute($a));
            }
        }
        // A card that is a link as a whole: each placement links somewhere else.
        if (strtolower($new->tagName) === 'a') {
            foreach (self::KEEP_LINK as $a) {
                if ($inst->hasAttribute($a)) {
                    $new->setAttribute($a, $inst->getAttribute($a));
                }
            }
        }
        $values = self::slotsOf($inst);
        foreach ($inst->childNodes as $c) {
            if ($c instanceof \DOMElement && $c->hasAttribute('data-slots-kept')) {
                foreach ($c->childNodes as $k) {
                    if ($k instanceof \DOMElement && $k->hasAttribute('data-slot')) {
                        $values[$k->getAttribute('data-slot')] ??= $k;
                    }
                }
            }
        }
        $slots = self::slotsOf($new);
        foreach ($slots as $slot => $d) {
            if (isset($values[$slot])) {
                self::fill($d, $values[$slot]);
            }
        }
        if ($keep && ($gone = array_diff_key($values, $slots))) {
            $t = $doc->createElement('template');
            $t->setAttribute('data-slots-kept', '1');
            foreach (array_slice($gone, 0, self::MAX_SLOTS) as $el) {
                $copy = $el->cloneNode(true);
                foreach (array_merge([$copy], iterator_to_array($copy->getElementsByTagName('*'))) as $n) {
                    foreach (self::EDITOR_ATTRS as $a) {
                        $n->removeAttribute($a);
                    }
                }
                $t->appendChild($copy);
            }
            $new->appendChild($t);
        }
        $inst->parentNode->replaceChild($new, $inst);
        return $new;
    }

    /** The placement's value of one slot into the design's slot element. */
    private static function fill(\DOMElement $d, \DOMElement $s): void
    {
        $type = self::slotType($d);
        $tag = strtolower($d->tagName);
        $keep = ['data-se'];
        if ($tag === 'img') {
            $keep = array_merge($keep, self::KEEP_IMG);
            if ($s->hasAttribute('src')) {
                foreach (['srcset', 'sizes'] as $a) {
                    if (!$s->hasAttribute($a)) {
                        $d->removeAttribute($a); // the design's srcset would show the default picture
                    }
                }
            }
        } elseif ($tag === 'a') {
            $keep = array_merge($keep, self::KEEP_LINK);
        }
        if ($type === 'list' || $type === 'rich') {
            $keep = array_merge($keep, ['data-se-loop', 'data-se-source']);
        }
        foreach ($keep as $a) {
            if ($s->hasAttribute($a)) {
                $d->setAttribute($a, $s->getAttribute($a));
            }
        }
        if ($tag === 'img' || $type === 'image') {
            return;
        }
        while ($d->firstChild) {
            $d->removeChild($d->firstChild);
        }
        foreach ($s->childNodes as $c) {
            $d->appendChild($c->cloneNode(true));
        }
    }

    /** Slots directly belonging to a placement or design (not those of components placed inside it, not inside other slots). */
    private static function slotsOf(\DOMElement $root): array
    {
        $out = [];
        $walk = static function (\DOMElement $el) use (&$walk, &$out): void {
            foreach ($el->childNodes as $c) {
                if (!$c instanceof \DOMElement) {
                    continue;
                }
                if ($c->hasAttribute('data-slot')) {
                    $out[$c->getAttribute('data-slot')] ??= $c;
                    continue;
                }
                if ($c->hasAttribute('data-component') || strtolower($c->tagName) === 'template') {
                    continue;
                }
                $walk($c);
            }
        };
        $walk($root);
        return $out;
    }

    /** Ids for slots that have none (new slots of a changed design), so they can be edited on the page. */
    private static function assignIds(\DOMElement $inst, array &$state): void
    {
        foreach (self::slotsOf($inst) as $s) {
            if (!$s->hasAttribute('data-se') && in_array(self::slotType($s), ['text', 'link', 'image'], true)) {
                $s->setAttribute('data-se', 'e' . $state['next']++);
            }
        }
    }

    /** The design's root element (in its own document, cached per request), nested components already expanded. */
    private static function design(string $name, ?string $html = null): ?\DOMElement
    {
        if ($html === null && array_key_exists($name, self::$designs)) {
            return self::$designs[$name];
        }
        $c = self::find($name);
        if (!$c || in_array($name, self::$stack, true) || count(self::$stack) > 5) {
            return null; // unknown, or a loop of components placing each other
        }
        self::$stack[] = $name;
        try {
            [$doc, $root] = HtmlPages::fragment($html ?? (string)$c['html']);
            $null = null;
            self::expandIn($doc, $root, $null);
            $el = null;
            foreach ($root->childNodes as $n) {
                if ($n instanceof \DOMElement) {
                    $el = $n;
                    break;
                }
            }
        } finally {
            array_pop(self::$stack);
        }
        if ($html === null) {
            self::$designs[$name] = $el;
        }
        self::$used[$name] = true;
        return $el;
    }

    /** {{component:name slot="value"}}: texts are escaped, image/link values set src/href when they are safe addresses. */
    public static function renderTag(string $name, array $args, array $ctx = []): string
    {
        $c = self::find($name);
        if (!$c) {
            return '';
        }
        $inner = '';
        foreach ($c['slots'] as $sn => $s) {
            if (!isset($args[$sn])) {
                continue;
            }
            $v = (string)$args[$sn];
            if ($s['type'] === 'image') {
                $inner .= PageEditor::safeUrl($v, true) ? '<img data-slot="' . e($sn) . '" src="' . e($v) . '" alt="' . e((string)($args[$sn . '_alt'] ?? '')) . '">' : '';
            } elseif ($s['type'] === 'link') {
                $inner .= PageEditor::safeUrl($v, false) ? '<a data-slot="' . e($sn) . '" href="' . e($v) . '">' . e((string)($args[$sn . '_text'] ?? explode(' → ', (string)$s['default'])[0])) . '</a>' : '';
            } else {
                $inner .= '<div data-slot="' . e($sn) . '">' . e($v) . '</div>';
            }
        }
        return self::renderInstance($name, $inner, $ctx);
    }

    /** A placement rendered by a template: $inner holds its data-slot elements (already rendered). */
    public static function renderInstance(string $name, string $inner, array $ctx = []): string
    {
        $c = self::find($name);
        if (!$c) {
            return '';
        }
        // Template tags of the design itself ({{site.name}}) are filled in before the content goes in.
        $designHtml = str_contains((string)$c['html'], '{{') ? Templates::render((string)$c['html'], $ctx) : null;
        [$doc, $root] = HtmlPages::fragment('<div data-component="' . e($name) . '">' . $inner . '</div>');
        $inst = null;
        foreach ($root->childNodes as $n) {
            if ($n instanceof \DOMElement) {
                $inst = $n;
                break;
            }
        }
        if (!$inst) {
            return '';
        }
        // Placements inside the slot content first.
        $null = null;
        $q = (new \DOMXPath($doc))->query('.//*[@data-component]', $inst);
        foreach (array_reverse($q ? iterator_to_array($q) : []) as $nested) {
            if (self::find($nested->getAttribute('data-component'))) {
                self::reskin($doc, $nested, $nested->getAttribute('data-component'));
            }
        }
        if (!self::reskin($doc, $inst, $name, $designHtml)) {
            return '';
        }
        self::$used[$name] = true;
        return (self::$deferCss ? '' : self::styles()) . HtmlPages::inner($doc, $root);
    }

    /** <style> for the components used since the last call (each printed once per page). */
    public static function styles(): string
    {
        $out = '';
        foreach (array_keys(self::$used) as $n) {
            if (isset(self::$printed[$n])) {
                continue;
            }
            self::$printed[$n] = true;
            $css = (string)(self::find((string)$n)['css_out'] ?? '');
            if ($css !== '') {
                $out .= '<style data-component-css="' . e((string)$n) . '">' . $css . '</style>';
            }
        }
        self::$deferCss = false;
        return $out;
    }

    /** slot="value" pairs of a tag. */
    private static function args(string $s): array
    {
        preg_match_all('/([a-z][a-z0-9_-]*)=("[^"]*"|\'[^\']*\'|[^\s}]+)/i', $s, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) {
            $v = $x[2];
            if ($v !== '' && ($v[0] === '"' || $v[0] === "'")) {
                $v = substr($v, 1, -1);
            }
            $out[strtolower($x[1])] = $v;
        }
        return $out;
    }

    // ------------------------------------------------------------------ on-page editing

    /**
     * Where an element of a designed page stands: 'free' (not in a placement), 'design' (part of a component's design:
     * not editable, no loops), 'slot:<type>' (a slot of a placement) or 'inside-slot' (content of a slot).
     * Used by HtmlPages::annotate() so ids go to slots only.
     */
    public static function zone(\DOMElement $el): string
    {
        if ($el->hasAttribute('data-component')) {
            return 'design';
        }
        $outer = $el->hasAttribute('data-slot') ? $el : null;
        for ($p = $el->parentNode; $p instanceof \DOMElement; $p = $p->parentNode) {
            if ($p->hasAttribute('data-component')) {
                if ($outer === null) {
                    return 'design';
                }
                return $outer === $el ? 'slot:' . self::slotType($el) : 'inside-slot';
            }
            if ($p->hasAttribute('data-slot')) {
                $outer = $p;
            }
        }
        return 'free';
    }

    /**
     * Can a page editor operation change this element? Parts of a placement outside its slots come from the component,
     * and the design of a slot (tag, style) too: those changes would not show, so they are refused with a clear message.
     */
    public static function editBlock(\DOMElement $el, string $op): ?string
    {
        $z = self::zone($el);
        if ($z === 'free' || $z === 'inside-slot') {
            return null;
        }
        if ($op === 'remove' && $el->hasAttribute('data-component')) {
            return null; // the whole placement
        }
        if (str_starts_with($z, 'slot:') && in_array($op, ['text', 'image', 'attr', 'icon', 'loop'], true)) {
            return null;
        }
        $name = '';
        for ($p = $el; $p instanceof \DOMElement; $p = $p->parentNode) {
            if ($p->hasAttribute('data-component')) {
                $name = $p->getAttribute('data-component');
                break;
            }
        }
        return 'this part comes from the component "' . $name . '": change its design under Design › Components (a placement only has its own texts, links and images)';
    }

    /** Placements on a stored page body: [{component, label, kind, slots: {name: {id, type, text|src|href}}}] (get_page_structure). */
    public static function placements(string $body): array
    {
        if (!str_contains($body, 'data-component')) {
            return [];
        }
        [$doc, $root] = HtmlPages::fragment($body);
        $out = [];
        foreach ((new \DOMXPath($doc))->query('.//*[@data-component][not(ancestor::template)]', $root) ?: [] as $inst) {
            /** @var \DOMElement $inst */
            $name = $inst->getAttribute('data-component');
            $c = self::find($name);
            $slots = [];
            foreach (self::slotsOf($inst) as $sn => $s) {
                $type = self::slotType($s);
                $row = ['id' => $s->getAttribute('data-se') ?: ($s->getAttribute('data-se-loop') ?: null), 'type' => $type];
                if ($type === 'image') {
                    $row['src'] = $s->getAttribute('src');
                    $row['alt'] = $s->getAttribute('alt');
                } else {
                    $row['text'] = mb_substr(trim((string)preg_replace('/\s+/', ' ', $s->textContent)), 0, 160);
                    if ($type === 'link') {
                        $row['href'] = $s->getAttribute('href');
                    }
                }
                $slots[$sn] = $row;
            }
            $loop = null;
            for ($p = $inst->parentNode; $p instanceof \DOMElement; $p = $p->parentNode) {
                if ($p->hasAttribute('data-se-loop')) {
                    $loop = $p->getAttribute('data-se-loop');
                    break;
                }
            }
            $out[] = ['component' => $name, 'label' => $c['label'] ?? null, 'kind' => $c['kind'] ?? null, 'missing' => $c ? null : true,
                'loop' => $loop, 'slots' => (object)$slots];
            if (count($out) >= 300) {
                break;
            }
        }
        return array_map(static fn($r) => array_filter($r, static fn($v) => $v !== null), $out);
    }

    /** Item components for the page editor's repeating-group panel: [{name, label}]. */
    public static function itemChoices(): array
    {
        $out = [];
        foreach (self::all() as $c) {
            if (($c['kind'] ?? '') === 'item') {
                $out[] = ['name' => $c['name'], 'label' => $c['label']];
            }
        }
        return $out;
    }

    /**
     * Page editor op on a repeating group: {op: "loop_component", id, component: "<name>"} makes every item a placement
     * of that item component; {save_as: "<name>", label?} first saves the first item (and the page CSS it uses) as a new
     * item component; {component: ""} unlinks the items (they keep their current markup). $state['head']: the page's head.
     */
    public static function opLoopComponent(\DOMDocument $doc, \DOMElement $loop, array $op, array &$state): ?string
    {
        if ($loop->hasAttribute('data-se-source')) {
            return 'this list shows live content; make it static first';
        }
        $items = [];
        foreach ($loop->childNodes as $c) {
            if ($c instanceof \DOMElement && !in_array(strtolower($c->tagName), ['script', 'style', 'template'], true)) {
                $items[] = $c;
            }
        }
        if (!$items) {
            return 'the list is empty';
        }
        if (array_key_exists('component', $op) && ($op['component'] === '' || $op['component'] === null)) {
            foreach ($items as $it) {
                $it->removeAttribute('data-component');
            }
            $loop->removeAttribute('data-component-item');
            return null;
        }
        if (isset($op['save_as'])) {
            if (!Auth::can('manage_content_model')) {
                return 'saving a component needs the capability manage_content_model';
            }
            $name = strtolower(trim((string)$op['save_as']));
            if (!self::validName($name)) {
                return 'the component name must be 2 to 40 lowercase letters, numbers or dashes, starting with a letter';
            }
            if (self::find($name)) {
                return 'a component named "' . $name . '" exists already; use {"component": "' . $name . '"} to use it';
            }
            [$html, $css] = self::designFromItem($items[0], (string)($state['head'] ?? ''));
            try {
                self::save(['name' => $name, 'label' => (string)($op['label'] ?? ''), 'kind' => 'item', 'html' => $html, 'css' => $css, 'scoped' => false], false);
            } catch (\InvalidArgumentException $e) {
                return $e->getMessage();
            }
        } else {
            $name = (string)($op['component'] ?? '');
        }
        if (!self::find($name)) {
            return 'component "' . mb_substr($name, 0, 40) . '" not found';
        }
        foreach ($items as $it) {
            $new = self::convertItem($doc, $it, $name);
            if (!$new) {
                return 'the component could not be applied';
            }
            self::assignIds($new, $state);
        }
        $loop->setAttribute('data-component-item', $name);
        return null;
    }

    /** Make an item of a repeating group a placement: its texts, images and links go into the component's slots in order. */
    private static function convertItem(\DOMDocument $doc, \DOMElement $item, string $name): ?\DOMElement
    {
        if ($item->getAttribute('data-component') === $name) {
            return self::reskin($doc, $item, $name);
        }
        $design = self::design($name);
        if (!$design) {
            return null;
        }
        $cands = iterator_to_array($item->getElementsByTagName('*'));
        $taken = [];
        $isTaken = static function (\DOMElement $el) use (&$taken, $item): bool {
            for ($p = $el; $p instanceof \DOMElement && $p !== $item; $p = $p->parentNode) {
                if (in_array($p, $taken, true)) {
                    return true;
                }
            }
            return false;
        };
        $inst = $doc->createElement('div');
        $inst->setAttribute('data-component', $name);
        foreach (['data-se-item', 'id'] as $a) {
            if ($item->hasAttribute($a)) {
                $inst->setAttribute($a, $item->getAttribute($a));
            }
        }
        if (strtolower($item->tagName) === 'a') {
            foreach (self::KEEP_LINK as $a) {
                if ($item->hasAttribute($a)) {
                    $inst->setAttribute($a, $item->getAttribute($a));
                }
            }
        }
        foreach (self::slotsOf($design) as $sn => $d) {
            $type = self::slotType($d);
            $tag = strtolower($d->tagName);
            $pick = null;
            // Same slot name first (an item that was a placement of another component), then by kind and tag, in order.
            foreach (['slot', 'strict', 'loose'] as $pass) {
                if ($pass === 'loose' && $type !== 'text') {
                    break;
                }
                foreach ($cands as $c) {
                    /** @var \DOMElement $c */
                    if ($isTaken($c)) {
                        continue;
                    }
                    $ct = strtolower($c->tagName);
                    $ok = $pass === 'slot' ? $c->getAttribute('data-slot') === $sn : match ($type) {
                        'image' => $ct === 'img',
                        'link' => $ct === 'a',
                        'list' => in_array($ct, ['ul', 'ol'], true) || $c->hasAttribute('data-se-loop'),
                        'rich' => $ct === $tag && $c->getAttribute('class') === $d->getAttribute('class'),
                        default => $c->hasAttribute('data-se') && !in_array($ct, ['img', 'svg', 'video', 'iframe', 'picture'], true) && !PageEditor::isIcon($c)
                            && ($pass === 'loose' || $ct === $tag),
                    };
                    if ($ok) {
                        $pick = $c;
                        break 2;
                    }
                }
            }
            if ($pick) {
                $taken[] = $pick;
                $v = $pick->cloneNode(true);
                $v->setAttribute('data-slot', $sn);
                $inst->appendChild($v);
            }
        }
        $item->parentNode->replaceChild($inst, $item);
        return self::reskin($doc, $inst, $name);
    }

    /** A loop item as a component design: its editable parts become slots; the page CSS it uses comes along. @return array{0: string, 1: string} */
    private static function designFromItem(\DOMElement $item, string $head): array
    {
        [$doc, $root] = HtmlPages::fragment('');
        $clone = $doc->importNode($item, true);
        $root->appendChild($clone);
        $names = [];
        $base = static function (\DOMElement $el): string {
            $tag = strtolower($el->tagName);
            foreach (preg_split('/\s+/', $el->getAttribute('class')) ?: [] as $cl) {
                $cl = strtolower((string)preg_replace('/[^a-z0-9_-]/i', '', $cl));
                $cl = (string)preg_replace('/^[^a-z]+/', '', $cl);
                if ($cl !== '' && !in_array($cl, ['active', 'is-active', 'show'], true)) {
                    return substr($cl, 0, 30);
                }
            }
            return match ($tag) {
                'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => 'title', 'p' => 'text', 'img' => 'image', 'a' => 'link', 'li' => 'item', 'blockquote' => 'quote', default => $tag,
            };
        };
        $walk = static function (\DOMElement $el) use (&$walk, &$names, $base): void {
            foreach (iterator_to_array($el->childNodes) as $c) {
                if (!$c instanceof \DOMElement) {
                    continue;
                }
                $tag = strtolower($c->tagName);
                $slot = $tag === 'img' || ($tag === 'a' && $c->getAttribute('href') !== '')
                    || ($c->hasAttribute('data-se') && !in_array($tag, ['svg', 'video', 'iframe', 'picture'], true) && !PageEditor::isIcon($c));
                if ($slot) {
                    $n = $base($c);
                    $u = $n;
                    for ($i = 2; isset($names[$u]); $i++) {
                        $u = $n . '-' . $i;
                    }
                    $names[$u] = true;
                    $c->setAttribute('data-slot', $u);
                    continue;
                }
                $walk($c);
            }
        };
        $walk($clone);
        foreach (array_merge([$clone], iterator_to_array($clone->getElementsByTagName('*'))) as $n) {
            foreach (self::EDITOR_ATTRS as $a) {
                $n->removeAttribute($a);
            }
            $n->removeAttribute('data-component');
        }
        $classes = [];
        foreach (array_merge([$clone], iterator_to_array($clone->getElementsByTagName('*'))) as $n) {
            foreach (preg_split('/\s+/', $n->getAttribute('class')) ?: [] as $cl) {
                if ($cl !== '') {
                    $classes[$cl] = true;
                }
            }
        }
        $css = '';
        if (preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $head, $m)) {
            $css = self::cssFor(implode("\n", $m[1]), array_keys($classes));
        }
        return [HtmlPages::inner($doc, $root), $css];
    }

    // ------------------------------------------------------------------ CSS

    /** Top-level blocks of a stylesheet: [[prelude, body|null], …] (null body: a statement such as @import or a bare declaration). */
    private static function cssBlocks(string $css): array
    {
        $css = (string)preg_replace('#/\*.*?\*/#s', '', $css);
        $out = [];
        $n = strlen($css);
        $start = 0;
        for ($i = 0; $i < $n; $i++) {
            $ch = $css[$i];
            if ($ch === '"' || $ch === "'") {
                $e = $i + 1;
                while ($e < $n && $css[$e] !== $ch) {
                    $e += $css[$e] === '\\' ? 2 : 1;
                }
                $i = $e;
                continue;
            }
            if ($ch === ';') {
                $st = trim(substr($css, $start, $i - $start));
                if ($st !== '') {
                    $out[] = [$st, null];
                }
                $start = $i + 1;
            } elseif ($ch === '{') {
                $depth = 1;
                $j = $i + 1;
                for (; $j < $n && $depth > 0; $j++) {
                    $c = $css[$j];
                    if ($c === '"' || $c === "'") {
                        $e = $j + 1;
                        while ($e < $n && $css[$e] !== $c) {
                            $e += $css[$e] === '\\' ? 2 : 1;
                        }
                        $j = $e;
                    } elseif ($c === '{') {
                        $depth++;
                    } elseif ($c === '}') {
                        $depth--;
                    }
                }
                $out[] = [trim(substr($css, $start, $i - $start)), substr($css, $i + 1, max(0, $j - $i - 2))];
                $i = $j - 1;
                $start = $j;
            }
        }
        $rest = trim(substr($css, $start));
        if ($rest !== '' && $rest !== '}') {
            $out[] = [$rest, null];
        }
        return $out;
    }

    /** Selectors of a prelude, split at top-level commas. */
    private static function selectors(string $prelude): array
    {
        $out = [];
        $depth = 0;
        $cur = '';
        foreach (str_split($prelude) as $ch) {
            if ($ch === '(' || $ch === '[') {
                $depth++;
            } elseif ($ch === ')' || $ch === ']') {
                $depth--;
            } elseif ($ch === ',' && $depth === 0) {
                $out[] = trim($cur);
                $cur = '';
                continue;
            }
            $cur .= $ch;
        }
        $out[] = trim($cur);
        return array_values(array_filter($out, static fn($s) => $s !== ''));
    }

    /**
     * Scoped CSS: every selector only matches inside the component. "&" (or :host / :scope) is the component's outer
     * element, and so is a selector starting with the outer element's classes (".cta-band h2"); bare declarations
     * ("padding: 2rem;") style the outer element. @media/@supports/@container/@layer are scoped inside; @keyframes and
     * @font-face stay as they are.
     */
    public static function scopeCss(string $css, string $name, array $root): string
    {
        $scope = '[data-component="' . $name . '"]';
        $rootTag = (string)($root['tag'] ?? '');
        $rootClasses = (array)($root['classes'] ?? []);
        $sel = static function (string $s) use ($scope, $rootTag, $rootClasses): string {
            if (preg_match('/^(:host|:scope)(?![\w-])/', $s, $m)) {
                $s = '&' . substr($s, strlen($m[1]));
            }
            if (str_contains($s, '&')) {
                return str_replace('&', $scope, $s);
            }
            if (preg_match('/^([a-z][a-z0-9-]*)?((?:\.[a-zA-Z0-9_-]+)+)/', $s, $m)) {
                $classes = array_values(array_filter(explode('.', $m[2])));
                if (($m[1] === '' || $m[1] === $rootTag) && !array_diff($classes, $rootClasses)) {
                    return $m[1] . $scope . substr($s, strlen($m[1]));
                }
            }
            return $scope . ' ' . $s;
        };
        $walk = static function (string $css) use (&$walk, $sel, $scope): string {
            $out = '';
            $decl = '';
            foreach (self::cssBlocks($css) as [$pre, $body]) {
                if ($body === null) {
                    if (preg_match('/^-{0,2}[a-z][a-z0-9-]*\s*:/i', $pre)) {
                        $decl .= $pre . ';';
                    } elseif (str_starts_with($pre, '@')) {
                        $out .= $pre . ';';
                    }
                    continue;
                }
                if (preg_match('/^@(media|supports|container|layer|document)\b/i', $pre)) {
                    $out .= $pre . '{' . $walk($body) . '}';
                } elseif (str_starts_with($pre, '@')) {
                    $out .= $pre . '{' . $body . '}';
                } elseif (preg_match('/^(from|to|\d+(\.\d+)?%)/', $pre)) {
                    $out .= $pre . '{' . $body . '}';
                } else {
                    $out .= implode(',', array_map($sel, self::selectors($pre))) . '{' . $body . '}';
                }
            }
            return ($decl !== '' ? $scope . '{' . $decl . '}' : '') . $out;
        };
        return $walk($css);
    }

    /** The rules of a stylesheet that mention one of these classes (with their @media blocks). */
    private static function cssFor(string $css, array $classes): string
    {
        if (!$classes) {
            return '';
        }
        $re = '/\.(' . implode('|', array_map(static fn($c) => preg_quote($c, '/'), array_slice($classes, 0, 200))) . ')(?![\w-])/';
        $walk = static function (string $css) use (&$walk, $re): string {
            $out = '';
            foreach (self::cssBlocks($css) as [$pre, $body]) {
                if ($body === null) {
                    continue;
                }
                if (preg_match('/^@(media|supports|container|layer)\b/i', $pre)) {
                    $inner = $walk($body);
                    if ($inner !== '') {
                        $out .= $pre . "{\n" . $inner . "}\n";
                    }
                } elseif (!str_starts_with($pre, '@') && preg_match($re, $pre)) {
                    $out .= $pre . ' {' . rtrim($body) . "}\n";
                }
            }
            return $out;
        };
        return mb_substr($walk($css), 0, self::MAX_CSS);
    }

    // ------------------------------------------------------------------ helpers for screens and tools

    /** A placement to copy into a designed page: the slots with their default content. */
    public static function example(array $c): string
    {
        $out = '<div data-component="' . e($c['name']) . '">';
        foreach ((array)$c['slots'] as $sn => $s) {
            $out .= "\n  " . match ($s['type']) {
                'image' => '<img data-slot="' . e($sn) . '" src="' . e((string)$s['default']) . '" alt="…">',
                'link' => '<a data-slot="' . e($sn) . '" href="' . e(explode(' → ', (string)$s['default'], 2)[1] ?? '#') . '">' . e(explode(' → ', (string)$s['default'], 2)[0]) . '</a>',
                'list' => '<' . e($s['tag']) . ' data-slot="' . e($sn) . '"><li>…</li></' . e($s['tag']) . '>',
                default => '<' . e($s['tag']) . ' data-slot="' . e($sn) . '">' . e((string)$s['default']) . '</' . e($s['tag']) . '>',
            };
        }
        return $out . "\n</div>";
    }

    /** Short list for get_site and pickers. */
    public static function summaries(): array
    {
        return array_values(array_map(static fn($c) => ['name' => $c['name'], 'label' => $c['label'], 'kind' => $c['kind'],
            'slots' => array_keys((array)$c['slots'])], self::all()));
    }
}
