<?php
declare(strict_types=1);

namespace Slate;

/**
 * MCP tools for popups (core/Slate/Popups.php): list_popups, get_popup, save_popup, delete_popup.
 * Registered through McpSite::tools(); the same capability as the dashboard (Popups::CAPS), a read & write key for
 * changes and confirm:true for deleting. Content saved through MCP never keeps scripts or event handlers.
 */
final class McpPopups
{
    public static function tools(): array
    {
        $str = static fn(int $max, string $desc = ''): array => array_filter(['type' => 'string', 'maxLength' => $max, 'description' => $desc ?: null]);
        $paths = static fn(string $desc): array => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'string', 'maxLength' => 300], 'description' => $desc];
        $ref = ['id' => $str(40, 'Popup id (from list_popups).'), 'slug' => $str(60, 'Or the popup slug.')];
        $cap = Popups::CAPS;
        $t = [];
        $t['list_popups'] = ['group' => 'Popups', 'title' => 'List popups', 'cap' => $cap,
            'description' => 'All popups (modals, slide-ins, bars, full-screen overlays) with status (active, off, scheduled, ended), layout, where they show and what opens them.',
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => new \stdClass()]];
        $t['get_popup'] = ['group' => 'Popups', 'title' => 'Get a popup', 'cap' => $cap,
            'description' => 'One popup with its content (HTML or rich text), CSS, look, triggers, frequency, display rules and schedule. Send id or slug.',
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => $ref]];
        $t['save_popup'] = ['group' => 'Popups', 'title' => 'Create or change a popup', 'write' => true, 'cap' => $cap,
            'description' => 'Create a popup, or change one by id (only the fields you send change). content is HTML designed like a designed page: design-system classes (btn, btn-outline) and '
                . 'variables (var(--color-primary)) work, template tags too ({{form:contact}} puts a form inside, {{site.name}}, {{#query}}). <style> blocks go to css; scripts are removed. '
                . 'An element with data-popup-close closes it. Open it from any page with <button data-popup="SLUG"> or <a href="#popup-SLUG">, place it with {{popup:SLUG}} in a template or designed page. '
                . 'Automatic triggers (on_load + delay, on_scroll + scroll_percent, on_exit) run on the pages its conditions choose (show_on "conditions") or where it is placed; frequency limits them. '
                . 'New popups are off (active:false) unless you send active:true; ask the user before switching one on.',
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                'id' => $str(40, 'Existing popup id to change it. Leave out to create one.'),
                'name' => $str(120, 'Name (for the team; the accessible label when the content has no heading).'),
                'slug' => $str(60, 'Lowercase letters, numbers and dashes. Made from the name when empty.'),
                'active' => ['type' => 'boolean', 'description' => 'On or off.'],
                'format' => ['type' => 'string', 'enum' => array_keys(Popups::FORMATS), 'description' => 'html = designed HTML (default); text = rich text (paragraphs, headings, links, images).'],
                'content' => ['type' => 'string', 'maxLength' => 512 * 1024, 'description' => 'The popup content (HTML fragment, no <html>/<head>).'],
                'css' => ['type' => 'string', 'maxLength' => 256 * 1024, 'description' => 'CSS for this popup only; start selectors with .slate-popup-SLUG.'],
                'layout' => ['type' => 'string', 'enum' => array_keys(Popups::LAYOUTS), 'description' => 'modal (centre), slide-in (corner), bar-top, bar-bottom, fullscreen.'],
                'position' => ['type' => 'string', 'enum' => array_keys(Popups::POSITIONS), 'description' => 'Corner of a slide-in.'],
                'size' => ['type' => 'string', 'enum' => array_keys(Popups::SIZES), 'description' => 'sm 400px, md 560px, lg 760px, xl 960px (slide-ins are narrower).'],
                'width' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1600, 'description' => 'Exact max width in px (0 = use size).'],
                'overlay' => ['type' => 'boolean', 'description' => 'Dim the page behind it; makes it modal (focus stays inside until closed). Not for bars.'],
                'close_button' => ['type' => 'boolean', 'description' => 'Show the × button (default true). Esc always closes.'],
                'close_overlay' => ['type' => 'boolean', 'description' => 'Clicking the dimmed page closes it (default true).'],
                'on_load' => ['type' => 'boolean', 'description' => 'Open automatically after the page loads, after delay seconds.'],
                'delay' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3600],
                'on_scroll' => ['type' => 'boolean', 'description' => 'Open automatically when the visitor has scrolled scroll_percent of the page.'],
                'scroll_percent' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'on_exit' => ['type' => 'boolean', 'description' => 'Open automatically on exit intent (mouse leaves the window; desktop).'],
                'frequency' => ['type' => 'string', 'enum' => array_keys(Popups::FREQUENCY), 'description' => 'Automatic opening: always (every page view), session (once per visit), days (once every frequency_days). Clicks always open it.'],
                'frequency_days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365],
                'show_on' => ['type' => 'string', 'enum' => array_merge(array_keys(Popups::SHOW_ON), Popups::SHOW_ON_OLD), 'description' => 'placed (only where {{popup:slug}} is, default) or conditions (the pages in conditions). '
                    . 'Older values still work and are stored as conditions: all (every page), types (single items of types), paths (addresses).'],
                'conditions' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                    'show' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'maxLength' => 300]],
                    'hide' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'maxLength' => 300]]],
                    'description' => 'With show_on "conditions": where it shows, the same rules as save_template. No show rule = every page. Rules: all, front, search, 404, type:<post type>, item:<id>, '
                    . 'children:<id> (pages under it), in_term:<term id>, archive:<post type>, tax:<taxonomy>, term:<term id>, url:</path/> (* = everything below). '
                    . 'Example: {"show": ["front", "children:12"], "hide": ["url:/checkout/*"]}.'],
                'types' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'maxLength' => 39], 'description' => 'Content type slugs for show_on "types".'],
                'paths' => $paths('Addresses for show_on "paths": "/pricing/", "/blog/*" (everything below), "/" (home page).'),
                'exclude_paths' => $paths('Addresses where it never shows automatically, e.g. "/checkout/*".'),
                'starts_at' => $str(10, 'Optional first day, YYYY-MM-DD (site time zone); "" clears.'),
                'ends_at' => $str(10, 'Optional last day, YYYY-MM-DD; "" clears.'),
            ]]];
        $t['delete_popup'] = ['group' => 'Popups', 'title' => 'Delete a popup', 'write' => true, 'destructive' => true, 'cap' => $cap,
            'description' => 'Delete a popup (buttons that open it then do nothing). Send id or slug.',
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => $ref + [
                'confirm' => ['type' => 'boolean', 'description' => 'Must be true. Deleting cannot be undone here: ask the user first.']]]];
        foreach ($t as $name => &$tool) {
            $tool['handler'] = [self::class, 'tool' . str_replace('_', '', ucwords($name, '_'))];
        }
        unset($tool);
        return $t;
    }

    private static function findOrFail(array $a): array
    {
        $key = (string)($a['id'] ?? '') ?: (string)($a['slug'] ?? '');
        if ($key === '') {
            throw new ToolError('Send the popup id or slug (list_popups).');
        }
        $p = Popups::find($key);
        if (!$p) {
            throw new ToolError("No popup with id or slug “{$key}” (list_popups).");
        }
        return Popups::clean([], $p, true);
    }

    private static function summary(array $p): array
    {
        return ['id' => $p['id'], 'slug' => $p['slug'], 'name' => $p['name'], 'status' => Popups::status($p), 'active' => $p['active'],
            'layout' => $p['layout'], 'shows_on' => Popups::describeRules($p), 'opens' => Popups::describeTriggers($p),
            'starts_at' => $p['starts_at'] ?: null, 'ends_at' => $p['ends_at'] ?: null, 'updated_at' => Mcp::iso($p['updated_at'])];
    }

    private static function full(array $p): array
    {
        $out = $p;
        $out['status'] = Popups::status($p);
        $out['shows_on'] = Popups::describeRules($p);
        unset($out['types'], $out['paths'], $out['exclude_paths']);
        $out['created_at'] = Mcp::iso($p['created_at']);
        $out['updated_at'] = Mcp::iso($p['updated_at']);
        $out['open_with'] = ['<button type="button" data-popup="' . $p['slug'] . '">…</button>', '<a href="#popup-' . $p['slug'] . '">…</a>', '{{popup:' . $p['slug'] . '}}'];
        $out['preview_url'] = site_url('?slate_popup_preview=' . $p['id']) . ' (for signed-in team members)';
        $out['edit_url'] = Mcp::absAdmin('popups/' . $p['id']);
        return $out;
    }

    public static function toolListPopups(array $a): array
    {
        $list = array_map(static fn($p) => self::summary(Popups::clean([], $p, true)), array_values(Popups::all()));
        return ['popups' => $list, 'how_to_open' => 'data-popup="slug" on any element, a link to #popup-slug, or {{popup:slug}} in a template or designed page.'];
    }

    public static function toolGetPopup(array $a): array
    {
        return self::full(self::findOrFail($a));
    }

    public static function toolSavePopup(array $a): array
    {
        $current = null;
        if (($a['id'] ?? '') !== '') {
            $current = Popups::all()[(string)$a['id']] ?? null;
            if (!$current) {
                throw new ToolError("No popup with id “{$a['id']}” (list_popups). Leave id out to create one.");
            }
        } elseif (trim((string)($a['name'] ?? '')) === '') {
            throw new ToolError('Give the new popup a name.');
        }
        $in = array_diff_key($a, ['confirm' => 1]);
        $warnings = [];
        if (isset($in['content'])) {
            $html = (string)$in['content'];
            if (preg_match('#<body\b[^>]*>(.*?)(</body>|$)#is', $html, $m)) {
                $html = $m[1];
            }
            $css = '';
            $html = (string)preg_replace_callback('#<style\b[^>]*>(.*?)</style\s*>#is', static function ($m) use (&$css) {
                $css .= trim($m[1]) . "\n";
                return '';
            }, $html);
            $html = (string)preg_replace(['#<script\b[^>]*>.*?</script\s*>#is', '#</?(script|html|head|body|meta|link|base|object|embed)\b[^>]*>#i'], '', $html);
            $in['content'] = trim($html);
            if ($css !== '') {
                $in['css'] = trim(($in['css'] ?? '') . "\n" . $css);
                $warnings[] = 'The <style> blocks of the content were moved to css.';
            }
        }
        foreach ((array)($in['types'] ?? []) as $type) {
            if (!ContentModel::type((string)$type)) {
                $warnings[] = "Unknown content type “{$type}”.";
            }
        }
        if (!$current && !array_key_exists('active', $in)) {
            $in['active'] = false;
        }
        try {
            $p = Popups::save($in, false); // MCP never stores scripts or event handlers
        } catch (\InvalidArgumentException $e) {
            throw new ToolError($e->getMessage());
        }
        if ($p['show_on'] === 'conditions' && !$p['on_load'] && !$p['on_scroll'] && !$p['on_exit']) {
            $warnings[] = 'No automatic trigger is on, so the conditions only make it available to buttons and links; set on_load, on_scroll or on_exit to open it by itself.';
        }
        if (in_array($in['show_on'] ?? '', ['types', 'paths'], true) && $p['show_on'] === 'placed') {
            $warnings[] = 'show_on is "' . $in['show_on'] . '" but none are set, so it shows only where placed.';
        }
        log_activity('mcp_popup_saved', $p['name'] . ' (' . $p['slug'] . ')');
        $out = self::full($p);
        unset($out['content'], $out['css']);
        return ['saved' => true, 'created' => !$current, 'popup' => $out] + ($warnings ? ['warnings' => $warnings] : []);
    }

    public static function toolDeletePopup(array $a): array
    {
        $p = self::findOrFail($a);
        Popups::delete($p['id']);
        log_activity('mcp_popup_deleted', $p['name'] . ' (' . $p['slug'] . ')');
        return ['deleted' => true, 'id' => $p['id'], 'slug' => $p['slug'], 'name' => $p['name']];
    }
}
