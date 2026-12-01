<?php
declare(strict_types=1);

namespace Slate;

/**
 * MCP tools for reusable components (Components.php): list, read, save, undo and delete. Placing a component is part of
 * write_page HTML (<div data-component="name"> with data-slot children) and templates ({{component:name}}); editing a
 * placement's content goes through get_page_structure ("components") and edit_page, like any text, link or image.
 * Reading needs edit_posts (agents that write pages place components), changing them manage_content_model (like templates).
 */
final class McpComponents
{
    public static function tools(): array
    {
        $name = ['type' => 'string', 'minLength' => 2, 'maxLength' => 40, 'description' => 'Component name: lowercase letters, numbers and dashes, e.g. "cta-band".'];
        $t = [];
        $t['list_components'] = ['group' => 'Components', 'title' => 'List components', 'cap' => 'edit_posts',
            'description' => 'Reusable components (global sections and loop item cards): name, label, kind, slots and how many pages and templates use each. '
                . 'Use a component for every section that repeats across pages instead of copying its HTML.',
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => new \stdClass()]];
        $t['get_component'] = ['group' => 'Components', 'title' => 'Get a component', 'cap' => 'edit_posts',
            'description' => 'HTML, CSS and slots of one component, an example placement to copy into write_page HTML, and where it is used (pages, templates).',
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['name'], 'properties' => ['name' => $name]]];
        $t['save_component'] = ['group' => 'Components', 'title' => 'Create or change a component', 'write' => true, 'cap' => 'manage_content_model',
            'description' => 'Create a reusable component or change one (send only what changes; the previous HTML/CSS is kept, undo_component puts it back). '
                . 'html: one root element; mark the parts each placement fills in with data-slot="name" (img = image slot, a = link slot, ul/ol = list, '
                . 'a block with paragraphs = rich text, anything else = text; force with data-slot-type="text|rich|image|link|list"). The slot content in the design is the default. '
                . 'Example: <section class="cta-band"><h2 data-slot="title">Ready to start?</h2><p data-slot="text">…</p><a class="btn" data-slot="button" href="/contact/">Talk to us</a></section>. '
                . 'css: scoped to the component by default ("&" or the root class is the outer element, e.g. ".cta-band{padding:var(--section-space) 0} h2{color:var(--color-primary)}"). '
                . 'Place it in write_page HTML with <div data-component="cta-band"><h2 data-slot="title">Own title</h2><a data-slot="button" href="/start/">Start</a></div> '
                . '(missing slots keep the default) or {{component:cta-band}} / {{#component name=cta-band}}<h2 data-slot="title">{{title}}</h2>{{/component}} in templates. '
                . 'Changing the design updates every page using it; each page keeps its slot content. kind "item" is a card for repeating groups (edit_page op loop_component).',
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['name'], 'properties' => [
                'name' => $name,
                'label' => ['type' => 'string', 'maxLength' => 120, 'description' => 'Readable name, e.g. "Call to action band".'],
                'kind' => ['type' => 'string', 'enum' => array_keys(Components::KINDS), 'description' => 'section (default): a section placed on pages; item: the card of a repeating group.'],
                'description' => ['type' => 'string', 'maxLength' => 500, 'description' => 'When to use it.'],
                'html' => ['type' => 'string', 'maxLength' => Components::MAX_HTML, 'description' => 'The design (required for a new component). Template tags such as {{site.name}} work.'],
                'css' => ['type' => 'string', 'maxLength' => Components::MAX_CSS, 'description' => 'CSS of the component; use the design-system variables (get_site).'],
                'scoped' => ['type' => 'boolean', 'description' => 'Limit the CSS to the component (default true). false prints it as written.'],
            ]]];
        $t['undo_component'] = ['group' => 'Components', 'title' => 'Undo a component change', 'write' => true, 'cap' => 'manage_content_model',
            'description' => 'Put back the previous HTML and CSS of a component (up to 20 earlier versions are kept). Every page using it follows.',
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['name'], 'properties' => ['name' => $name]]];
        $t['delete_component'] = ['group' => 'Components', 'title' => 'Delete a component', 'write' => true, 'destructive' => true, 'cap' => 'manage_content_model',
            'description' => 'Delete a component. Pages using it keep their last markup but no longer follow a design and lose its CSS; get_component shows where it is used.',
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['name'], 'properties' => ['name' => $name,
                'confirm' => ['type' => 'boolean', 'description' => 'Must be true. Deleting cannot be undone here: ask the user first.']]]];
        foreach ($t as $tool => &$def) {
            $def['handler'] = [self::class, 'tool' . str_replace('_', '', ucwords($tool, '_'))];
        }
        unset($def);
        return $t;
    }

    private static function orFail(string $name): array
    {
        $c = Components::find(strtolower(trim($name)));
        if (!$c) {
            throw new ToolError('No component named "' . mb_substr($name, 0, 40) . '". list_components shows the names.');
        }
        return $c;
    }

    private static function out(array $c, bool $full = false): array
    {
        $u = Components::usage((string)$c['name']);
        $out = ['name' => $c['name'], 'label' => $c['label'], 'kind' => $c['kind'], 'description' => $c['description'] ?: null,
            'slots' => (object)$c['slots'], 'used_on_pages' => count($u['pages']), 'used_in_templates' => count($u['templates']),
            'versions' => count(Components::versions((string)$c['name'])), 'updated_at' => Mcp::iso($c['updated_at'] ?? null),
            'edit_url' => Mcp::absAdmin('components/' . $c['name'])];
        if ($full) {
            $out += ['html' => $c['html'], 'css' => $c['css'], 'scoped' => !empty($c['scoped']), 'example_placement' => Components::example($c),
                'template_tag' => '{{component:' . $c['name'] . '}}',
                'pages' => array_map(static fn($p) => $p + ['url' => ($post = Posts::find($p['id'])) ? Posts::permalink($post, true) : null], $u['pages']),
                'templates' => $u['templates'], 'components' => $u['components']];
        }
        return array_filter($out, static fn($v) => $v !== null);
    }

    public static function toolListComponents(array $a): array
    {
        return ['components' => array_values(array_map(static fn($c) => self::out($c), Components::all())),
            'note' => 'Place one in write_page HTML: <div data-component="NAME"> with data-slot children (get_component gives an example). In templates: {{component:NAME}}.'];
    }

    public static function toolGetComponent(array $a): array
    {
        return self::out(self::orFail((string)$a['name']), true);
    }

    public static function toolSaveComponent(array $a): array
    {
        $name = strtolower(trim((string)$a['name']));
        $old = Components::find($name);
        if (!$old && !isset($a['html'])) {
            throw new ToolError('A new component needs html.');
        }
        $warnings = [];
        if (isset($a['html']) && !Auth::can('unfiltered_html') && HtmlPages::stripScripts((string)$a['html']) !== (string)$a['html']) {
            $warnings[] = 'Scripts and event handlers were removed (this user may not use unfiltered HTML).';
        }
        try {
            $res = Components::save(array_intersect_key($a, array_flip(['name', 'label', 'kind', 'description', 'html', 'css', 'scoped'])) + ['name' => $name]);
        } catch (\InvalidArgumentException $e) {
            throw new ToolError($e->getMessage());
        }
        log_activity('mcp_component_saved', $name);
        $c = (array)Components::find($name);
        return ['saved' => true, 'created' => $res['created'], 'pages_updated' => $res['synced']] + self::out($c)
            + ['example_placement' => Components::example($c)] + ($warnings ? ['warnings' => $warnings] : []);
    }

    public static function toolUndoComponent(array $a): array
    {
        $c = self::orFail((string)$a['name']);
        if (!Components::undo((string)$c['name'])) {
            throw new ToolError('There is no earlier version of this component.');
        }
        log_activity('mcp_component_undo', (string)$c['name']);
        return ['restored' => true] + self::out((array)Components::find((string)$c['name']));
    }

    public static function toolDeleteComponent(array $a): array
    {
        $c = self::orFail((string)$a['name']);
        $u = Components::usage((string)$c['name']);
        Components::delete((string)$c['name']);
        log_activity('mcp_component_deleted', (string)$c['name']);
        return ['deleted' => true, 'name' => $c['name'], 'pages_keeping_last_markup' => count($u['pages']), 'templates_affected' => count($u['templates'])];
    }
}
