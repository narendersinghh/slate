<?php
declare(strict_types=1);

namespace Slate;

/**
 * Site-building tools of the MCP server (Mcp.php is the transport, auth and the content tools): content model, terms,
 * templates, design system, menus, SEO, on-page editing, page imports, media details, settings, modules and the key's user,
 * plus the guide "How to build a site with Slate" (MCP prompt "build_site" and resource slate://guide/build-site).
 *
 * Every tool reuses the dashboard's own validation and save functions (ContentModel::clean…, Templates::save with its
 * versions, DesignSystem::save, Menus::save, Seo::save…, StructuredData::saveAdmin, Settings::save, PageEditor::apply),
 * checks the dashboard capability ('cap'), needs a read & write key for changes ('write') and confirm:true for deletions
 * ('destructive'). Writes are logged as "mcp_…".
 *
 * Deliberately not exposed: users (except reading the key's own user), module install/activate/upload (runs code),
 * secrets of any kind, security settings, email/SMTP, AI provider keys, update tokens, the Google service account,
 * API/webhook/MCP settings, custom head/body code, backups and scheduled tasks.
 */
final class McpSite
{
    public const GUIDE_URI = 'slate://guide/build-site';
    private const MAX_HTML = 1024 * 1024;
    private const MAX_CSS = 512 * 1024;

    /** Groups (and capabilities) of the tools defined in Mcp.php. */
    public const CORE_GROUPS = [
        'get_site' => 'Site', 'list_content' => 'Content', 'get_content' => 'Content', 'create_content' => 'Content', 'update_content' => 'Content', 'bulk_content' => 'Content',
        'search' => 'Content', 'get_revisions' => 'Content', 'restore_revision' => 'Content', 'write_page' => 'Designed pages',
        'list_templates' => 'Templates', 'get_template' => 'Templates', 'list_media' => 'Media', 'upload_media_from_url' => 'Media',
        'create_media_upload' => 'Media', 'upload_media' => 'Media',
    ];

    /** Capabilities of the tools defined in Mcp.php (their handlers check them too). */
    public const CORE_CAPS = [
        'create_content' => 'edit_posts', 'update_content' => 'edit_posts', 'bulk_content' => 'edit_posts', 'write_page' => 'edit_posts', 'restore_revision' => 'edit_posts',
        'list_templates' => 'manage_content_model', 'get_template' => 'manage_content_model', 'list_media' => 'edit_posts', 'upload_media_from_url' => 'upload_media',
        'create_media_upload' => 'upload_media', 'upload_media' => 'upload_media',
    ];

    /** Settings the MCP server may read and change (tab => sections). Everything else is not exposed. */
    private const SETTINGS = [
        'general' => ['identity', 'reading', 'search', 'permalinks', 'locale'],
        'content' => ['writing', 'optimization', 'uploads'],
        'appearance' => ['theme', 'css'],
        'seo' => ['titles', 'indexing', 'sitemap', 'robots', 'schema', 'social'],
        'integrations' => ['analytics', 'verification'],
        'performance' => ['cache', 'output'],
        'ai' => ['voice'],
        'system' => ['maintenance'],
    ];
    /** Keys inside allowed sections that stay hidden (personal data, upload types that could allow scripts). */
    private const DENY_KEYS = ['admin_email', 'media_allowed'];
    /** Any key looking like a secret is never exposed, whatever section it is in. */
    private const SECRET_KEY = '/secret|token|password|passwd|_pass$|^pass_|api_?key|private|credential|^smtp_|_key$|service_account|^security_/i';

    /** What the MCP server deliberately leaves out (shown by describe_capabilities). */
    public const EXCLUDED = [
        'Users and roles (only the key\'s own user can be read with get_current_user).',
        'Deleting modules, and installing or activating them unless the site owner allows it (AI › Connect AI apps › Options: modules are drafted for review by default).',
        'Secrets of any kind: API keys, AI provider keys, update tokens, the Google service-account key, IndexNow key management.',
        'Security settings (dashboard address, IP lists, headers and CSP, two-factor, sessions), email/SMTP, REST API, webhooks and MCP settings.',
        'Custom head/body/footer code, restoring backups, scheduled tasks and core updates (making a backup is available).',
        'Deleting content items (move them to draft instead, or ask the user).',
        'Reading form entries unless the Forms module allows it (Forms settings).',
    ];

    // ------------------------------------------------------------------ registry

    private static function obj(array $props, array $required = []): array
    {
        $s = ['type' => 'object', 'additionalProperties' => false, 'properties' => $props ?: new \stdClass()];
        if ($required) {
            $s['required'] = $required;
        }
        return $s;
    }

    private static function confirm(): array
    {
        return ['type' => 'boolean', 'description' => 'Must be true. Deleting cannot be undone here: ask the user first.'];
    }

    public static function tools(): array
    {
        $str = static fn(int $max, string $desc = '', int $min = 0): array => array_filter(['type' => 'string', 'maxLength' => $max, 'minLength' => $min ?: null,
            'description' => $desc ?: null], static fn($v) => $v !== null);
        $slug = $str(39, 'Lowercase slug: letters, numbers, dashes or underscores, starting with a letter.', 2);
        $ops = ['type' => 'array', 'minItems' => 1, 'maxItems' => 200, 'items' => ['type' => 'object', 'additionalProperties' => true, 'required' => ['op']],
            'description' => 'Operations, applied in order and saved together (one revision): '
                . '{"op":"text","id":"e12","html":"New <strong>text</strong>"} (inline tags only), {"op":"attr","id":"e3","name":"href","value":"/contact/"}, '
                . '{"op":"image","id":"e7","src":"https://…/photo.webp","alt":"…"} (or "media": id), {"op":"style","id":"e4","style":{"color":"var(--color-primary)"}}, '
                . '{"op":"tag","id":"e5","tag":"h2"}, {"op":"remove","id":"e9"}, {"op":"loop","id":"l1","action":"duplicate|remove|move","index":0,"to":2}, '
                . '{"op":"loop_dynamic","id":"l1","source":{"kind":"posts","type":"post","limit":3,"orderby":"published_at","order":"desc"},"map":{"e20":"title","e21":"excerpt","link:0":"url"}}, '
                . '{"op":"loop_static","id":"l1"}, {"op":"field","bind":"post:12:title","value":"…"}, '
                . '{"op":"loop_component","id":"l1","component":"team-card"} (every item becomes a placement of that item component; "save_as":"team-card" saves the first item as a new one; "component":"" unlinks).'];
        $fieldDef = ['type' => 'object', 'additionalProperties' => false, 'required' => ['name', 'type'], 'properties' => [
            'name' => $str(60, 'Machine name (a-z, 0-9, _), used as {{field:name}} in templates and in fields of create_content.'),
            'label' => $str(200),
            'type' => ['type' => 'string', 'enum' => array_keys(ContentModel::FIELD_TYPES)],
            'required' => ['type' => 'boolean'],
            'help' => $str(500), 'placeholder' => $str(200), 'default' => $str(1000),
            'width' => ['type' => 'string', 'enum' => ['25', '33', '50', '66', '75', '100']],
            'options' => ['type' => 'array', 'maxItems' => 200, 'items' => ['type' => 'string', 'maxLength' => 200], 'description' => 'Choices of select, radio and checkbox fields.'],
            'post_type' => $str(200, 'Relationship fields: post type slugs they may point to, comma separated (empty = any).'),
            'taxonomy' => $str(39, 'Taxonomy fields: the taxonomy slug.'),
            'sub_fields' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'object'], 'description' => 'Repeater fields: the fields of one row (same shape, one level deep).'],
        ]];
        $menuItem = ['type' => 'object', 'additionalProperties' => false, 'required' => ['label'], 'properties' => [
            'label' => $str(120, 'Link text (empty for post/term links = their title).'),
            'type' => ['type' => 'string', 'enum' => ['custom', 'post', 'term'], 'description' => 'custom = url; post = a content item (object_id); term = a taxonomy term (object_id). Default custom.'],
            'url' => $str(500, 'For custom links: /path/, https://…, mailto: or tel:.'),
            'object_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Item or term id for post/term links.'],
            'new_tab' => ['type' => 'boolean'],
            'class' => $str(100, 'CSS classes for the menu item (e.g. "btn").'),
            'match' => $str(2000, 'Other pages this item stands for, one address per line, * for the rest (e.g. "/website-design/\n/services/*"). On them the item gets the class current-parent; '
                . 'it also gets it on its sub-items, pages under its address and child pages of a linked page.'),
            'children' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'object'], 'description' => 'Sub-menu items (same shape, up to 3 levels).'],
        ]];
        $colors = ['type' => 'array', 'maxItems' => 40, 'items' => self::obj(['id' => $str(40, 'e.g. "primary"; becomes var(--color-ID), .text-ID, .bg-ID.'),
            'name' => $str(40), 'value' => $str(60, 'Hex (#1a2b3c), rgb(), rgba(), hsl() or transparent.'),
            'role' => ['type' => 'string', 'enum' => array_merge([''], array_keys(DesignSystem::COLOR_ROLES)), 'description' => 'What the colour is for (optional; a colour whose id is a role name has that role): '
                . implode('; ', array_map(static fn($k, $v) => "$k = $v", array_keys(DesignSystem::COLOR_ROLES), DesignSystem::COLOR_ROLES)) . '.']], ['id', 'value'])];
        $classes = ['type' => 'array', 'maxItems' => 100, 'items' => self::obj(['name' => $str(60, 'Class name without the dot.'),
            'css' => $str(4000, 'CSS declarations only, e.g. "padding:1rem;border-radius:var(--radius);" (no braces or selectors).'),
            'hover' => $str(4000, 'Declarations for :hover (optional).'),
            'tablet' => $str(4000, 'Declarations for tablets and smaller, i.e. screens up to layout.bp_tablet px (optional), e.g. "grid-template-columns:1fr 1fr;".'),
            'mobile' => $str(4000, 'Declarations for phones, screens up to layout.bp_mobile px (optional, printed after tablet so it wins), e.g. "grid-template-columns:1fr;".'),
            'group' => ['type' => 'string', 'enum' => array_merge([''], array_keys(DesignSystem::CLASS_GROUPS)), 'description' => 'Group in the Styles screen (optional; guessed from the name: btn… buttons, card… cards, grid…/section… layout).']], ['name'])];
        $vars = ['type' => 'array', 'maxItems' => 100, 'items' => self::obj(['name' => $str(60, 'Without the leading dashes, e.g. "shadow-card" for var(--shadow-card).'),
            'value' => $str(300)], ['name', 'value'])];
        $typeEntry = self::obj(['font' => ['type' => 'string', 'enum' => ['heading', 'body']], 'size' => ['type' => 'number', 'minimum' => 8, 'maximum' => 160, 'description' => 'px'],
            'weight' => ['type' => 'integer', 'minimum' => 100, 'maximum' => 900], 'line' => ['type' => 'number', 'minimum' => 0.8, 'maximum' => 3],
            'tracking' => ['type' => 'number', 'minimum' => -0.2, 'maximum' => 0.5, 'description' => 'em']]);
        $seoType = ['title_template' => $str(200, 'e.g. "%title% %sep% %site%". Variables: %title% %site% %tagline% %sep% %year% %page% %category%.'),
            'description_template' => $str(500, 'Taxonomies only: meta description of term pages without their own, e.g. "Everything about %title% on %site%." Empty = the term description.'),
            'robots' => ['type' => 'string', 'enum' => ['index', 'noindex']], 'sitemap' => ['type' => 'boolean', 'description' => 'Include in the XML sitemap.']];
        $siteCap = ['manage_menus', 'manage_settings'];

        $t = [];
        // -------------------------------------------------------------- site
        $t['describe_capabilities'] = ['group' => 'Site', 'title' => 'What this key can do',
            'description' => 'Every tool grouped by feature, whether this key may use it (and if not, why), and what the MCP server deliberately does not expose. Use get_site for the site itself.',
            'inputSchema' => self::obj([])];
        $t['get_current_user'] = ['group' => 'Site', 'title' => 'The key\'s user',
            'description' => 'The user this API key acts as: name, role, capabilities, author profile (bio, photo, job title, author page, profile links) and the key (name, scope). Other users are not available.',
            'inputSchema' => self::obj([])];
        $t['update_my_profile'] = ['group' => 'Site', 'title' => 'Update my author profile', 'write' => true, 'cap' => 'edit_posts',
            'description' => 'Change the author profile of the key\'s own user, shown in author boxes ({{author.name}}, {{author.bio}}, {{author.image}}, {{author.url}}, {{author.job_title}}) '
                . 'and in the author schema of articles. Only the values sent change. Other users\' profiles are edited in the dashboard (Users).',
            'inputSchema' => self::obj([
                'display_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 191, 'description' => 'Name shown as the author.'],
                'bio' => ['type' => 'string', 'maxLength' => 2000, 'description' => 'Short author description (plain text).'],
                'job_title' => ['type' => 'string', 'maxLength' => 120],
                'avatar' => ['type' => ['integer', 'null'], 'description' => 'Media id of the author photo (square works best), null to remove.'],
                'website' => ['type' => 'string', 'maxLength' => 500],
                'author_page' => ['type' => ['integer', 'null'], 'description' => 'Content item about the author (e.g. an "About the author" page); it becomes {{author.url}}. null to remove.'],
                'same_as' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'string', 'maxLength' => 500], 'description' => 'Profile addresses (LinkedIn, X…) for sameAs in the schema.'],
            ])];
        $t['list_modules'] = ['group' => 'Site', 'title' => 'List modules', 'cap' => ['manage_modules', 'manage_settings'],
            'description' => 'Installed modules: name, version, active or not, and their dashboard pages. To add features see list_available_modules, install_module and create_module.',
            'inputSchema' => self::obj([])];
        // -------------------------------------------------------------- content model
        $t['get_content_model'] = ['group' => 'Content model', 'title' => 'Content model', 'cap' => 'manage_content_model',
            'description' => 'All post types, taxonomies and custom field groups with their full definitions, plus the field types, "supports" features and icons you can use.',
            'inputSchema' => self::obj([])];
        $t['save_post_type'] = ['group' => 'Content model', 'title' => 'Create or change a post type', 'write' => true, 'cap' => 'manage_content_model',
            'description' => 'Create a post type (e.g. "service", "project", "team") or change one: send only what changes. New types are public with an archive at /<rewrite>/ unless set otherwise. '
                . 'Rename with original_slug (existing items move along). Add custom fields with save_field_group and taxonomies with save_taxonomy.',
            'inputSchema' => self::obj([
                'slug' => $slug, 'original_slug' => $str(39, 'Current slug when renaming.'),
                'singular' => $str(60, 'e.g. "Service".'), 'plural' => $str(60, 'e.g. "Services".'),
                'description' => $str(500), 'public' => ['type' => 'boolean', 'description' => 'Has pages on the website. Default true for new types.'],
                'has_archive' => ['type' => 'boolean', 'description' => 'Listing page at /<rewrite>/. Default true.'],
                'hierarchical' => ['type' => 'boolean', 'description' => 'Items can have parents (like pages).'],
                'rewrite' => $str(100, 'URL base, e.g. "services" (items at /services/<slug>/). Default: the slug.'),
                'supports' => ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'string', 'enum' => array_keys(ContentModel::SUPPORTS)],
                    'description' => 'Editor features. Default for new types: title, editor, excerpt, featured_image, seo, frontend_edit.'],
                'icon' => $str(40, 'Dashboard icon name (see get_content_model icons).'),
                'menu_position' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 200],
                'show_in_menu' => ['type' => 'boolean'],
            ], ['slug'])];
        $t['delete_post_type'] = ['group' => 'Content model', 'title' => 'Delete a post type', 'write' => true, 'destructive' => true, 'cap' => 'manage_content_model',
            'description' => 'Delete a custom post type (post and page cannot be deleted). Its items stay in the database unless delete_content is true (then they are deleted permanently).',
            'inputSchema' => self::obj(['slug' => $slug, 'delete_content' => ['type' => 'boolean'], 'confirm' => self::confirm()], ['slug'])];
        $t['save_taxonomy'] = ['group' => 'Content model', 'title' => 'Create or change a taxonomy', 'write' => true, 'cap' => 'manage_content_model',
            'description' => 'Create a taxonomy (e.g. "service-category") for one or more post types, or change one (send only what changes). Then add terms with save_term or the terms argument of create_content.',
            'inputSchema' => self::obj([
                'slug' => $slug, 'original_slug' => $str(39, 'Current slug when renaming.'),
                'singular' => $str(60), 'plural' => $str(60),
                'post_types' => ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'string', 'maxLength' => 39], 'description' => 'Post type slugs that use it.'],
                'hierarchical' => ['type' => 'boolean', 'description' => 'Terms can have parents (like categories). Default false (like tags).'],
                'public' => ['type' => 'boolean', 'description' => 'Term archive pages on the website. Default true.'],
                'rewrite' => $str(100, 'URL base of term archives. Default: the slug.'),
            ], ['slug'])];
        $t['delete_taxonomy'] = ['group' => 'Content model', 'title' => 'Delete a taxonomy', 'write' => true, 'destructive' => true, 'cap' => 'manage_content_model',
            'description' => 'Delete a custom taxonomy and all its terms (category and tag cannot be deleted). Content items stay.',
            'inputSchema' => self::obj(['slug' => $slug, 'confirm' => self::confirm()], ['slug'])];
        $t['save_field_group'] = ['group' => 'Content model', 'title' => 'Create or change custom fields', 'write' => true, 'cap' => 'manage_content_model',
            'description' => 'Create a group of custom fields shown on post types and/or taxonomies, or change one by id (fields, when sent, replace the group\'s fields). '
                . 'Field types: ' . implode(', ', array_keys(ContentModel::FIELD_TYPES)) . '. Repeaters take sub_fields; relation fields point to items of post_type; image/file fields store media ids. '
                . 'Values are set with create_content/update_content fields and shown in templates with {{field:name}}.',
            'inputSchema' => self::obj([
                'id' => $str(20, 'Existing group id (from get_content_model) to change it.'),
                'title' => $str(120),
                'position' => ['type' => 'string', 'enum' => ['main', 'side'], 'description' => 'Where the group shows in the editor.'],
                'post_types' => ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'string', 'maxLength' => 39]],
                'taxonomies' => ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'string', 'maxLength' => 39]],
                'fields' => ['type' => 'array', 'maxItems' => 100, 'items' => $fieldDef],
            ])];
        $t['delete_field_group'] = ['group' => 'Content model', 'title' => 'Delete custom fields', 'write' => true, 'destructive' => true, 'cap' => 'manage_content_model',
            'description' => 'Delete a field group. Values already stored on content stay but are no longer edited or shown by name.',
            'inputSchema' => self::obj(['id' => $str(20), 'confirm' => self::confirm()], ['id'])];
        // -------------------------------------------------------------- terms
        $t['list_terms'] = ['group' => 'Terms', 'title' => 'List terms',
            'description' => 'Terms of a taxonomy (categories, tags, custom) with id, slug, parent, description, custom fields, item count and URL.',
            'inputSchema' => self::obj(['taxonomy' => $str(39), 'search' => $str(100), 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'Default 100.']], ['taxonomy'])];
        $t['save_term'] = ['group' => 'Terms', 'title' => 'Create or change a term', 'write' => true, 'cap' => 'manage_terms',
            'description' => 'Create a term in a taxonomy, or change one by id (send only what changes): name, slug, description (HTML), parent, custom fields of the taxonomy, SEO.',
            'inputSchema' => self::obj(['taxonomy' => $str(39), 'id' => ['type' => 'integer', 'minimum' => 1], 'name' => $str(100), 'slug' => $str(100),
                'description' => $str(20000), 'parent_id' => ['type' => ['integer', 'null']], 'fields' => ['type' => 'object', 'additionalProperties' => true],
                'seo' => self::obj(['title' => $str(300), 'description' => $str(500), 'robots_index' => ['type' => 'string', 'enum' => ['default', 'index', 'noindex']],
                    'og_image' => ['type' => ['integer', 'null']]])], ['taxonomy'])];
        $t['delete_term'] = ['group' => 'Terms', 'title' => 'Delete a term', 'write' => true, 'destructive' => true, 'cap' => 'manage_terms',
            'description' => 'Delete a term. Content using it stays.',
            'inputSchema' => self::obj(['id' => ['type' => 'integer', 'minimum' => 1], 'confirm' => self::confirm()], ['id'])];
        // -------------------------------------------------------------- designed pages, on-page editing, import
        $t['get_page_structure'] = ['group' => 'Designed pages', 'title' => 'Editable parts of a page',
            'description' => 'The parts of an item that can be edited one by one (the same ids the on-page editor uses): text elements, images, links (id "e…") and repeating groups (id "l…", with their items). '
                . 'Works for designed pages (write_page, imports) and for normal content. Then change them with edit_page.',
            'inputSchema' => self::obj(['id' => ['type' => 'integer', 'minimum' => 1]], ['id'])];
        $t['edit_page'] = ['group' => 'Designed pages', 'title' => 'Edit parts of a page', 'write' => true, 'cap' => ['edit_posts'],
            'description' => 'Change parts of a page by id, like a person clicking on the live page: replace a text, a link, an image, duplicate or remove an item of a repeating group, '
                . 'or connect a repeating group to live content (loop_dynamic). Ids come from get_page_structure. Saved together with one revision.',
            'inputSchema' => self::obj(['id' => ['type' => 'integer', 'minimum' => 1], 'ops' => $ops], ['id', 'ops'])];
        $t['import_pages_from_url'] = ['group' => 'Designed pages', 'title' => 'Import pages from a website', 'write' => true, 'cap' => 'unfiltered_html',
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true],
            'description' => 'Fetch public web pages (with their CSS, images, fonts and scripts) and save each as a designed page, editable by clicking on the live page. '
                . 'design "keep" keeps the page\'s own CSS, "site" uses this site\'s design system completely, "partial" keeps the page\'s CSS and applies the design system only for site_parts '
                . '(' . implode(', ', array_keys(HtmlPages::PARTS)) . '), e.g. ["typography"]. Pages are drafts unless publish is true. Needs a user allowed to use unfiltered HTML (imported pages bring their own scripts).',
            'inputSchema' => self::obj([
                'urls' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'items' => ['type' => 'string', 'maxLength' => 2000]],
                'follow_links' => ['type' => 'boolean', 'description' => 'Also import the pages these pages link to on the same site (up to 20 pages).'],
                'design' => ['type' => 'string', 'enum' => ['keep', 'partial', 'site']],
                'site_parts' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(HtmlPages::PARTS)], 'description' => 'With design "partial": which parts follow the design system.'],
                'type' => $str(39, 'Content type of the new items. Default "page".'),
                'publish' => ['type' => 'boolean'],
            ], ['urls'])];
        // -------------------------------------------------------------- templates
        $t['save_template'] = ['group' => 'Templates', 'title' => 'Create or change a template', 'write' => true, 'cap' => 'manage_content_model',
            'description' => 'Create a site template or change one by id (send only what changes; the previous HTML/CSS is kept as a version, undo_template puts it back). '
                . 'kind/target: single/<post type> (every item of a type; single/<type>__<slug> for one item), archive/<post type> (listing), term/<taxonomy> (term archive), special/404, special/search or special/<module page> (list_templates › special_pages), header/site or footer/site (a header or footer replacing the theme\'s; make several with different conditions, inside_theme does not apply). '
                . 'conditions: where it shows, {"show": [rules], "hide": [rules]}; no show rule means everywhere its kind applies. Rules: all, front, search, 404, type:<post type>, item:<id>, '
                . 'children:<id> (pages under that parent), in_term:<term id> (items in a category/tag), archive:<post type> (listing), tax:<taxonomy> (its term archives), term:<term id>, '
                . 'url:</path/> (* matches the rest, e.g. url:/services/*). Headers and footers take every rule; single takes item, children, in_term, url; term takes term, url; archive takes url. '
                . 'When several active templates fit a page the most specific wins (one item before its type, the front page before the whole site), then the newest. '
                . 'enabled:true switches off the others with the same kind, target and conditions. inside_theme:true renders it between the theme header and footer. '
                . 'Without html, a new template starts from Slate\'s starter for that kind. HTML uses template tags, not PHP: {{title}} {{{content}}} {{excerpt}} {{url}} {{date}} {{image}} {{image:thumb|priority}} (main image above the fold) {{image_url}} '
                . '{{link:123}} (address of content item 123: link pages by id, never a typed path) '
                . '{{field:name}} {{{field:name}}} {{field:photo|image}} {{terms:category}} {{#if field:name}}…{{else}}…{{/if}} {{#each field:repeater}}{{item:sub}}{{/each}} '
                . '{{#each related:field}}…{{/each}} {{#posts}}…{{else}}No items{{/posts}} (archives) {{{pagination}}} {{#query type=post limit=3 orderby=title order=asc term=category:news}}…{{/query}} (limit up to 500, or limit=all; filter with field=name value=x op=eq|ne|gt|gte|lt|lte|contains, true/false fields with value=1 or 0) '
                . '{{#list type=listing per_page=24 filters=topic,region placeholder="Search listings" class="grid"}}<article>…{{title}}…</article>{{else}}Nothing matches.{{/list}} '
                . '(a list visitors search and filter: search box, a row of chips with counts per taxonomy in filters, result count, page numbers; works without JavaScript, '
                . 'sorted by title unless orderby is given, takes the same field/term filters as query; misspellings and words that mean the same: update_settings search_synonyms, search_misspellings) '
                . '{{#terms taxonomy=category}}{{item.name}}{{/terms}} {{site.name}} {{menu:primary}} {{{breadcrumbs}}} {{archive.title}} {{form:contact}}. '
                . 'Author box and dates: {{author.name}} {{author.bio}} {{author.image}} {{author.url}} {{author.job_title}} {{#if author.bio}}…{{/if}} {{date:F j, Y}} {{modified:F j, Y}} {{#if updated}}…{{/if}} {{#if reviewed}}{{reviewed:F j, Y}}{{/if}}. '
                . 'Use the design-system variables and classes (get_site). Scripts are removed for users without unfiltered HTML.',
            'inputSchema' => self::obj([
                'id' => $str(20, 'Existing template id (list_templates) to change it.'),
                'name' => $str(120),
                'kind' => ['type' => 'string', 'enum' => array_keys(Templates::KINDS)],
                'target' => $str(120, 'Post type, "type__slug", taxonomy, "404" or "search".'),
                'html' => $str(self::MAX_HTML),
                'css' => $str(self::MAX_CSS, 'CSS for this template (plain CSS, may use var(--color-primary) etc.).'),
                'inside_theme' => ['type' => 'boolean', 'description' => 'Wrap in the theme header and footer. Default true for new templates.'],
                'enabled' => ['type' => 'boolean', 'description' => 'Put it in use. Default false for new templates.'],
                'conditions' => self::obj(['show' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'maxLength' => 200]],
                    'hide' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'maxLength' => 200]]]) + ['description' => 'Where it shows, e.g. {"show": ["front"]} or {"show": ["children:12", "url:/services/*"], "hide": ["item:40"]}. Omit to keep the current ones.'],
            ])];
        $t['undo_template'] = ['group' => 'Templates', 'title' => 'Undo a template change', 'write' => true, 'cap' => 'manage_content_model',
            'description' => 'Put back the previous HTML and CSS of a template (each save keeps up to 20 earlier versions).',
            'inputSchema' => self::obj(['id' => $str(20)], ['id'])];
        $t['delete_template'] = ['group' => 'Templates', 'title' => 'Delete a template', 'write' => true, 'destructive' => true, 'cap' => 'manage_content_model',
            'description' => 'Delete a template. Its pages then render with the theme (or another active template).',
            'inputSchema' => self::obj(['id' => $str(20), 'confirm' => self::confirm()], ['id'])];
        $t['get_template_structure'] = ['group' => 'Templates', 'title' => 'Editable parts of a template', 'cap' => 'manage_content_model',
            'description' => 'The static parts of a template that can be changed one by one (ids "te…", "tl…"): headings, texts, buttons, images outside of list blocks and template tags. Change them with edit_template_parts.',
            'inputSchema' => self::obj(['id' => $str(20)], ['id'])];
        $t['edit_template_parts'] = ['group' => 'Templates', 'title' => 'Edit parts of a template', 'write' => true, 'cap' => 'manage_content_model',
            'description' => 'Change static parts of a template by id (from get_template_structure), with the same operations as edit_page (text, attr, image, style, tag, remove, loop). '
                . 'Only the changed bytes are rewritten; the previous version is kept (undo_template). For bigger changes use save_template.',
            'inputSchema' => self::obj(['id' => $str(20), 'ops' => $ops], ['id', 'ops'])];
        // -------------------------------------------------------------- design system
        $t['get_design_system'] = ['group' => 'Design system', 'title' => 'Design system', 'cap' => $siteCap,
            'description' => 'The full design system (Appearance › Styles): colours, fonts (heading, body, optional accent), type scale, layout (site width, gutters, section spacing, tablet/mobile breakpoints), '
                . 'global classes (with hover, tablet and mobile styles), custom CSS variables, and the font names you can choose from.',
            'inputSchema' => self::obj([])];
        $t['update_design_system'] = ['group' => 'Design system', 'title' => 'Change the design system', 'write' => true, 'cap' => $siteCap,
            'description' => 'Change the site-wide styles; send only what changes. Colours, classes and variables are added or replaced by id/name (remove_* deletes). '
                . 'Every colour becomes var(--color-ID) with .text-ID and .bg-ID classes; fonts become var(--font-heading)/var(--font-body)/var(--font-accent); type sizes var(--fs-h1)… and var(--type-h1)…; '
                . 'layout var(--container) (content width; .container adds var(--gutter) outside it) var(--gutter) var(--radius) var(--radius-button) var(--section-space), plus var(--gutter-mobile) var(--section-space-mobile) var(--bp-tablet) var(--bp-mobile). '
                . 'On screens up to bp_mobile, --gutter and --section-space switch to the mobile values automatically. Classes may have tablet and mobile declarations (printed in @media (max-width:bp_tablet/bp_mobile px)). '
                . 'Global classes are usable everywhere (.btn, .container, .section, .eyebrow are built in). Do this first when building a site, from the plan agreed with plan_site '
                . '(give colours a role; define the whole type scale; add the global classes pages will reuse), then check it with audit_design_system.',
            'inputSchema' => self::obj([
                'colors' => $colors, 'remove_colors' => ['type' => 'array', 'maxItems' => 40, 'items' => ['type' => 'string', 'maxLength' => 40]],
                'fonts' => self::obj(['heading' => $str(60, 'Any Google font name (e.g. "Playfair Display"), a self-hosted family saved with save_font_family, or system-ui, Georgia, ui-monospace.'), 'body' => $str(60),
                    'accent' => $str(60, 'Optional third font for display text, e.g. "Instrument Serif"; var(--font-accent) (falls back to the heading font). "" removes it.'),
                    'google' => ['type' => 'boolean', 'description' => 'Load the fonts from Google Fonts.']]),
                'type' => self::obj(array_fill_keys(array_keys(DesignSystem::TYPE_KEYS), $typeEntry)),
                'layout' => self::obj(['container' => ['type' => 'integer', 'minimum' => 600, 'maximum' => 2400, 'description' => 'Site width: max content width of .container, px (default 1200).'],
                    'gutter' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 120, 'description' => 'Side padding of .container, px (default 24).'],
                    'gutter_mobile' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 120, 'description' => 'Side padding on phones (up to bp_mobile), px (default 16).'],
                    'radius' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 60], 'button_radius' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 60],
                    'section_space' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 300, 'description' => 'Vertical padding of .section, px.'],
                    'section_space_mobile' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 300, 'description' => 'Vertical padding of .section on phones, px (default 56).'],
                    'bp_tablet' => ['type' => 'integer', 'minimum' => 320, 'maximum' => 2400, 'description' => 'Tablet breakpoint: tablet styles apply up to this width, px (default 1024).'],
                    'bp_mobile' => ['type' => 'integer', 'minimum' => 320, 'maximum' => 2400, 'description' => 'Mobile breakpoint, px (default 640); must be smaller than bp_tablet.']]),
                'classes' => $classes, 'remove_classes' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'string', 'maxLength' => 60]],
                'vars' => $vars, 'remove_vars' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'string', 'maxLength' => 60]],
                'apply_elements' => ['type' => 'boolean', 'description' => 'Style h1-h6, body text and small globally (not only through classes).'],
                'responsive' => ['type' => 'boolean', 'description' => 'Scale headings down on small screens.'],
            ])];
        // -------------------------------------------------------------- menus
        $t['save_font_family'] = ['group' => 'Design system', 'title' => 'Self-hosted font family', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Define a font family from WOFF2 (or WOFF) files in the media library: upload each file first (create_media_upload or upload_media), then pass faces '
                . 'with their media ids, weight ("400", or a range like "100 900" for a variable font) and style. Replaces the family of that name. use_as makes it the heading, body '
                . 'and/or accent font of the design system. Slate prints @font-face with font-display: swap and preloads the main file of the heading and body fonts; '
                . 'such a family is never requested from Google Fonts.',
            'inputSchema' => self::obj(['name' => $str(60, 'Family name used in CSS, e.g. "Syne".'),
                'faces' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 24, 'items' => self::obj(['media_id' => ['type' => 'integer', 'minimum' => 1],
                    'weight' => ['type' => 'string', 'pattern' => '^[0-9]{1,4}( [0-9]{1,4})?$', 'description' => '"400", "700", or "100 900" for a variable font.'],
                    'style' => ['type' => 'string', 'enum' => Fonts::STYLES],
                    'preload' => ['type' => 'boolean', 'description' => 'Load early: fetch this file with the page (an italic or bold file used above the fold), so text does not jump. The main upright file of the heading and body fonts always loads early.']], ['media_id'])],
                'fallback' => ['type' => 'string', 'enum' => array_keys(Fonts::FALLBACKS), 'description' => 'Generic family used until the file loads (default sans-serif).'],
                'use_as' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['heading', 'body', 'accent']]]], ['name', 'faces'])];
        $t['delete_font_family'] = ['group' => 'Design system', 'title' => 'Remove a self-hosted font family', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Remove a self-hosted family (its files stay in the media library). A heading, body or accent font that used it falls back to the default font. Needs confirm:true; ask the user first.',
            'inputSchema' => self::obj(['name' => $str(60), 'confirm' => ['type' => 'boolean']], ['name'])];
        $t['list_menus'] = ['group' => 'Menus', 'title' => 'List menus', 'cap' => $siteCap,
            'description' => 'All menus with their items (resolved URLs) and the theme\'s menu locations (e.g. primary, footer) with the menu assigned to each.',
            'inputSchema' => self::obj([])];
        $t['save_menu'] = ['group' => 'Menus', 'title' => 'Create or change a menu', 'write' => true, 'cap' => $siteCap,
            'description' => 'Create a menu or replace one by id: name, location (a theme location from list_menus; assigning it takes it from any other menu) and items (custom links, content items, terms; nested children for sub-menus). '
                . 'Shown by the theme and in templates with {{menu:<location>}}. The current page\'s item gets the class current (aria-current="page"); an item whose section contains it gets current-parent (see match).',
            'inputSchema' => self::obj([
                'id' => $str(40, 'Existing menu id to replace it.'), 'name' => $str(100),
                'location' => ['type' => ['string', 'null'], 'maxLength' => 40, 'description' => 'Theme location, "" or null for none.'],
                'items' => ['type' => 'array', 'maxItems' => 200, 'items' => $menuItem],
            ])];
        $t['delete_menu'] = ['group' => 'Menus', 'title' => 'Delete a menu', 'write' => true, 'destructive' => true, 'cap' => $siteCap,
            'description' => 'Delete a menu (its location then shows nothing).',
            'inputSchema' => self::obj(['id' => $str(40), 'confirm' => self::confirm()], ['id'])];
        // -------------------------------------------------------------- SEO
        $t['get_seo_settings'] = ['group' => 'SEO', 'title' => 'SEO settings', 'cap' => 'manage_settings',
            'description' => 'Global SEO settings (titles, indexing, sitemap, robots.txt, organisation schema, social), the defaults per content type and taxonomy (title template, robots, schema type, sitemap), '
                . 'the schema types you can use, and which instant-indexing engines are on. Change global settings with update_settings (keys starting with seo_), defaults with set_seo_defaults.',
            'inputSchema' => self::obj([])];
        $t['set_seo_defaults'] = ['group' => 'SEO', 'title' => 'SEO defaults of a type or taxonomy', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Set the SEO defaults of one content type (title template, robots, schema type, sitemap, default share image) or one taxonomy (title template, robots, sitemap, archive schema). Send type or taxonomy.',
            'inputSchema' => self::obj($seoType + [
                'type' => $str(39), 'taxonomy' => $str(39),
                'schema' => ['type' => 'string', 'enum' => array_keys(Seo::SCHEMA_TYPES), 'description' => 'Schema.org type of the items (types only).'],
                'og_image' => ['type' => ['integer', 'null'], 'description' => 'Default share image (media id) of the type.'],
                'archive_schema' => ['type' => 'string', 'enum' => ['collection', 'itemlist'], 'description' => 'Taxonomies: CollectionPage or ItemList on term archives.'],
            ])];
        $t['get_schema_mapping'] = ['group' => 'SEO', 'title' => 'Schema mapping of a type', 'cap' => 'manage_settings',
            'description' => 'For a content type and a schema type (default: the type\'s schema), the schema.org properties (required ones marked), the sources they can come from (built-in values, custom fields, taxonomies) and the current mapping.',
            'inputSchema' => self::obj(['type' => $str(39), 'schema' => ['type' => 'string', 'enum' => array_keys(Seo::SCHEMA_TYPES)]], ['type'])];
        $t['set_schema_mapping'] = ['group' => 'SEO', 'title' => 'Map schema properties', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Set the schema type of a content type and where its properties come from: map {"offers.price": "field:price", "name": "@title", "brand.name": "=Acme"} '
                . '(sources from get_schema_mapping; "=text" is a fixed value; "" clears). A fixed value may be a pattern with sources in braces and several values split by " | ", '
                . 'e.g. "sameAs": "=https://www.wikidata.org/wiki/{field:wikidata_id} | {field:website}" (a value whose source is empty is left out). Properties not sent keep their mapping. The JSON-LD of every item of the type follows.',
            'inputSchema' => self::obj(['type' => $str(39), 'schema' => ['type' => 'string', 'enum' => array_keys(Seo::SCHEMA_TYPES)],
                'map' => ['type' => 'object', 'additionalProperties' => ['type' => 'string', 'maxLength' => 500]]], ['type', 'schema'])];
        $t['list_redirects'] = ['group' => 'SEO', 'title' => 'List redirects', 'cap' => 'manage_settings',
            'description' => 'Redirect rules (from, to, code, regex).', 'inputSchema' => self::obj([])];
        $t['add_redirects'] = ['group' => 'SEO', 'title' => 'Add redirects', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Add redirect rules, replacing rules with the same "from". from is a path ("/old-page/"), or a regular expression with regex:true ("^/blog/(.*)$" to "/news/$1"). code 301 (default), 302, 307, 308, or 410 (gone, no target).',
            'inputSchema' => self::obj(['redirects' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 500, 'items' => self::obj([
                'from' => $str(500), 'to' => $str(1000), 'code' => ['type' => 'integer', 'enum' => [301, 302, 307, 308, 410]], 'regex' => ['type' => 'boolean']], ['from'])]], ['redirects'])];
        $t['remove_redirects'] = ['group' => 'SEO', 'title' => 'Remove redirects', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Remove the redirect rules with these "from" values.',
            'inputSchema' => self::obj(['from' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 500, 'items' => ['type' => 'string', 'maxLength' => 500]]], ['from'])];
        $t['replace_old_address'] = ['group' => 'SEO', 'title' => 'Fix links to an old address', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Links to an earlier address of this site (an old domain, a staging or migration copy) still saved in content, SEO data and schema, menus, settings and module data. '
                . 'Without apply: how many saved items contain it, per area. With apply:true a database backup is made first, then every link keeps its path and points to the current address '
                . '(old-style post URLs then redirect to the new ones). Ask the user before applying.',
            'inputSchema' => self::obj(['old_url' => $str(300), 'apply' => ['type' => 'boolean', 'description' => 'Rewrite the links (default false: only count).']], ['old_url'])];
        $t['reset_robots_overrides'] = ['group' => 'SEO', 'title' => 'Reset item robots to the type default', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Published content and terms whose own robots setting (noindex, index, nofollow) differs from their type\'s default, often values a migration '
                . 'brought from the previous site. Without apply: how many and which (up to 100). With apply:true they use their type\'s default again; items: only these refs '
                . '("post:12", "term:5"). Some pages are noindexed on purpose (thank-you pages, landing pages for ads): ask the user before applying.',
            'inputSchema' => self::obj(['apply' => ['type' => 'boolean', 'description' => 'Reset them (default false: only list).'],
                'items' => ['type' => 'array', 'maxItems' => 500, 'items' => ['type' => 'string', 'pattern' => '^(post|term):[0-9]+$']]])];
        $t['clear_custom_schema'] = ['group' => 'SEO', 'title' => 'Clear custom schema of items', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Content with its own custom JSON-LD (the Custom schema box of SEO). After a migration this is often the previous SEO plugin\'s whole '
                . 'graph (WebSite, Organization, WebPage, Article, author) repeating what Slate outputs itself. Without apply: how many and which (up to 100) with '
                . 'their schema types. With apply:true their custom schema is emptied; items: only these refs ("post:12"). Hand-written schema (an FAQ, an event) '
                . 'may be intended: ask the user before applying.',
            'inputSchema' => self::obj(['apply' => ['type' => 'boolean', 'description' => 'Empty it (default false: only list).'],
                'items' => ['type' => 'array', 'maxItems' => 500, 'items' => ['type' => 'string', 'pattern' => '^post:[0-9]+$']]])];
        $t['get_site_parts'] = ['group' => 'Appearance', 'title' => 'Read the imported header, footer or site head', 'cap' => 'manage_settings',
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            'description' => 'What the Site Mirror theme prints around every page, captured from the previous site: header or footer (markup), head or foot (the '
                . 'stylesheets, styles and scripts of <head> and the end of <body>: items with t css|style|js|inline, id, href/src, css/js), body_class (classes of <body>). '
                . 'Change them with edit_site_part. Not available on sites without an imported design.',
            'inputSchema' => self::obj(['part' => ['type' => 'string', 'enum' => ['header', 'footer', 'head', 'foot', 'body_class']]], ['part']),
            'handler' => [self::class, 'toolGetSiteParts']];
        $t['edit_site_part'] = ['group' => 'Appearance', 'title' => 'Edit the imported header, footer or site head', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Change an imported (Site Mirror) part by replacing text, like editing a file: each old_text must occur exactly once (include enough '
                . 'surrounding text). header/footer: markup; template tags are rendered there ({{site.name}}, {{{component:NAME}}}, {{menu:primary}}, tags from modules) and '
                . 'Settings › Logo still replaces the old site name. head/foot: the JSON text get_site_parts returns (one item per entry); remove: ids of items to drop '
                . '(an item without id: "#" and its position). body_class: the class list. Every save keeps the previous version (20 kept): undo:true puts the last one back. '
                . 'The page cache is cleared.',
            'inputSchema' => self::obj(['part' => ['type' => 'string', 'enum' => ['header', 'footer', 'head', 'foot', 'body_class']],
                'edits' => ['type' => 'array', 'maxItems' => 50, 'items' => self::obj(['old_text' => $str(20000, '', 1), 'new_text' => $str(20000)], ['old_text', 'new_text'])],
                'remove' => ['type' => 'array', 'maxItems' => 100, 'items' => $str(200, '', 1), 'description' => 'head/foot: item ids to remove ("#3" for the 4th item without id).'],
                'undo' => ['type' => 'boolean', 'description' => 'Put the previous version back instead of editing.']], ['part']),
            'handler' => [self::class, 'toolEditSitePart']];
        $t['clean_page_assets'] = ['group' => 'Appearance', 'title' => 'Remove captured stylesheets or styles from every page', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Site Mirror sites keep, per page and per listing, the stylesheets and inline styles captured from the previous site (_wpm_css, _wpm_style). '
                . 'Remove ones that are no longer needed from all of them at once: stylesheets by address (e.g. /content/assets/core/css/dist/block-library/style.min.css), '
                . 'styles by their id (the name in their /*# sourceURL=… */ comment, e.g. wp-emoji-styles-inline-css). Without apply: how many pages carry them. '
                . 'With apply:true they are removed and the page cache is cleared. For the site-wide head use edit_site_part (part head).',
            'inputSchema' => self::obj(['stylesheets' => ['type' => 'array', 'maxItems' => 50, 'items' => $str(500, '', 1)],
                'styles' => ['type' => 'array', 'maxItems' => 50, 'items' => $str(200, '', 1)],
                'apply' => ['type' => 'boolean', 'description' => 'Remove them (default false: only count).']]),
            'handler' => [self::class, 'toolCleanPageAssets']];
        $t['create_preview_link'] = ['group' => 'Content', 'title' => 'Shareable preview link', 'write' => true, 'cap' => 'edit_posts',
            'description' => 'A link anyone can open without signing in (a client, a reviewer, you) to see one item, also a draft, exactly as visitors would: '
                . 'no admin bar, always noindex, never cached. It works until it expires (hours, default 24, at most 720) or is revoked with revoke_preview_links. '
                . 'write_page, create_content, update_content and get_content already return share_preview for items that are not published; use this for a fresh link or another lifetime.',
            'inputSchema' => self::obj(['id' => ['type' => 'integer', 'minimum' => 1], 'hours' => ['type' => 'integer', 'minimum' => 1, 'maximum' => PreviewLinks::MAX_HOURS]], ['id'])];
        $t['revoke_preview_links'] = ['group' => 'Content', 'title' => 'Revoke preview links', 'write' => true, 'cap' => 'edit_posts',
            'description' => 'Stop shared preview links of one item at once: link_id for one link, otherwise all of them. Without revoke:true only lists the active links.',
            'inputSchema' => self::obj(['id' => ['type' => 'integer', 'minimum' => 1], 'link_id' => ['type' => 'string', 'pattern' => '^[a-f0-9]{16}$'],
                'revoke' => ['type' => 'boolean', 'description' => 'Revoke (default false: only list).']], ['id'])];
        $t['trash_content'] = ['group' => 'Content', 'title' => 'Move content to trash', 'write' => true, 'cap' => 'delete_posts',
            'description' => 'Move one item to the trash, e.g. a test draft. Only drafts and items pending review unless any_status:true (ask the user first for published items). '
                . 'Nothing is deleted for good: a person restores it from the dashboard (Content › Trash, Restore), and shared preview links of the item stop working. '
                . 'The homepage and the posts page cannot be trashed.',
            'inputSchema' => self::obj(['id' => ['type' => 'integer', 'minimum' => 1], 'any_status' => ['type' => 'boolean', 'description' => 'Also published, private or scheduled items (default false).']], ['id'])];
        $t['list_broken_links'] = ['group' => 'SEO', 'title' => 'Broken links in URL fields', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Links in URL fields (custom fields of type url, also inside repeaters) of published items that stopped working: gone (404, 410) or failing twice in a row, '
                . 'each with the items and fields that use it, so they can be fixed with update_content or bulk_content. The site checks a few links each hour, each about once a week '
                . '(SEO › Broken links). check:true first checks up to 25 links that are due (never checked first); call again while remaining > 0 to cover more.',
            'inputSchema' => self::obj(['check' => ['type' => 'boolean', 'description' => 'Check links that are due before listing (default false).'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'Most broken links to return (default 100).']])];
        $t['replace_urls'] = ['group' => 'Content', 'title' => 'Search and replace links', 'write' => true, 'cap' => 'manage_settings',
            'description' => 'Change one address to another in content (content, excerpts, term descriptions), custom fields, SEO data (canonical, schema) and menus, '
                . 'e.g. a moved section (/blog/ → /articles/) or another domain (https://old.example.com → https://www.example.com). Matches http and https, with or without www, '
                . 'JSON-escaped links and root-relative links on this site; the rest of each link is kept and /blog does not match /blog-2. Without apply: how many items and which (up to 50). '
                . 'With apply:true a database backup is made first. Ask the user before applying. For links to an earlier address of this whole site use replace_old_address.',
            'inputSchema' => self::obj(['from' => $str(500), 'to' => $str(500), 'apply' => ['type' => 'boolean', 'description' => 'Replace (default false: only count).'],
                'areas' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['content', 'fields', 'seo', 'menus']], 'description' => 'Where to search (default: all).']], ['from', 'to'])];
        $t['request_indexing'] = ['group' => 'SEO', 'title' => 'Request indexing', 'write' => true, 'cap' => 'publish_posts',
            'description' => 'Ask search engines (Google Indexing API, IndexNow) to crawl published items now, like "Request indexing" in the editor. Needs instant indexing switched on under SEO. '
                . 'ids: published items; urls: addresses on this site (needs manage_settings).',
            'inputSchema' => self::obj(['ids' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'integer', 'minimum' => 1]],
                'urls' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'string', 'maxLength' => 2000]]])];
        // -------------------------------------------------------------- media
        $rights = ['type' => 'object', 'additionalProperties' => false, 'properties' => ['source' => $str(500, 'Where it came from (link, agency, archive).'),
            'author' => $str(500, 'Photographer or creator.'), 'license' => $str(500, 'e.g. "CC BY 4.0", "bought from …", "own photo".'),
            'checked' => $str(10, 'Date the rights were checked, YYYY-MM-DD ("" clears).'), 'notes' => $str(2000)],
            'description' => 'Private copyright record: only in the dashboard and these tools, never on pages, in feeds or the REST API; deleted with the file. Keys not sent keep their value; "" clears one.'];
        $mediaEdit = ['alt' => $str(255), 'title' => $str(255), 'caption' => $str(1000), 'filename' => $str(100, 'New file name without extension.'), 'rights' => $rights];
        $t['update_media'] = ['group' => 'Media', 'title' => 'Change media details', 'write' => true, 'cap' => 'upload_media',
            'description' => 'Set the alt text, title, caption or private copyright record (rights) of a media item, or rename its file (SEO-friendly name; links in content follow).',
            'inputSchema' => self::obj(['id' => ['type' => 'integer', 'minimum' => 1]] + $mediaEdit, ['id'])];
        $t['bulk_media'] = ['group' => 'Media', 'title' => 'Change many media items', 'write' => true, 'cap' => 'upload_media',
            'description' => 'Like update_media for up to 200 items in one call: [{"id": 12, "alt": "…", "rights": {"license": "CC BY 4.0", "checked": "2027-01-02"}}, …]. '
                . 'Each item is saved on its own: the result lists the ids updated and an error for each one that failed.',
            'inputSchema' => self::obj(['items' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 200,
                'items' => self::obj(['id' => ['type' => 'integer', 'minimum' => 1]] + $mediaEdit, ['id'])]], ['items'])];
        // -------------------------------------------------------------- settings
        $t['get_settings'] = ['group' => 'Settings', 'title' => 'Read settings',
            'description' => 'Site settings this key may see, grouped: site identity, homepage & reading, permalinks, date & language, revisions, image optimisation, uploads, theme, SEO, analytics IDs, site verification, '
                . 'cache & HTML output, AI brand voice, maintenance mode. Secrets, security, email and integration credentials are never included.',
            'inputSchema' => self::obj(['group' => ['type' => 'string', 'enum' => array_keys(self::SETTINGS)]])];
        $t['update_settings'] = ['group' => 'Settings', 'title' => 'Change settings', 'write' => true,
            'description' => 'Change settings by key (keys from get_settings): {"values": {"site_title": "Acme", "front_page": "page", "front_page_id": 12, "seo_sitemap_enabled": true}}. '
                . 'Values are validated like in the dashboard; unknown or protected keys are refused.',
            'inputSchema' => self::obj(['values' => ['type' => 'object', 'additionalProperties' => ['type' => ['string', 'number', 'integer', 'boolean', 'array', 'null']]]], ['values'])];
        foreach ($t as $name => &$tool) {
            $tool['handler'] = [self::class, 'tool' . str_replace('_', '', ucwords($name, '_'))];
        }
        unset($tool);
        $t += McpPopups::tools(); // list_popups, get_popup, save_popup, delete_popup (own handlers)
        return $t;
    }

    // ------------------------------------------------------------------ guide: prompt + resource

    public static function guide(): string
    {
        $forms = Modules::isActive('slate-forms');
        return "# How to build a site with Slate\n\n"
            . "Slate is a CMS: content lives in typed items (post types with custom fields and taxonomies), pages are rendered by templates or saved as complete designed pages, "
            . "and a global design system provides CSS variables and classes. Build in this order and check each step on the live site.\n\n"
            . "1. **Look around.** get_site (types, fields, templates, menus, design system, modules, your tools). describe_capabilities shows what this key may do.\n"
            . "2. **Plan before building.** plan_site returns what the site already has, what is missing, the plan saved by earlier sessions and a plan template. "
            . "Write the plan with the user and store it with save_site_plan (update its steps as you go):\n"
            . "   - colour palette with roles (primary, secondary, accent, text, muted, background, surface, border; contrast of text on background at least 4.5:1);\n"
            . "   - type scale for h1-h6, body, small and button (a base size and a ratio, e.g. 17px × 1.25), with weights, line heights and how big headings get on phones;\n"
            . "   - spacing and section rhythm (section space on desktop and phones, a spacing scale such as --space-s/m/l), radius and shadows;\n"
            . "   - container width, gutters and the tablet/mobile breakpoints;\n"
            . "   - global classes: buttons (.btn, .btn-outline, .btn-light), text (.eyebrow, .lead), layout (.container, .section, .section-alt, .section-dark, .grid-2, .grid-3, .stack), "
            . "cards (.card, .icon-box, .stat), utilities (.badge, .text-center);\n"
            . "   - then the content model, templates, reusable sections and every page with its sections in order.\n"
            . "3. **Design system first** (before any page). update_design_system: colours with their role (each becomes var(--color-ID), .text-ID, .bg-ID), heading, body and accent fonts, the whole type scale, "
            . "container width (site width), gutters, radius, section spacing, tablet/mobile breakpoints, variables (spacing, shadows), and the global classes with hover, tablet and mobile styles "
            . "(plan_site has ready-made CSS for the common ones). Then audit_design_system and fix its errors and warnings. Everything after this uses these classes and variables, so the site stays consistent.\n"
            . "4. **Content model.** save_post_type for each kind of item (services, projects, team, products), save_taxonomy for groupings, save_field_group for custom fields "
            . "(text, image, repeater, relation, select…). Field names become {{field:name}} in templates.\n"
            . "5. **Templates and reusable parts.** save_template with kind single (one item), archive (listing of a type), term (a taxonomy archive), special 404/search or a module page. Use template tags, not PHP: "
            . "{{title}}, {{{content}}}, {{field:price}}, {{field:photo|image}}, {{#each field:faq}}{{item:question}}{{/each}}, {{#posts}}…{{/posts}}, "
            . "{{#query type=service limit=3}}<a href=\"{{url}}\">{{title}}</a>{{/query}}, {{menu:primary}}, {{site.name}}. Set enabled:true to make it live. "
            . "undo_template reverts a change. Sections that repeat across pages (call-to-action band, testimonials, footer CTA) become reusable components, and popups are made "
            . "with their own tools, if your tool list has them (list_components/save_component, list_popups/save_popup); otherwise keep them as global classes plus template markup.\n"
            . "6. **Pages.** write_page for designed pages (home, landing pages): a complete HTML document built from the global classes (.section, .container, .btn, .card, .grid-3 …) "
            . "and the design-system variables; its own <style> only for one-off layout, never hard-coded brand colours, fonts or font sizes (missing a reusable style? add it to the design system). "
            . "Responsive, real copy and alt texts. Template tags work inside it ({{#query}} lists of live items, {{form:slug}}). create_content for ordinary pages and items, with fields and terms. "
            . "Everything is a draft until publish:true; ask the user before publishing. Fine-tune with get_page_structure + edit_page. Set the homepage with update_settings "
            . "(front_page: \"page\", front_page_id: <id>).\n"
            . "   **Components** for anything that repeats across pages (a CTA band, a stats row, testimonial or team cards): save_component with the design and "
            . "data-slot=\"name\" on the parts that change (texts, images, links), then place it in write_page HTML as <div data-component=\"cta-band\"><h2 data-slot=\"title\">…</h2></div> "
            . "(or {{component:cta-band}} in templates). Each placement keeps its own slot content (get_page_structure lists them, edit_page edits them) while a design change "
            . "with save_component updates every page. A card design shared by several repeating groups is a component of kind \"item\" (edit_page op loop_component).\n"
            . "7. **Images.** upload_media_from_url with a descriptive filename and alt text (a file on the user's computer: create_media_upload gives a one-time link for curl, upload_media takes base64 up to 8 MB); use the returned url or id (featured_media_id, image fields).\n"
            . "8. **Menus.** save_menu with items pointing at items (type post, object_id), terms or custom URLs, and a theme location from list_menus (primary, footer).\n"
            . "9. **SEO.** seo on create_content/update_content (title, description, schema_type), set_seo_defaults per type (title template, schema), set_schema_mapping "
            . "(e.g. Service, Product, Event properties from custom fields), add_redirects for old URLs, update_settings for site-wide SEO (seo_title_template, seo_schema_name, "
            . "seo_sitemap_enabled…), request_indexing after publishing.\n"
            . ($forms ? "10. **Forms.** save_form (fields, messages, notification email), then place it with {{form:slug}} in a page or template, or [form slug=\"…\"] in content. list_forms shows entry counts.\n"
                : "10. **Forms.** Activate the Forms module in the dashboard to get form tools (save_form) and {{form:slug}}.\n")
            . "11. **Popups.** save_popup for modals, slide-ins, top/bottom bars and full-screen overlays (designed HTML with the design-system classes, {{form:slug}} works inside). "
            . "Open one from any page with <button data-popup=\"slug\"> or <a href=\"#popup-slug\">, place it with {{popup:slug}}, or show it automatically (on_load/on_scroll/on_exit) on all pages, "
            . "some types or some addresses, with a frequency. list_popups, get_popup, delete_popup (confirm:true). New popups are off until active:true.\n"
            . "12. **Check.** audit_design_system (hard-coded colours/fonts, one-off CSS repeated across pages, near-duplicate classes), fix what it finds, mark the steps done with save_site_plan.\n"
            . "\nRules: never invent ids, look them up; keep revisions (every content change keeps one, templates keep versions); deleting needs confirm:true and the user's consent; "
            . "secrets, users and security settings are not available through MCP; modules follow the site's module setting (get_module_guide).";
    }

    public static function prompts(): array
    {
        return [['name' => 'build_site', 'title' => 'How to build a site with Slate',
            'description' => 'Step by step: plan, design system, content model, templates and reusable parts, pages, menus, SEO and forms, with the tools for each step.',
            'arguments' => [['name' => 'brief', 'description' => 'What the site is about (optional).', 'required' => false]]]];
    }

    public static function getPrompt(array $params): array
    {
        if (($params['name'] ?? '') === 'create_module') {
            $feature = trim(mb_substr((string)(is_scalar($params['arguments']['feature'] ?? null) ? $params['arguments']['feature'] : ''), 0, 4000));
            return ['description' => 'Extend Slate with a new module', 'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => McpModules::promptText($feature)]]]];
        }
        if (($params['name'] ?? '') !== 'build_site') {
            throw new McpError(-32602, 'Unknown prompt: ' . (is_string($params['name'] ?? null) ? $params['name'] : '(none)'));
        }
        $brief = trim(mb_substr((string)(is_scalar($params['arguments']['brief'] ?? null) ? $params['arguments']['brief'] : ''), 0, 4000));
        $text = self::guide() . ($brief !== '' ? "\n\n## The site to build\n\n" . $brief : '');
        return ['description' => 'How to build a site with Slate', 'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $text]]]];
    }

    public static function resources(): array
    {
        return [['uri' => self::GUIDE_URI, 'name' => 'build-site-guide', 'title' => 'How to build a site with Slate', 'mimeType' => 'text/markdown',
            'description' => 'The order to build in (plan first) and the tools for each step.']];
    }

    public static function readResource(array $params): array
    {
        if (($params['uri'] ?? '') === McpModules::GUIDE_URI && Auth::can('manage_modules')) {
            return ['contents' => [['uri' => McpModules::GUIDE_URI, 'mimeType' => 'text/markdown', 'text' => McpModules::guide()]]];
        }
        if (($params['uri'] ?? '') !== self::GUIDE_URI) {
            throw new McpError(-32002, 'Resource not found: ' . (is_string($params['uri'] ?? null) ? $params['uri'] : '(none)'));
        }
        return ['contents' => [['uri' => self::GUIDE_URI, 'mimeType' => 'text/markdown', 'text' => self::guide()]]];
    }

    // ------------------------------------------------------------------ site

    /** Extra parts of get_site: menus and locations, templates, active modules, the guide. */
    public static function siteExtras(): array
    {
        $locations = (array)(Theme::meta()['menus'] ?? []);
        $menus = [];
        foreach (Menus::all() as $m) {
            $menus[] = ['id' => $m['id'], 'name' => $m['name'], 'location' => ($m['location'] ?? '') ?: null, 'items' => self::countItems((array)$m['items'])];
        }
        $out = [
            'menus' => $menus,
            'menu_locations' => array_map(static fn($k, $label) => ['location' => $k, 'label' => $label, 'menu_id' => Menus::byLocation((string)$k)['id'] ?? null],
                array_keys($locations), $locations),
            'modules' => array_values(array_map(static fn($m) => ['slug' => $m['slug'], 'name' => $m['name'] ?? $m['slug'], 'version' => (string)($m['version'] ?? '')],
                array_filter(Modules::all(), static fn($m) => !empty($m['active'])))),
            'guide' => 'Read the prompt "build_site" or the resource ' . self::GUIDE_URI . ' before building a whole site, and call plan_site first.',
            'site_plan' => ($plan = SitePlan::get()) ? ['saved' => true, 'updated_at' => $plan['updated_at'] ?? null, 'steps' => $plan['steps'] ?? new \stdClass(),
                'note' => 'A plan agreed earlier: read it with plan_site (stored_plan) and follow it.'] : ['saved' => false, 'note' => 'No plan yet: call plan_site.'],
            'components' => Auth::can('edit_posts') ? Components::summaries() : [],
        ];
        if (Auth::can('manage_content_model')) {
            $out['templates'] = array_values(array_map(static fn($t) => ['id' => $t['id'], 'name' => $t['name'], 'kind' => $t['kind'], 'target' => $t['target'],
                'active' => !empty($t['enabled'])], Templates::all()));
            $out['field_groups'] = array_values(array_map(static fn($g) => ['id' => $g['id'] ?? '', 'title' => $g['title'] ?? '',
                'post_types' => (array)($g['location']['post_types'] ?? []), 'taxonomies' => (array)($g['location']['taxonomies'] ?? []),
                'fields' => count((array)($g['fields'] ?? []))], ContentModel::fieldGroups()));
        }
        return $out;
    }

    private static function countItems(array $items): int
    {
        $n = 0;
        foreach ($items as $it) {
            $n += 1 + self::countItems((array)($it['children'] ?? []));
        }
        return $n;
    }

    public static function toolDescribeCapabilities(array $a): array
    {
        $groups = [];
        foreach (Mcp::allTools() as $name => $tool) {
            $why = Mcp::toolBlocked($tool);
            $groups[(string)($tool['group'] ?? 'Modules')][] = array_filter(['tool' => $name, 'title' => $tool['title'] ?? $name, 'writes' => !empty($tool['write']),
                'deletes' => !empty($tool['destructive']) ?: null, 'available' => $why === null, 'why_not' => $why], static fn($v) => $v !== null);
        }
        $u = Auth::user();
        return ['site' => (string)Options::get('site_title'), 'user' => $u['display_name'] ?? '', 'role' => $u['role'] ?? '', 'key_scope' => Mcp::scope(),
            'groups' => $groups, 'not_available_through_mcp' => self::EXCLUDED, 'guide' => self::GUIDE_URI . ' (or the prompt build_site)'];
    }

    public static function toolGetCurrentUser(array $a): array
    {
        $u = (array)Auth::user();
        $role = (string)($u['role'] ?? '');
        $caps = array_values(array_filter(array_keys(Roles::CAPS), static fn($c) => Auth::can($c)));
        $key = Mcp::key();
        $meta = is_array($u['meta'] ?? null) ? $u['meta'] : (json_decode((string)($u['meta'] ?? ''), true) ?: []);
        $author = Authors::get((int)($u['id'] ?? 0));
        return ['id' => (int)($u['id'] ?? 0), 'username' => (string)($u['username'] ?? ''), 'display_name' => (string)($u['display_name'] ?? ''),
            'role' => $role, 'role_label' => Roles::label($role), 'capabilities' => $caps,
            'profile' => ['bio' => (string)($meta['bio'] ?? ''), 'job_title' => (string)($meta['job_title'] ?? ''), 'avatar' => (int)($meta['avatar'] ?? 0) ?: null,
                'website' => (string)($meta['website'] ?? ''), 'author_page' => (int)($meta['author_page'] ?? 0) ?: null, 'same_as' => (array)($meta['same_as'] ?? []),
                'author_url' => (string)($author['url'] ?? '')],
            'key' => ['name' => (string)($key['name'] ?? ''), 'prefix' => 'slt_' . ($key['prefix'] ?? '') . '_…', 'scope' => Mcp::scope(),
                'created_at' => Mcp::iso($key['created_at'] ?? null), 'last_used' => Mcp::iso($key['last_used'] ?? null)]];
    }

    public static function toolUpdateMyProfile(array $a): array
    {
        $id = (int)Auth::id();
        $row = $id ? DB::row('SELECT * FROM {{users}} WHERE id = :id', ['id' => $id]) : null;
        if (!$row) {
            throw new ToolError('This key has no user.');
        }
        $meta = json_decode((string)$row['meta'], true) ?: [];
        if (isset($a['avatar']) && $a['avatar'] && !(($m = Media::find((int)$a['avatar'])) && Media::isImage($m))) {
            throw new ToolError("No image with media id {$a['avatar']}.");
        }
        if (isset($a['author_page']) && $a['author_page'] && !Posts::find((int)$a['author_page'])) {
            throw new ToolError("No content item with id {$a['author_page']}.");
        }
        $keys = ['bio', 'job_title', 'avatar', 'website', 'author_page', 'same_as'];
        $clean = Authors::cleanProfile(array_intersect_key($a, array_flip($keys)) + array_intersect_key($meta, array_flip($keys)));
        $update = ['meta' => json_encode($clean + $meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
        if (isset($a['display_name']) && trim(strip_tags((string)$a['display_name'])) !== '') {
            $update['display_name'] = mb_substr(trim(strip_tags((string)$a['display_name'])), 0, 191);
        }
        DB::update('users', $update, ['id' => $id]);
        Authors::forget($id);
        PageCache::clear();
        log_activity('mcp_profile_updated', (string)$row['username']);
        return ['saved' => true, 'author' => Authors::get($id)];
    }

    public static function toolListModules(array $a): array
    {
        $pages = [];
        foreach (Modules::adminPages() as $p) {
            if (($p['section'] ?? '') !== 'hidden' && !empty($p['module'])) {
                $pages[$p['module']][] = ['label' => $p['label'], 'url' => Mcp::absAdmin('m/' . $p['slug'])];
            }
        }
        $settings = Modules::settingsSections();
        $out = [];
        foreach (Modules::all() as $slug => $m) {
            $out[] = ['slug' => $slug, 'name' => (string)($m['name'] ?? $slug), 'version' => (string)($m['version'] ?? ''), 'active' => !empty($m['active']),
                'description' => (string)($m['description'] ?? ''), 'admin_pages' => $pages[$slug] ?? [], 'has_settings' => isset($settings[$slug])];
        }
        return ['modules' => $out, 'note' => 'Read-only. Installing, activating, updating and deleting modules runs code and is only possible in the dashboard.'];
    }

    // ------------------------------------------------------------------ content model

    public static function toolGetContentModel(array $a): array
    {
        $stored = (array)(Options::get('field_groups') ?: []);
        $groups = [];
        foreach (ContentModel::fieldGroups() as $id => $g) {
            $groups[] = ['id' => (string)($g['id'] ?? $id), 'title' => (string)($g['title'] ?? ''), 'position' => (string)($g['position'] ?? 'main'),
                'post_types' => (array)($g['location']['post_types'] ?? []), 'taxonomies' => (array)($g['location']['taxonomies'] ?? []),
                'editable' => isset($stored[$id]), 'fields' => array_map([Mcp::class, 'fieldDef'], (array)($g['fields'] ?? []))];
        }
        $storedTypes = (array)(Options::get('post_types') ?: []);
        $types = [];
        foreach (ContentModel::types() as $slug => $d) {
            $types[] = ['slug' => $slug, 'singular' => $d['singular'] ?? $slug, 'plural' => $d['plural'] ?? $slug, 'public' => ($d['public'] ?? true) !== false,
                'has_archive' => !empty($d['has_archive']), 'hierarchical' => !empty($d['hierarchical']), 'rewrite' => (string)($d['rewrite'] ?? ''),
                'supports' => array_values((array)($d['supports'] ?? [])), 'icon' => (string)($d['icon'] ?? ''), 'description' => (string)($d['description'] ?? ''),
                'builtin' => isset(ContentModel::builtinTypes()[$slug]), 'editable' => isset(ContentModel::builtinTypes()[$slug]) || isset($storedTypes[$slug]),
                'taxonomies' => array_keys(ContentModel::taxonomiesFor($slug)), 'items' => (int)DB::val('SELECT COUNT(*) FROM {{posts}} WHERE type = :t', ['t' => $slug])];
        }
        $storedTax = (array)(Options::get('taxonomies') ?: []);
        $taxes = [];
        foreach (ContentModel::taxonomies() as $slug => $d) {
            $taxes[] = ['slug' => $slug, 'singular' => $d['singular'] ?? $slug, 'plural' => $d['plural'] ?? $slug, 'post_types' => array_values((array)($d['post_types'] ?? [])),
                'hierarchical' => !empty($d['hierarchical']), 'public' => ($d['public'] ?? true) !== false, 'rewrite' => (string)($d['rewrite'] ?? ''),
                'builtin' => isset(ContentModel::builtinTaxonomies()[$slug]), 'editable' => isset(ContentModel::builtinTaxonomies()[$slug]) || isset($storedTax[$slug])];
        }
        return ['post_types' => $types, 'taxonomies' => $taxes, 'field_groups' => $groups, 'field_types' => ContentModel::FIELD_TYPES,
            'supports' => ContentModel::SUPPORTS, 'icons' => Icons::names(),
            'note' => 'editable:false means the definition comes from a module or is built in code; it cannot be changed here.'];
    }

    public static function toolSavePostType(array $a): array
    {
        $original = isset($a['original_slug']) ? (string)$a['original_slug'] : null;
        $current = ContentModel::type($original ?? (string)$a['slug']);
        $stored = (array)(Options::get('post_types') ?: []);
        $key = $original ?? (string)$a['slug'];
        if ($original !== null && !$current) {
            throw new ToolError("There is no post type “{$original}” to rename.");
        }
        if ($current && !isset(ContentModel::builtinTypes()[$key]) && !isset($stored[$key])) {
            throw new ToolError("The post type “{$key}” comes from a module and cannot be changed here.");
        }
        $in = array_intersect_key($a, array_flip(['slug', 'singular', 'plural', 'description', 'public', 'has_archive', 'hierarchical', 'rewrite', 'supports', 'icon', 'menu_position', 'show_in_menu']));
        if ($current) {
            $in += $current;
            $original ??= $key;
        } else {
            $in += ['public' => true, 'has_archive' => true, 'show_in_menu' => true, 'supports' => ['title', 'editor', 'excerpt', 'featured_image', 'seo', 'frontend_edit']];
        }
        $def = ContentModel::cleanTypeDef($in, $original);
        if (is_string($def)) {
            throw new ToolError($def);
        }
        ContentModel::saveType($def, $original);
        PageCache::clear();
        log_activity('mcp_post_type_saved', $def['slug']);
        return ['saved' => true, 'created' => !$current, 'post_type' => $def,
            'archive_url' => $def['public'] && $def['has_archive'] && $def['rewrite'] !== '' && !str_contains($def['rewrite'], '%') ? site_url(ltrim(Posts::trail('/' . $def['rewrite']), '/')) : null];
    }

    public static function toolDeletePostType(array $a): array
    {
        $slug = (string)$a['slug'];
        if (!ContentModel::type($slug) || !isset(((array)(Options::get('post_types') ?: []))[$slug]) && !isset(ContentModel::builtinTypes()[$slug])) {
            throw new ToolError("No custom post type “{$slug}”.");
        }
        if ($err = ContentModel::removeType($slug, !empty($a['delete_content']))) {
            throw new ToolError($err);
        }
        PageCache::clear();
        log_activity('mcp_post_type_deleted', $slug . (!empty($a['delete_content']) ? ' (with its items)' : ''));
        return ['deleted' => true, 'slug' => $slug, 'items_deleted' => !empty($a['delete_content'])];
    }

    public static function toolSaveTaxonomy(array $a): array
    {
        $original = isset($a['original_slug']) ? (string)$a['original_slug'] : null;
        $key = $original ?? (string)$a['slug'];
        $current = ContentModel::taxonomy($key);
        $stored = (array)(Options::get('taxonomies') ?: []);
        if ($original !== null && !$current) {
            throw new ToolError("There is no taxonomy “{$original}” to rename.");
        }
        if ($current && !isset(ContentModel::builtinTaxonomies()[$key]) && !isset($stored[$key])) {
            throw new ToolError("The taxonomy “{$key}” comes from a module and cannot be changed here.");
        }
        $in = array_intersect_key($a, array_flip(['slug', 'singular', 'plural', 'post_types', 'hierarchical', 'public', 'rewrite']));
        $warnings = [];
        if (isset($in['post_types']) && ($bad = array_diff($in['post_types'], array_keys(ContentModel::types())))) {
            $warnings[] = 'Ignored unknown post types: ' . implode(', ', $bad) . '.';
        }
        if ($current) {
            $in += $current;
            $original ??= $key;
        } else {
            $in += ['public' => true, 'rewrite' => (string)$a['slug']];
        }
        $def = ContentModel::cleanTaxonomyDef($in, $original);
        if (is_string($def)) {
            throw new ToolError($def);
        }
        ContentModel::saveTaxonomy($def, $original);
        PageCache::clear();
        log_activity('mcp_taxonomy_saved', $def['slug']);
        return ['saved' => true, 'created' => !$current, 'taxonomy' => $def] + ($warnings ? ['warnings' => $warnings] : []);
    }

    public static function toolDeleteTaxonomy(array $a): array
    {
        $slug = (string)$a['slug'];
        if (!ContentModel::taxonomy($slug) || !isset(((array)(Options::get('taxonomies') ?: []))[$slug]) && !isset(ContentModel::builtinTaxonomies()[$slug])) {
            throw new ToolError("No custom taxonomy “{$slug}”.");
        }
        if ($err = ContentModel::removeTaxonomy($slug)) {
            throw new ToolError($err);
        }
        PageCache::clear();
        log_activity('mcp_taxonomy_deleted', $slug);
        return ['deleted' => true, 'slug' => $slug];
    }

    public static function toolSaveFieldGroup(array $a): array
    {
        $stored = (array)(Options::get('field_groups') ?: []);
        $id = (string)($a['id'] ?? '');
        $current = $id !== '' ? ($stored[$id] ?? null) : null;
        if ($id !== '' && !$current) {
            throw new ToolError(isset(ContentModel::fieldGroups()[$id]) ? "The field group “{$id}” comes from a module and cannot be changed here." : "No field group with id “{$id}”.");
        }
        if (!$current && empty($a['fields'])) {
            throw new ToolError('Send the fields of the new group.');
        }
        $warnings = [];
        foreach (['post_types' => ContentModel::types(), 'taxonomies' => ContentModel::taxonomies()] as $k => $known) {
            if (isset($a[$k]) && ($bad = array_diff($a[$k], array_keys($known)))) {
                $warnings[] = "Ignored unknown $k: " . implode(', ', $bad) . '.';
            }
        }
        $data = [
            'id' => $current ? $id : '',
            'title' => $a['title'] ?? ($current['title'] ?? 'Fields'),
            'position' => $a['position'] ?? ($current['position'] ?? 'main'),
            'location' => ['post_types' => $a['post_types'] ?? ($current['location']['post_types'] ?? []), 'taxonomies' => $a['taxonomies'] ?? ($current['location']['taxonomies'] ?? [])],
            'fields' => $a['fields'] ?? ($current['fields'] ?? []),
        ];
        $group = ContentModel::cleanFieldGroup($data);
        if (isset($a['fields']) && count($group['fields']) < count($a['fields'])) {
            $warnings[] = 'Some fields were skipped: duplicate or empty names, or unknown types.';
        }
        // Two groups on the same type must not use the same field names.
        foreach (ContentModel::fieldGroups() as $gid => $g) {
            if ((string)$gid === $group['id'] || !array_intersect((array)($g['location']['post_types'] ?? []), $group['location']['post_types'])) {
                continue;
            }
            if ($dup = array_intersect(array_column((array)($g['fields'] ?? []), 'name'), array_column($group['fields'], 'name'))) {
                $warnings[] = 'Field names also used by the group “' . ($g['title'] ?? $gid) . '” on the same type: ' . implode(', ', $dup) . '.';
            }
        }
        ContentModel::saveFieldGroup($group);
        log_activity('mcp_field_group_saved', $group['title']);
        return ['saved' => true, 'created' => !$current, 'field_group' => $group] + ($warnings ? ['warnings' => $warnings] : []);
    }

    public static function toolDeleteFieldGroup(array $a): array
    {
        $id = (string)$a['id'];
        $stored = (array)(Options::get('field_groups') ?: []);
        if (!isset($stored[$id])) {
            throw new ToolError("No field group with id “{$id}” that can be deleted.");
        }
        ContentModel::deleteFieldGroup($id);
        log_activity('mcp_field_group_deleted', (string)($stored[$id]['title'] ?? $id));
        return ['deleted' => true, 'id' => $id];
    }

    // ------------------------------------------------------------------ terms

    private static function term(array $t): array
    {
        return ['id' => (int)$t['id'], 'taxonomy' => $t['taxonomy'], 'name' => $t['name'], 'slug' => $t['slug'], 'parent_id' => $t['parent_id'] ? (int)$t['parent_id'] : null,
            'description' => (string)($t['description'] ?? ''), 'count' => (int)($t['count'] ?? 0), 'fields' => ((array)($t['fields'] ?? [])) ?: new \stdClass(),
            'seo' => ((array)($t['seo'] ?? [])) ?: new \stdClass(), 'url' => Terms::link($t, true)];
    }

    private static function taxonomyOrFail(string $tax): array
    {
        $def = ContentModel::taxonomy($tax);
        if (!$def || (($def['public'] ?? true) === false && !Auth::can('manage_terms'))) {
            throw new ToolError("Unknown taxonomy “{$tax}”. Available: " . implode(', ', array_keys(ContentModel::taxonomies())) . '.');
        }
        return $def;
    }

    public static function toolListTerms(array $a): array
    {
        $tax = (string)$a['taxonomy'];
        self::taxonomyOrFail($tax);
        $q = trim((string)($a['search'] ?? ''));
        $all = array_values(array_filter(Terms::all($tax), static fn($t) => $q === '' || stripos($t['name'] . ' ' . $t['slug'], $q) !== false));
        return ['taxonomy' => $tax, 'total' => count($all), 'terms' => array_map([self::class, 'term'], array_slice($all, 0, (int)($a['limit'] ?? 100)))];
    }

    public static function toolSaveTerm(array $a): array
    {
        $tax = (string)$a['taxonomy'];
        self::taxonomyOrFail($tax);
        $current = null;
        if (isset($a['id'])) {
            $current = Terms::find((int)$a['id']);
            if (!$current || $current['taxonomy'] !== $tax) {
                throw new ToolError("No $tax term with id {$a['id']}.");
            }
        }
        $name = trim(strip_tags((string)($a['name'] ?? ($current['name'] ?? ''))));
        if ($name === '') {
            throw new ToolError('Give the term a name.');
        }
        $parent = array_key_exists('parent_id', $a) ? (int)$a['parent_id'] : (int)($current['parent_id'] ?? 0);
        if ($parent && (!($p = Terms::find($parent)) || $p['taxonomy'] !== $tax)) {
            throw new ToolError("Parent $parent is not a $tax term.");
        }
        $unfiltered = Auth::can('unfiltered_html');
        $desc = array_key_exists('description', $a) ? (string)$a['description'] : (string)($current['description'] ?? '');
        $defs = ContentModel::fieldsFor('term', $tax);
        $warnings = [];
        if (isset($a['fields']) && ($unknown = array_diff(array_keys($a['fields']), array_keys($defs)))) {
            $warnings[] = 'Ignored unknown fields: ' . implode(', ', $unknown) . '.';
        }
        $fields = (array)($current['fields'] ?? []);
        foreach (array_intersect_key((array)($a['fields'] ?? []), $defs) as $k => $v) {
            $fields[$k] = ContentModel::sanitizeValue($defs[$k], $v, $unfiltered);
        }
        $seo = (array)($current['seo'] ?? []);
        if (isset($a['seo'])) {
            $seo = array_intersect_key(Seo::cleanItemSeo($a['seo']), $a['seo']) + $seo;
        }
        $id = Terms::save($tax, ['name' => $name, 'slug' => (string)($a['slug'] ?? ($current['slug'] ?? '')), 'description' => $unfiltered ? $desc : Sanitizer::html($desc),
            'parent_id' => $parent, 'fields' => $fields, 'seo' => $seo], $current ? (int)$current['id'] : null);
        Terms::flush();
        log_activity('mcp_term_saved', "$tax:$name");
        return ['saved' => true, 'created' => !$current, 'term' => self::term((array)Terms::find($id))] + ($warnings ? ['warnings' => $warnings] : []);
    }

    public static function toolDeleteTerm(array $a): array
    {
        $t = Terms::find((int)$a['id']);
        if (!$t) {
            throw new ToolError("No term with id {$a['id']}.");
        }
        Terms::delete((int)$t['id']);
        PageCache::clear();
        log_activity('mcp_term_deleted', "{$t['taxonomy']}:{$t['name']}");
        return ['deleted' => true, 'id' => (int)$t['id'], 'name' => $t['name']];
    }

    // ------------------------------------------------------------------ on-page editing

    /** Editable elements of an annotated body: [{id, tag, text|src/alt, href}]. */
    private static function elements(string $body): array
    {
        [$doc, $root] = HtmlPages::fragment($body);
        $xp = new \DOMXPath($doc);
        $out = [];
        foreach ($xp->query('.//*[@data-se][not(ancestor::template)]', $root) ?: [] as $el) {
            /** @var \DOMElement $el */
            if (count($out) >= 600) {
                break;
            }
            $tag = strtolower($el->tagName);
            $row = ['id' => $el->getAttribute('data-se'), 'tag' => $tag];
            if ($tag === 'img') {
                $row['src'] = $el->getAttribute('src');
                $row['alt'] = $el->getAttribute('alt');
            } elseif (PageEditor::isIcon($el)) {
                $row['kind'] = 'icon';
            } else {
                $row['text'] = mb_substr(trim((string)preg_replace('/\s+/', ' ', $el->textContent)), 0, 160);
            }
            if ($tag === 'a' || $el->hasAttribute('href')) {
                $row['href'] = $el->getAttribute('href');
            }
            $out[] = $row;
        }
        return $out;
    }

    private static function loopsOut(array $loops): array
    {
        return array_map(static fn($l) => ['id' => $l['id'], 'dynamic' => $l['dynamic'], 'items' => array_map(static fn($it) => ['label' => $it['label'], 'ids' => $it['ids']], $l['items']),
            'fields' => $l['fields']], $loops);
    }

    public static function toolGetPageStructure(array $a): array
    {
        $post = Mcp::findPost((int)$a['id'], true);
        if (HtmlPages::active($post)) {
            $body = (string)(HtmlPages::data($post)['body'] ?? '');
            $kind = 'designed page';
        } else {
            $ann = PageEditor::annotateContent((string)$post['content']);
            if (!$ann) {
                return ['id' => (int)$post['id'], 'kind' => 'content', 'elements' => [], 'loops' => [],
                    'note' => 'This content cannot be edited part by part (empty, or its HTML cannot be mapped safely). Use update_content.'];
            }
            $body = (string)$ann['body'];
            $kind = 'content';
        }
        return ['id' => (int)$post['id'], 'title' => $post['title'], 'kind' => $kind, 'updated_at' => Mcp::iso($post['updated_at']),
            'url' => Posts::permalink($post, true), 'elements' => self::elements($body), 'loops' => self::loopsOut(PageEditor::loops($body)),
            'components' => Components::placements($body),
            'note' => 'Change parts with edit_page using these ids. Repeating groups (loops) can be bound to live content with loop_dynamic (sources: get_content_model).'];
    }

    public static function toolEditPage(array $a): array
    {
        $post = Mcp::findPost((int)$a['id'], true);
        if (!PageEditor::canEdit($post)) {
            throw new ToolError('The user of this key may not edit pages on the live site (capability frontend_edit).');
        }
        $before = Revisions::count((int)$post['id']);
        if ($err = PageEditor::apply($post, $a['ops'])) {
            throw new ToolError($err);
        }
        $now = Posts::find((int)$post['id']);
        log_activity('mcp_page_edited', "{$now['type']}:{$now['title']} (" . count($a['ops']) . ' change(s))');
        return ['saved' => true, 'id' => (int)$now['id'], 'url' => Posts::permalink($now, true), 'status' => $now['status'],
            'revision_saved' => Revisions::count((int)$now['id']) > $before, 'updated_at' => Mcp::iso($now['updated_at'])];
    }

    public static function toolImportPagesFromUrl(array $a): array
    {
        Mcp::requireCap('edit_posts', 'create content');
        if (!method_exists(SiteImport::class, 'fromUrls')) {
            throw new ToolError('Importing by address is not available in this version of Slate.');
        }
        $type = (string)($a['type'] ?? 'page');
        Mcp::type($type);
        @set_time_limit(400);
        [$ok, $folder] = SiteImport::fromUrls(array_slice($a['urls'], 0, SiteImport::URL_MAX_PAGES), !empty($a['follow_links']));
        if (!$ok) {
            throw new ToolError((string)$folder);
        }
        $res = SiteImport::import((string)$folder, ['status' => !empty($a['publish']) && Mcp::canPublish() ? 'publish' : 'draft', 'type' => $type,
            'design' => (string)($a['design'] ?? 'keep'), 'site_parts' => (array)($a['site_parts'] ?? [])]);
        if (!$res['ok']) {
            throw new ToolError((string)$res['error']);
        }
        log_activity('mcp_pages_imported', count($res['pages']) . ' page(s)');
        return ['imported' => count($res['pages']), 'pages' => array_map(static function ($p) {
            $post = Posts::find((int)$p['id']);
            return ['id' => (int)$p['id'], 'title' => $p['title'], 'status' => $post['status'] ?? 'draft', 'url' => $post ? Posts::permalink($post, true) : '', 'source' => $p['source'],
                'editable_parts' => (int)($p['report']['editable'] ?? 0), 'repeating_groups' => (int)($p['report']['loops'] ?? 0),
                'issues' => array_map(static fn($i) => ['level' => $i[0], 'message' => $i[1]], (array)($p['report']['issues'] ?? []))];
        }, $res['pages'])];
    }

    // ------------------------------------------------------------------ templates

    private static function templateOrFail(string $id): array
    {
        $t = Templates::find($id);
        if (!$t) {
            throw new ToolError("No template with id “{$id}” (list_templates).");
        }
        return $t;
    }

    /** Is kind/target something Slate can render? Returns an error message or null. */
    private static function badTarget(string $kind, string $target): ?string
    {
        $base = explode('__', $target, 2)[0];
        return match ($kind) {
            'single' => ContentModel::type($base) ? null : "Unknown post type “{$base}”.",
            'archive' => ContentModel::type($target) ? null : "Unknown post type “{$target}”.",
            'term' => ContentModel::taxonomy($target) ? null : "Unknown taxonomy “{$target}”.",
            'special' => isset(Templates::specials()[$target]) ? null : 'Special templates: ' . implode(', ', array_map(static fn($k) => '"' . $k . '"', array_keys(Templates::specials()))) . '.',
            'header', 'footer' => $target === 'site' || ContentModel::type($target) ? null : 'A header or footer applies to "site" (every page) or a post type.',
            default => 'Unknown kind.',
        };
    }

    private static function templateOut(array $t): array
    {
        $example = null;
        if (!empty($t['enabled'])) {
            $base = explode('__', (string)$t['target'], 2);
            if ($t['kind'] === 'single') {
                $p = isset($base[1]) ? Posts::findBySlug($base[0], $base[1]) : (Posts::query(['type' => $base[0], 'status' => 'publish', 'limit' => 1, 'count' => false])['items'][0] ?? null);
                $example = $p ? Posts::permalink($p, true) : null;
            } elseif ($t['kind'] === 'term' && ($term = Terms::all((string)$t['target'])[0] ?? null)) {
                $example = Terms::link($term, true);
            } elseif (in_array($t['kind'], Templates::PARTS, true)) {
                $example = Templates::exampleUrl($t);
            }
        }
        return ['id' => $t['id'], 'name' => $t['name'], 'kind' => $t['kind'], 'target' => $t['target'], 'applies_to' => Templates::label($t['kind'], $t['target']),
            'active' => !empty($t['enabled']), 'inside_theme' => !empty($t['wrap']), 'conditions' => Templates::conditions($t), 'shows_on' => Templates::summary($t),
            'versions' => count(Templates::versions((string)$t['id'])),
            'updated_at' => Mcp::iso($t['updated_at'] ?? null), 'example_url' => $example];
    }

    public static function toolSaveTemplate(array $a): array
    {
        $current = isset($a['id']) ? self::templateOrFail((string)$a['id']) : null;
        $kind = (string)($a['kind'] ?? ($current['kind'] ?? ''));
        $target = (string)($a['target'] ?? ($current['target'] ?? ''));
        if ($kind === '' || $target === '') {
            throw new ToolError('A new template needs kind and target (e.g. kind "single", target "service").');
        }
        if ($err = self::badTarget($kind, $target)) {
            throw new ToolError($err);
        }
        $warnings = [];
        $html = array_key_exists('html', $a) ? (string)$a['html'] : ($current ? (string)$current['html'] : Templates::starter($kind, $target));
        if (!Auth::can('unfiltered_html')) {
            $clean = HtmlPages::stripScripts($html);
            if ($clean !== $html) {
                $warnings[] = 'Scripts and event handlers were removed (this user may not use unfiltered HTML).';
            }
            $html = $clean;
        }
        $id = Templates::save([
            'id' => $current['id'] ?? '', 'name' => $a['name'] ?? ($current['name'] ?? ''), 'kind' => $kind, 'target' => $target, 'html' => $html,
            'css' => array_key_exists('css', $a) ? (string)$a['css'] : (string)($current['css'] ?? (array_key_exists('html', $a) ? '' : Templates::starterCss($kind))),
            'wrap' => array_key_exists('inside_theme', $a) ? (bool)$a['inside_theme'] : ($current ? !empty($current['wrap']) : true),
            'enabled' => array_key_exists('enabled', $a) ? (bool)$a['enabled'] : ($current ? !empty($current['enabled']) : false),
        ] + (array_key_exists('conditions', $a) ? ['conditions' => (array)$a['conditions']] : []));
        $t = (array)Templates::find($id);
        log_activity('mcp_template_saved', $t['name'] . (!empty($t['enabled']) ? ' (active)' : ''));
        return ['saved' => true, 'created' => !$current] + self::templateOut($t) + ($warnings ? ['warnings' => $warnings] : [])
            + (!$current && !array_key_exists('html', $a) ? ['note' => 'Started from Slate\'s starter template; read it with get_template and adapt it.'] : []);
    }

    public static function toolUndoTemplate(array $a): array
    {
        $t = self::templateOrFail((string)$a['id']);
        if (!Templates::undo((string)$t['id'])) {
            throw new ToolError('There is no earlier version of this template.');
        }
        log_activity('mcp_template_undo', (string)$t['name']);
        return ['restored' => true] + self::templateOut((array)Templates::find((string)$t['id']));
    }

    public static function toolDeleteTemplate(array $a): array
    {
        $t = self::templateOrFail((string)$a['id']);
        Templates::delete((string)$t['id']);
        log_activity('mcp_template_deleted', (string)$t['name']);
        return ['deleted' => true, 'id' => $t['id'], 'name' => $t['name']];
    }

    public static function toolGetTemplateStructure(array $a): array
    {
        $t = self::templateOrFail((string)$a['id']);
        $ann = PageEditor::annotateTemplate((string)$t['html']);
        if (!$ann) {
            return ['id' => $t['id'], 'elements' => [], 'loops' => [], 'note' => 'This template\'s HTML cannot be edited part by part. Use save_template.'];
        }
        return ['id' => $t['id'], 'name' => $t['name'], 'elements' => self::elements((string)$ann['html']), 'loops' => self::loopsOut((array)$ann['loops']),
            'note' => 'Parts showing template tags or inside list blocks are not listed: change those with save_template.'];
    }

    public static function toolEditTemplateParts(array $a): array
    {
        $t = self::templateOrFail((string)$a['id']);
        if ($err = PageEditor::applyTemplate($t, $a['ops'])) {
            throw new ToolError($err);
        }
        log_activity('mcp_template_edited', (string)$t['name']);
        return ['saved' => true] + self::templateOut((array)Templates::find((string)$t['id']));
    }

    // ------------------------------------------------------------------ design system

    public static function toolGetDesignSystem(array $a): array
    {
        $ds = DesignSystem::get();
        return [
            'colors' => array_map(static fn($c) => ['role' => SitePlan::colorRole($c) ?: null] + $c + ['css_variable' => "var(--color-{$c['id']})"], $ds['colors']),
            'fonts' => $ds['fonts'] + ['heading_variable' => 'var(--font-heading)', 'body_variable' => 'var(--font-body)', 'accent_variable' => 'var(--font-accent)'],
            'type' => $ds['type'], 'layout' => $ds['layout'], 'classes' => array_map(static fn($c) => $c + ['group' => DesignSystem::classGroup($c)], $ds['classes']),
            'vars' => array_map(static fn($v) => $v + ['css_variable' => "var(--{$v['name']})"], (array)($ds['vars'] ?? [])),
            'apply_elements' => !empty($ds['apply_elements']), 'responsive' => !empty($ds['responsive']),
            'self_hosted_fonts' => array_values(array_map([Fonts::class, 'describe'], Fonts::all())),
            'suggested_fonts' => array_merge(DesignSystem::FONTS, array_keys(DesignSystem::SYSTEM_FONTS)),
            'type_keys' => DesignSystem::TYPE_KEYS,
            'color_roles' => DesignSystem::COLOR_ROLES, 'class_groups' => DesignSystem::CLASS_GROUPS,
        ];
    }

    public static function toolUpdateDesignSystem(array $a): array
    {
        $ds = DesignSystem::get();
        $warnings = [];
        $byKey = static function (array $list, string $key): array {
            $out = [];
            foreach ($list as $row) {
                $out[(string)$row[$key]] = $row;
            }
            return $out;
        };
        $norm = static fn(string $id): string => preg_replace('/[^a-z0-9-]/', '', strtolower(str_replace([' ', '_'], '-', $id)));
        $colors = $byKey($ds['colors'], 'id');
        foreach ((array)($a['remove_colors'] ?? []) as $id) {
            unset($colors[$norm((string)$id)]);
        }
        foreach ((array)($a['colors'] ?? []) as $c) {
            $id = $norm((string)$c['id']);
            if ($id === '' || !DesignSystem::validColor(trim((string)$c['value']))) {
                $warnings[] = "Colour “{$c['id']}” skipped: use an id and a hex, rgb(a), hsl(a) value.";
                continue;
            }
            $colors[$id] = ['id' => $id, 'name' => (string)($c['name'] ?? ($colors[$id]['name'] ?? ucfirst($id))), 'value' => trim((string)$c['value']),
                'role' => (string)($c['role'] ?? ($colors[$id]['role'] ?? ''))];
        }
        $classes = $byKey($ds['classes'], 'name');
        foreach ((array)($a['remove_classes'] ?? []) as $n) {
            unset($classes[ltrim((string)$n, '.')]);
        }
        foreach ((array)($a['classes'] ?? []) as $c) {
            $name = ltrim((string)$c['name'], '.');
            if (preg_match('/[{}<>]/', (string)($c['css'] ?? '') . (string)($c['hover'] ?? '') . (string)($c['tablet'] ?? '') . (string)($c['mobile'] ?? ''))) {
                $warnings[] = "Class “{$name}”: write declarations only (no braces, selectors or tags); they were removed.";
            }
            $cls = ['name' => $name, 'css' => (string)($c['css'] ?? ($classes[$name]['css'] ?? ''))];
            foreach (['hover', 'tablet', 'mobile', 'group'] as $k) {
                $cls[$k] = (string)($c[$k] ?? ($classes[$name][$k] ?? ''));
            }
            $classes[$name] = $cls;
        }
        $vars = $byKey((array)($ds['vars'] ?? []), 'name');
        foreach ((array)($a['remove_vars'] ?? []) as $n) {
            unset($vars[ltrim((string)$n, '-')]);
        }
        foreach ((array)($a['vars'] ?? []) as $v) {
            $name = trim(ltrim((string)$v['name'], '-'));
            if (str_starts_with($name, 'color-')) {
                $warnings[] = "Variable “{$name}” skipped: colour variables come from colors.";
                continue;
            }
            $vars[$name] = ['name' => $name, 'value' => (string)$v['value']];
        }
        $type = $ds['type'];
        foreach ((array)($a['type'] ?? []) as $k => $entry) {
            $type[$k] = (array)$entry + (array)($type[$k] ?? []);
        }
        $fonts = $ds['fonts'];
        foreach (['heading', 'body', 'accent'] as $f) {
            if (isset($a['fonts'][$f])) {
                if ($f === 'accent' && trim((string)$a['fonts'][$f]) === '') {
                    $fonts[$f] = '';
                } elseif (DesignSystem::validFont((string)$a['fonts'][$f])) {
                    $fonts[$f] = (string)$a['fonts'][$f];
                } else {
                    $warnings[] = "Font “{$a['fonts'][$f]}” is not a valid font name; kept " . ($ds['fonts'][$f] !== '' ? $ds['fonts'][$f] : 'none') . '.';
                }
            }
        }
        if (isset($a['fonts']['google'])) {
            $fonts['google'] = (bool)$a['fonts']['google'];
        }
        $layout = (array)($a['layout'] ?? []) + $ds['layout'];
        if ((int)$layout['bp_mobile'] >= (int)$layout['bp_tablet']) {
            $warnings[] = 'layout.bp_mobile must be smaller than layout.bp_tablet; it was set just below it.';
        }
        DesignSystem::save([
            'colors' => array_values($colors), 'classes' => array_values($classes), 'vars' => array_values($vars), 'type' => $type, 'fonts' => $fonts,
            'layout' => $layout,
            'apply_elements' => $a['apply_elements'] ?? !empty($ds['apply_elements']), 'responsive' => $a['responsive'] ?? !empty($ds['responsive']),
            'admin_match' => !empty($ds['admin_match']),
        ]);
        log_activity('mcp_design_saved', implode(', ', array_keys(array_diff_key($a, ['confirm' => 1]))));
        return ['saved' => true] + self::toolGetDesignSystem([]) + ($warnings ? ['warnings' => $warnings] : []);
    }

    // ------------------------------------------------------------------ menus

    private static function menuItemsIn(array $items, array &$warnings, int $depth = 0): array
    {
        $out = [];
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $type = in_array($it['type'] ?? 'custom', ['custom', 'post', 'term'], true) ? (string)($it['type'] ?? 'custom') : 'custom';
            $oid = (int)($it['object_id'] ?? 0);
            if ($type === 'post' && (!($p = Posts::find($oid)) || $p['status'] === 'trash')) {
                $warnings[] = "Menu item “" . ($it['label'] ?? '') . "”: no content item $oid; skipped.";
                continue;
            }
            if ($type === 'term' && !Terms::find($oid)) {
                $warnings[] = "Menu item “" . ($it['label'] ?? '') . "”: no term $oid; skipped.";
                continue;
            }
            if ($type === 'custom' && ContentModel::cleanUrl((string)($it['url'] ?? '')) === '') {
                $warnings[] = "Menu item “" . ($it['label'] ?? '') . "”: give a URL (/path/, https://…, mailto:, tel:); skipped.";
                continue;
            }
            $out[] = ['label' => (string)($it['label'] ?? ''), 'type' => $type, 'url' => (string)($it['url'] ?? ''), 'object_id' => $oid,
                'target' => !empty($it['new_tab']), 'class' => (string)($it['class'] ?? ''), 'match' => (string)($it['match'] ?? ''),
                'children' => $depth < 3 ? self::menuItemsIn((array)($it['children'] ?? []), $warnings, $depth + 1) : []];
        }
        return $out;
    }

    private static function menuOut(array $m): array
    {
        $map = static function (array $items) use (&$map): array {
            return array_map(static fn($it) => array_filter(['label' => $it['label'], 'type' => $it['type'], 'url' => $it['url'],
                'object_id' => $it['type'] !== 'custom' ? (int)$it['object_id'] : null, 'new_tab' => !empty($it['target']), 'class' => ($it['class'] ?? '') ?: null, 'match' => ($it['match'] ?? '') ?: null,
                'children' => $it['children'] ? $map($it['children']) : null], static fn($v) => $v !== null), $items);
        };
        return ['id' => $m['id'], 'name' => $m['name'], 'location' => ($m['location'] ?? '') ?: null, 'items' => $map(Menus::resolve((array)$m['items']))];
    }

    public static function toolListMenus(array $a): array
    {
        $locations = (array)(Theme::meta()['menus'] ?? []);
        return ['menus' => array_values(array_map([self::class, 'menuOut'], Menus::all())),
            'locations' => array_map(static fn($k, $l) => ['location' => $k, 'label' => $l, 'menu_id' => Menus::byLocation((string)$k)['id'] ?? null], array_keys($locations), $locations)];
    }

    public static function toolSaveMenu(array $a): array
    {
        $all = Menus::all();
        $id = (string)($a['id'] ?? '');
        $current = $id !== '' ? ($all[$id] ?? null) : null;
        if ($id !== '' && !$current) {
            throw new ToolError("No menu with id “{$id}” (list_menus). Leave id out to create one.");
        }
        if (!$current && trim((string)($a['name'] ?? '')) === '') {
            throw new ToolError('Give the new menu a name.');
        }
        $locations = (array)(Theme::meta()['menus'] ?? []);
        $location = array_key_exists('location', $a) ? (string)($a['location'] ?? '') : (string)($current['location'] ?? '');
        if ($location !== '' && !isset($locations[$location])) {
            throw new ToolError("Unknown menu location “{$location}”. The theme has: " . (implode(', ', array_keys($locations)) ?: 'none') . '.');
        }
        $warnings = [];
        $id = $current ? $id : 'menu-' . bin2hex(random_bytes(3));
        $menu = ['id' => $id, 'name' => (string)($a['name'] ?? $current['name']), 'location' => $location,
            'items' => isset($a['items']) ? self::menuItemsIn($a['items'], $warnings) : (array)($current['items'] ?? [])];
        $moved = [];
        if ($location !== '') {
            foreach ($all as $k => $m) {
                if ($k !== $id && ($m['location'] ?? '') === $location) {
                    $all[$k]['location'] = '';
                    $moved[] = $m['name'];
                }
            }
        }
        $all[$id] = $menu;
        Menus::save(array_values($all));
        if ($moved) {
            $warnings[] = "The location “{$location}” was taken from: " . implode(', ', $moved) . '.';
        }
        log_activity('mcp_menu_saved', $menu['name'] . ($location !== '' ? " ($location)" : ''));
        return ['saved' => true, 'created' => !$current, 'menu' => self::menuOut(Menus::all()[$id])] + ($warnings ? ['warnings' => $warnings] : []);
    }

    public static function toolDeleteMenu(array $a): array
    {
        $all = Menus::all();
        $id = (string)$a['id'];
        if (!isset($all[$id])) {
            throw new ToolError("No menu with id “{$id}”.");
        }
        $name = $all[$id]['name'];
        unset($all[$id]);
        Menus::save(array_values($all));
        log_activity('mcp_menu_deleted', $name);
        return ['deleted' => true, 'id' => $id, 'name' => $name];
    }

    // ------------------------------------------------------------------ SEO

    public static function toolGetSeoSettings(array $a): array
    {
        $types = [];
        foreach (ContentModel::types() as $slug => $d) {
            if (($d['public'] ?? true) !== false) {
                $types[$slug] = Seo::typeDefaults($slug) + ['og_image' => StructuredData::typeImage($slug) ?: null,
                    'schema_missing' => StructuredData::missing(Seo::typeDefaults($slug)['schema'], StructuredData::map($slug, Seo::typeDefaults($slug)['schema']))];
            }
        }
        $taxes = [];
        foreach (ContentModel::taxonomies() as $slug => $d) {
            if (($d['public'] ?? true) !== false) {
                $taxes[$slug] = Seo::taxDefaults($slug) + ['archive_schema' => StructuredData::taxMode($slug)];
            }
        }
        return ['settings' => self::settingsRead('seo'), 'types' => $types, 'taxonomies' => $taxes, 'schema_types' => Seo::SCHEMA_TYPES,
            'title_variables' => ['%title%', '%site%', '%tagline%', '%sep%', '%year%', '%page%', '%category%'],
            'redirects' => count((array)(Options::get('redirects') ?: [])), 'sitemap_url' => url('sitemap.xml'),
            'instant_indexing' => ['indexnow' => Indexing::indexNowEnabled(), 'google' => Indexing::googleEnabled(),
                'note' => 'Keys and the Google service account are managed in the dashboard only.']];
    }

    public static function toolSetSeoDefaults(array $a): array
    {
        $type = (string)($a['type'] ?? '');
        $tax = (string)($a['taxonomy'] ?? '');
        if (($type === '') === ($tax === '')) {
            throw new ToolError('Send either type or taxonomy.');
        }
        $types = (array)(Options::get('seo_types') ?: []);
        $taxes = (array)(Options::get('seo_taxonomies') ?: []);
        $pick = array_intersect_key($a, array_flip(['title_template', 'description_template', 'robots', 'sitemap', 'schema']));
        if ($type !== '') {
            Mcp::type($type);
            unset($pick['description_template']);
            $types[$type] = $pick + Seo::typeDefaults($type);
        } else {
            self::taxonomyOrFail($tax);
            unset($pick['schema']);
            $taxes[$tax] = $pick + Seo::taxDefaults($tax);
        }
        Seo::saveTypeSettings($types, $taxes);
        if ($type !== '' && array_key_exists('og_image', $a)) {
            if ($a['og_image'] && !Media::find((int)$a['og_image'])) {
                throw new ToolError("No media item with id {$a['og_image']}.");
            }
            $images = (array)(Options::get('seo_og_type_images') ?: []);
            if ($a['og_image']) {
                $images[$type] = (int)$a['og_image'];
            } else {
                unset($images[$type]);
            }
            Options::set('seo_og_type_images', $images);
        }
        if ($tax !== '' && isset($a['archive_schema'])) {
            $modes = (array)(Options::get('seo_schema_tax') ?: []);
            $modes[$tax] = $a['archive_schema'];
            StructuredData::saveAdmin(['tax' => $modes]);
        }
        PageCache::clear();
        log_activity('mcp_seo_defaults_saved', $type !== '' ? "type:$type" : "taxonomy:$tax");
        return ['saved' => true] + ($type !== '' ? ['type' => $type, 'defaults' => Seo::typeDefaults($type) + ['og_image' => StructuredData::typeImage($type) ?: null]]
            : ['taxonomy' => $tax, 'defaults' => Seo::taxDefaults($tax) + ['archive_schema' => StructuredData::taxMode($tax)]]);
    }

    public static function toolGetSchemaMapping(array $a): array
    {
        $type = (string)$a['type'];
        Mcp::type($type);
        $schema = (string)($a['schema'] ?? Seo::typeDefaults($type)['schema']);
        $props = [];
        foreach (StructuredData::props($schema) as $path => $p) {
            $props[$path] = ['label' => $p['label'], 'kind' => $p['kind'], 'required' => $p['req']];
        }
        $sources = [];
        foreach (StructuredData::sources($type) as $group) {
            $sources += $group;
        }
        $map = StructuredData::mappable($schema) ? StructuredData::map($type, $schema) : [];
        return ['type' => $type, 'schema' => $schema, 'active_schema' => Seo::typeDefaults($type)['schema'], 'mappable' => StructuredData::mappable($schema),
            'properties' => $props ?: new \stdClass(), 'sources' => $sources, 'mapping' => $map ?: new \stdClass(),
            'saved' => StructuredData::savedMap($type, $schema) !== null, 'missing_required' => StructuredData::missing($schema, $map),
            'note' => 'Sources: @title @excerpt @description @content @image @url @published @modified @author @site, field:<name>, tax:<taxonomy>, or "=fixed text". '
                . 'Until a mapping is saved, the suggestions shown here are used.'];
    }

    public static function toolSetSchemaMapping(array $a): array
    {
        $type = (string)$a['type'];
        $def = Mcp::type($type);
        if (empty($def['public'])) {
            throw new ToolError("The type “{$type}” has no public pages.");
        }
        $schema = (string)$a['schema'];
        $warnings = [];
        $in = ['type' => $type, 'schema' => $schema, 'og_image' => StructuredData::typeImage($type), 'map' => [], 'fixed' => []];
        if (StructuredData::mappable($schema)) {
            $props = StructuredData::props($schema);
            $valid = [];
            foreach (StructuredData::sources($type) as $group) {
                $valid += $group;
            }
            $map = StructuredData::map($type, $schema);
            foreach ((array)($a['map'] ?? []) as $path => $src) {
                if (!isset($props[$path])) {
                    $warnings[] = "Unknown property “{$path}” for $schema (get_schema_mapping lists them).";
                    continue;
                }
                if ($src !== '' && !str_starts_with($src, '=') && !isset($valid[$src])) {
                    $warnings[] = "Unknown source “{$src}” for {$path}.";
                    continue;
                }
                $map[$path] = $src;
            }
            foreach ($map as $path => $src) {
                if (str_starts_with((string)$src, '=')) {
                    $in['map'][$path] = '=';
                    $in['fixed'][$path] = substr((string)$src, 1);
                } else {
                    $in['map'][$path] = (string)$src;
                }
            }
        } elseif (!empty($a['map'])) {
            $warnings[] = "$schema has no properties to map; only the schema type was set.";
        }
        StructuredData::saveAdmin($in);
        log_activity('mcp_schema_saved', "$type:$schema");
        $out = self::toolGetSchemaMapping(['type' => $type, 'schema' => $schema]);
        return ['saved' => true] + $out + ($warnings ? ['warnings' => $warnings] : []);
    }

    public static function toolListRedirects(array $a): array
    {
        $rows = array_values((array)(Options::get('redirects') ?: []));
        return ['redirects' => $rows, 'total' => count($rows)];
    }

    public static function toolAddRedirects(array $a): array
    {
        $new = Seo::cleanRedirects($a['redirects']);
        $skipped = count($a['redirects']) - count($new);
        $from = array_map(static fn($r) => strtolower('/' . trim($r['from'], '/')), $new);
        $rows = array_values(array_filter((array)(Options::get('redirects') ?: []), static fn($r) => !in_array(strtolower('/' . trim((string)$r['from'], '/')), $from, true)));
        foreach ($new as $r) {
            if ($r['regex'] && @preg_match('#^' . str_replace('#', '\#', $r['from']) . '$#', '') === false) {
                throw new ToolError("“{$r['from']}” is not a valid regular expression.");
            }
        }
        Seo::saveRedirects(array_merge($rows, $new));
        log_activity('mcp_redirects_added', (string)count($new));
        return ['added' => count($new), 'total' => count((array)Options::get('redirects'))] + ($skipped > 0 ? ['warnings' => ["$skipped rule(s) skipped: a target is needed unless the code is 410."]] : []);
    }

    public static function toolRemoveRedirects(array $a): array
    {
        $from = array_map(static fn($f) => strtolower('/' . trim((string)$f, '/')), $a['from']);
        $rows = (array)(Options::get('redirects') ?: []);
        $keep = array_values(array_filter($rows, static fn($r) => !in_array(strtolower('/' . trim((string)$r['from'], '/')), $from, true)));
        Seo::saveRedirects($keep);
        log_activity('mcp_redirects_removed', (string)(count($rows) - count($keep)));
        return ['removed' => count($rows) - count($keep), 'total' => count($keep)];
    }

    public static function toolReplaceOldAddress(array $a): array
    {
        $res = SiteAddress::fixOld((string)$a['old_url'], !empty($a['apply']));
        if (!$res['ok']) {
            throw new ToolError($res['error']);
        }
        unset($res['ok']);
        return $res + ['current' => SiteAddress::current(), 'applied' => !empty($a['apply'])];
    }

    public static function toolCreatePreviewLink(array $a): array
    {
        $post = Mcp::findPost((int)$a['id'], true);
        $type = ContentModel::type((string)$post['type']);
        if (!$type || empty($type['public'])) {
            throw new ToolError('Items of this type have no page on the website, so there is nothing to preview.');
        }
        $l = PreviewLinks::create((int)$post['id'], (int)($a['hours'] ?? PreviewLinks::HOURS));
        return ['url' => $l['url'], 'expires_at' => $l['expires_at'], 'link_id' => $l['id'], 'status' => $post['status'],
            'active_links' => count(PreviewLinks::all((int)$post['id']))];
    }

    public static function toolRevokePreviewLinks(array $a): array
    {
        $post = Mcp::findPost((int)$a['id'], true);
        if (empty($a['revoke'])) {
            return ['revoked' => 0, 'links' => PreviewLinks::listFor((int)$post['id'])];
        }
        $n = PreviewLinks::revoke((int)$post['id'], isset($a['link_id']) ? (string)$a['link_id'] : null);
        return ['revoked' => $n, 'links' => PreviewLinks::listFor((int)$post['id'])];
    }

    public static function toolTrashContent(array $a): array
    {
        $post = Mcp::findPost((int)$a['id'], true);
        $id = (int)$post['id'];
        if ($post['status'] === 'trash') {
            return ['trashed' => false, 'id' => $id, 'note' => 'Already in the trash.'];
        }
        if ((int)$post['author_id'] !== Auth::id() && !Auth::can('delete_others_posts')) {
            throw new ToolError('The user of this key may not delete content of other users.');
        }
        if (!in_array($post['status'], ['draft', 'pending'], true) && empty($a['any_status'])) {
            throw new ToolError("Item $id is {$post['status']}: only drafts and items pending review are trashed unless any_status is true. Ask the user first.");
        }
        if (in_array($id, [(int)Options::get('front_page_id'), (int)Options::get('posts_page_id')], true) && Options::get('front_page') === 'page') {
            throw new ToolError("Item $id is the homepage or the posts page; choose another one under Settings › Homepage first.");
        }
        Posts::delete($id);
        PreviewLinks::revoke($id);
        log_activity('mcp_content_trashed', "{$post['type']}:{$post['title']} ({$post['status']})");
        return ['trashed' => true, 'id' => $id, 'title' => (string)$post['title'], 'previous_status' => $post['status'],
            'restore' => 'In the dashboard: ' . Mcp::absAdmin('content/' . $post['type'] . '?view=trash') . ' → Restore (comes back as a draft).'];
    }

    public static function toolSaveFontFamily(array $a): array
    {
        $res = Fonts::save((string)$a['name'], (array)$a['faces'], (string)($a['fallback'] ?? 'sans-serif'));
        if (!$res['ok']) {
            throw new ToolError($res['error'] . (!empty($res['warnings']) ? ' ' . implode(' ', $res['warnings']) : ''));
        }
        $roles = array_values(array_intersect((array)($a['use_as'] ?? []), ['heading', 'body', 'accent']));
        if ($roles) {
            self::setFontRoles($res['family']['name'], $roles);
        }
        $ds = DesignSystem::get();
        return ['saved' => true, 'family' => $res['family'], 'fonts' => ['heading' => $ds['fonts']['heading'], 'body' => $ds['fonts']['body'], 'accent' => $ds['fonts']['accent'] ?? '']]
            + (!empty($res['warnings']) ? ['warnings' => $res['warnings']] : []);
    }

    public static function toolDeleteFontFamily(array $a): array
    {
        $f = Fonts::get((string)$a['name']) ?? throw new ToolError('No self-hosted family named “' . $a['name'] . '”.');
        if (empty($a['confirm'])) {
            throw new ToolError('Removing the family “' . $f['name'] . '” needs confirm:true. Ask the user first.');
        }
        Fonts::delete($f['name']);
        $ds = DesignSystem::get();
        $reset = array_keys(array_filter(['heading' => $ds['fonts']['heading'], 'body' => $ds['fonts']['body'], 'accent' => $ds['fonts']['accent'] ?? ''], static fn($n) => $n === $f['name']));
        if ($reset) {
            $d = DesignSystem::defaults()['fonts'];
            self::setFontRoles('', $reset, $d);
        }
        return ['deleted' => true, 'name' => $f['name'], 'roles_reset_to_default' => $reset];
    }

    /** Set heading/body/accent of the stored design system to a family (or to the defaults). */
    private static function setFontRoles(string $name, array $roles, array $defaults = []): void
    {
        $raw = Options::get('design_system');
        $raw = is_array($raw) ? $raw : DesignSystem::get();
        foreach ($roles as $r) {
            $raw['fonts'][$r] = $name !== '' ? $name : (string)($defaults[$r] ?? '');
        }
        Options::set('design_system', $raw);
        PageCache::clear();
    }

    public static function toolListBrokenLinks(array $a): array
    {
        $run = !empty($a['check']) ? LinkCheck::run(25) : null;
        $broken = LinkCheck::broken();
        $limit = max(1, min(500, (int)($a['limit'] ?? 100)));
        return ['summary' => LinkCheck::summary(), 'checked_now' => $run, 'broken' => array_map(static fn($b) => [
            'url' => $b['url'], 'problem' => $b['status'] ? 'HTTP ' . $b['status'] : ($b['error'] ?: 'no answer'), 'checked_at' => gmdate('c', $b['checked']),
            'last_ok_at' => $b['last_ok'] ? gmdate('c', (int)$b['last_ok']) : null, 'items' => $b['items']], array_slice($broken, 0, $limit)),
            'more' => max(0, count($broken) - $limit)];
    }

    public static function toolReplaceUrls(array $a): array
    {
        $res = UrlReplace::run((string)$a['from'], (string)$a['to'], !empty($a['apply']), isset($a['areas']) ? (array)$a['areas'] : null);
        if (!$res['ok']) {
            throw new ToolError($res['error']);
        }
        unset($res['ok']);
        return $res;
    }

    public static function toolResetRobotsOverrides(array $a): array
    {
        if (empty($a['apply'])) {
            return Seo::robotsOverrides(100) + ['applied' => false];
        }
        $n = Seo::resetRobots(isset($a['items']) ? (array)$a['items'] : null);
        return ['applied' => true, 'reset' => $n, 'remaining' => Seo::robotsOverrides(1)['total']];
    }

    public static function toolClearCustomSchema(array $a): array
    {
        if (empty($a['apply'])) {
            return Seo::customSchemaItems(100) + ['applied' => false];
        }
        $n = Seo::clearCustomSchema(isset($a['items']) ? (array)$a['items'] : null);
        return ['applied' => true, 'cleared' => $n, 'remaining' => Seo::customSchemaItems(1)['total']];
    }

    private const SITE_PARTS = ['header', 'footer', 'head', 'foot', 'body_class'];

    /** A Site Mirror part as editable text: markup, the class list, or the asset list as JSON (one item per entry). */
    private static function sitePartText(array $site, string $part): string
    {
        if ($part === 'head' || $part === 'foot') {
            return (string)json_encode(array_values((array)($site[$part] ?? [])), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        return (string)($site[$part] ?? '');
    }

    /** Text back into the stored value; asset lists must stay valid items. */
    private static function sitePartValue(string $part, string $text): mixed
    {
        if ($part !== 'head' && $part !== 'foot') {
            return $part === 'body_class' ? trim((string)preg_replace('/\s+/', ' ', $text)) : $text;
        }
        $list = json_decode($text, true);
        if (!is_array($list) || !array_is_list($list)) {
            throw new ToolError("The $part is no longer a valid JSON list after these edits. Nothing was changed.");
        }
        foreach ($list as $n => $item) {
            if (!is_array($item) || !in_array($item['t'] ?? '', ['css', 'style', 'js', 'inline'], true)) {
                throw new ToolError("Item " . ($n + 1) . " of the $part must be an object with t css, style, js or inline. Nothing was changed.");
            }
        }
        return $list;
    }

    public static function toolGetSiteParts(array $a): array
    {
        $part = in_array($a['part'] ?? '', self::SITE_PARTS, true) ? $a['part'] : 'header';
        $site = (array)(Options::get('wpm_site') ?: []);
        if (!$site || (in_array($part, ['header', 'footer'], true) && trim((string)($site[$part] ?? '')) === '')) {
            throw new ToolError("This site has no imported $part (it is drawn by the theme).");
        }
        $versions = (array)(Options::get('wpm_site_versions') ?: []);
        $out = ['part' => $part];
        if ($part === 'head' || $part === 'foot') {
            $out['items'] = array_map(static fn($it, $n) => ['n' => $n, 't' => $it['t'] ?? '', 'id' => $it['id'] ?? '', 'url' => $it['href'] ?? $it['src'] ?? '',
                'bytes' => strlen((string)($it['css'] ?? $it['js'] ?? ''))], array_values((array)($site[$part] ?? [])), array_keys(array_values((array)($site[$part] ?? []))));
            $out['json'] = self::sitePartText($site, $part);
        } else {
            $out['html'] = self::sitePartText($site, $part);
        }
        return $out + ['length' => strlen(self::sitePartText($site, $part)), 'earlier_versions' => count((array)($versions[$part] ?? []))];
    }

    public static function toolEditSitePart(array $a): array
    {
        $part = in_array($a['part'] ?? '', self::SITE_PARTS, true) ? $a['part'] : 'header';
        $site = (array)(Options::get('wpm_site') ?: []);
        $text = self::sitePartText($site, $part);
        if (!$site || (in_array($part, ['header', 'footer'], true) && trim($text) === '')) {
            throw new ToolError("This site has no imported $part (it is drawn by the theme).");
        }
        $versions = (array)(Options::get('wpm_site_versions') ?: []);
        $list = array_values((array)($versions[$part] ?? []));
        if (!empty($a['undo'])) {
            if (!$list) {
                throw new ToolError("No earlier version of the $part to put back.");
            }
            $site[$part] = self::sitePartValue($part, (string)array_pop($list));
            $versions[$part] = $list;
            Options::set('wpm_site', $site);
            Options::set('wpm_site_versions', $versions);
            PageCache::clear();
            return ['part' => $part, 'undone' => true, 'earlier_versions' => count($list)];
        }
        $new = $text;
        foreach ((array)($a['edits'] ?? []) as $i => $ed) {
            $old = (string)($ed['old_text'] ?? '');
            $n = $old === '' ? 0 : substr_count($new, $old);
            if ($n !== 1) {
                throw new ToolError('Edit ' . ($i + 1) . ': old_text occurs ' . $n . ' times in the ' . $part . '; it must occur exactly once. Nothing was changed.');
            }
            $new = str_replace($old, (string)($ed['new_text'] ?? ''), $new);
        }
        $value = self::sitePartValue($part, $new);
        if (!empty($a['remove'])) {
            if (!is_array($value)) {
                throw new ToolError('remove only applies to head and foot. Nothing was changed.');
            }
            $drop = array_map('strval', (array)$a['remove']);
            $found = [];
            $value = array_values(array_filter($value, static function ($it, $n) use ($drop, &$found) {
                $key = (string)($it['id'] ?? '') !== '' ? (string)$it['id'] : '#' . $n;
                if (in_array($key, $drop, true)) {
                    $found[] = $key;
                    return false;
                }
                return true;
            }, ARRAY_FILTER_USE_BOTH));
            if ($missing = array_diff($drop, $found)) {
                throw new ToolError('Not in the ' . $part . ': ' . implode(', ', $missing) . '. Nothing was changed.');
            }
        }
        if ($value === ($site[$part] ?? ($part === 'body_class' ? '' : []))) {
            return ['part' => $part, 'changed' => false];
        }
        $list[] = $text;
        $versions[$part] = array_slice($list, -20);
        $site[$part] = $value;
        Options::set('wpm_site_versions', $versions);
        Options::set('wpm_site', $site);
        PageCache::clear();
        return ['part' => $part, 'changed' => true, 'length' => strlen(self::sitePartText($site, $part)), 'earlier_versions' => count($versions[$part])];
    }

    /** Captured page assets without the given stylesheets (by path) and inline styles (by sourceURL id). */
    private static function stripPageAssets(array $f, array $sheets, array $styles): array
    {
        if (isset($f['_wpm_css']) && is_array($f['_wpm_css'])) {
            $f['_wpm_css'] = array_values(array_filter($f['_wpm_css'], static fn($h) => !in_array((string)parse_url((string)$h, PHP_URL_PATH), $sheets, true)));
        }
        if (isset($f['_wpm_style']) && is_string($f['_wpm_style']) && $styles) {
            $parts = preg_split('#(/\*\# sourceURL=([^*]+?) \*/)#', $f['_wpm_style'], -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$f['_wpm_style']];
            $out = '';
            for ($i = 0; $i < count($parts); $i += 3) {
                $css = $parts[$i];
                $id = isset($parts[$i + 2]) ? trim($parts[$i + 2]) : null;
                if ($id !== null && in_array($id, $styles, true)) {
                    continue; // this block and its sourceURL comment
                }
                $out .= $css . ($id !== null ? $parts[$i + 1] : '');
            }
            $f['_wpm_style'] = trim($out) === '' ? '' : $out;
        }
        return $f;
    }

    public static function toolCleanPageAssets(array $a): array
    {
        $sheets = array_values(array_filter(array_map(static fn($h) => (string)parse_url(trim((string)$h), PHP_URL_PATH), (array)($a['stylesheets'] ?? []))));
        $styles = array_values(array_filter(array_map(static fn($s) => trim((string)$s), (array)($a['styles'] ?? []))));
        if (!$sheets && !$styles) {
            throw new ToolError('Name stylesheets (addresses) or styles (ids) to remove.');
        }
        $apply = !empty($a['apply']);
        $needles = array_merge($sheets, array_map(static fn($s) => 'sourceURL=' . $s, $styles));
        $where = implode(' OR ', array_map(static fn($n) => "fields LIKE :n$n", array_keys($needles)));
        // Loose match in SQL ("/" may be stored as "\/" in the JSON column; "_" matches any character), exact check below.
        $params = [];
        foreach ($needles as $n => $needle) {
            $params["n$n"] = '%' . str_replace('/', '%', $needle) . '%';
        }
        $pages = 0;
        $ids = [];
        foreach (DB::all("SELECT id FROM {{posts}} WHERE $where", $params) as $r) {
            $ids[(int)$r['id']] = true;
        }
        foreach (array_keys($ids) as $id) {
            $row = DB::row('SELECT fields FROM {{posts}} WHERE id = :id', ['id' => $id]);
            $f = json_decode((string)($row['fields'] ?? ''), true);
            if (!is_array($f)) {
                continue;
            }
            $new = self::stripPageAssets($f, $sheets, $styles);
            if ($new !== $f) {
                $pages++;
                if ($apply) {
                    DB::query('UPDATE {{posts}} SET fields = :f WHERE id = :id', ['f' => json_encode($new, JSON_UNESCAPED_UNICODE), 'id' => $id]);
                }
            }
        }
        $listings = 0;
        foreach (glob(SLATE_CONTENT . '/wpm/archive/*.assets.html') ?: [] as $file) {
            $f = json_decode((string)file_get_contents($file), true);
            if (!is_array($f)) {
                continue;
            }
            $new = self::stripPageAssets($f, $sheets, $styles);
            if ($new !== $f) {
                $listings++;
                if ($apply) {
                    file_put_contents($file, json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                }
            }
        }
        if ($apply && ($pages || $listings)) {
            PageCache::clear();
        }
        return ['applied' => $apply, 'pages' => $pages, 'listings' => $listings];
    }

    public static function toolRequestIndexing(array $a): array
    {
        if (empty($a['ids']) && empty($a['urls'])) {
            throw new ToolError('Send ids of published items, or urls.');
        }
        $results = [];
        foreach ((array)($a['ids'] ?? []) as $id) {
            $post = Mcp::findPost((int)$id, true);
            if ($post['status'] !== 'publish') {
                $results[] = ['id' => (int)$id, 'ok' => false, 'message' => 'Only published items can be submitted.'];
                continue;
            }
            [$ok, $msg] = Indexing::request([Posts::permalink($post, true)], $post);
            $results[] = ['id' => (int)$id, 'ok' => $ok, 'message' => $msg];
        }
        if (!empty($a['urls'])) {
            Mcp::requireCap('manage_settings', 'submit addresses for indexing');
            $own = array_values(array_filter($a['urls'], [Indexing::class, 'ownUrl']));
            [$ok, $msg] = Indexing::request($own);
            $results[] = ['urls' => $own, 'ok' => $ok, 'message' => $msg . (count($own) < count($a['urls']) ? ' ' . (count($a['urls']) - count($own)) . ' address(es) skipped: not on this website.' : '')];
        }
        log_activity('mcp_index_requested', count($results) . ' request(s)');
        return ['results' => $results];
    }

    // ------------------------------------------------------------------ media

    public static function toolUpdateMedia(array $a): array
    {
        $m = self::mediaChange($a);
        log_activity('mcp_media_updated', basename((string)$m['path']));
        return ['updated' => true] + Mcp::media((array)Media::find((int)$m['id']), true);
    }

    public static function toolBulkMedia(array $a): array
    {
        $done = [];
        $errors = [];
        foreach ((array)$a['items'] as $i => $item) {
            try {
                $done[] = (int)self::mediaChange((array)$item)['id'];
            } catch (ToolError $e) {
                $errors[] = ['index' => $i, 'id' => (int)($item['id'] ?? 0), 'error' => $e->getMessage()];
            }
        }
        if ($done) {
            log_activity('mcp_media_bulk', count($done) . ' media items updated');
        }
        return ['updated' => $done, 'count' => count($done)] + ($errors ? ['errors' => $errors] : []);
    }

    /** One media change of update_media / bulk_media. @return array the item before the change */
    private static function mediaChange(array $a): array
    {
        $m = Media::find((int)$a['id']);
        if (!$m) {
            throw new ToolError("No media item with id {$a['id']}.");
        }
        if ((int)$m['uploaded_by'] !== Auth::id()) {
            Mcp::requireCap('manage_media', 'change media uploaded by others');
        }
        $data = array_intersect_key($a, array_flip(['alt', 'title', 'caption', 'filename', 'rights']));
        if (!$data) {
            throw new ToolError('Send alt, title, caption, rights or filename.');
        }
        if (isset($data['rights']['checked']) && $data['rights']['checked'] !== '' && !Media::validDate((string)$data['rights']['checked'])) {
            throw new ToolError('rights.checked must be a real date: YYYY-MM-DD.');
        }
        if ($err = Media::update((int)$m['id'], $data)) {
            throw new ToolError($err);
        }
        return $m;
    }

    // ------------------------------------------------------------------ settings

    /** Is this settings field exposed? */
    private static function fieldAllowed(array $f, string $tab, string $section): bool
    {
        $key = (string)($f['key'] ?? '');
        if ($key === '' || in_array($key, self::DENY_KEYS, true) || preg_match(self::SECRET_KEY, $key)) {
            return false;
        }
        if (!in_array($section, self::SETTINGS[$tab] ?? [], true)) {
            return false;
        }
        $type = (string)($f['type'] ?? 'text');
        return !in_array($type, ['secret', 'info', 'heading'], true) && ($type !== 'code' || in_array($key, ['seo_robots_txt', 'custom_css'], true));
    }

    /** Exposed fields: key => [tab, section, field]. */
    public static function settingsAllowed(): array
    {
        $out = [];
        foreach (Settings::tabs() as $tab => $t) {
            if (!isset(self::SETTINGS[$tab])) {
                continue;
            }
            foreach ($t['sections'] as $sk => $sec) {
                foreach ($sec['fields'] ?? [] as $f) {
                    if (self::fieldAllowed($f, $tab, $sk)) {
                        $out[$f['key']] = [$tab, $sk, $f];
                    }
                }
            }
        }
        return $out;
    }

    private static function canTab(string $tab): bool
    {
        return Auth::can(Settings::cap($tab)) || Auth::can('manage_settings');
    }

    private static function settingsRead(?string $only = null): array
    {
        $groups = [];
        foreach (self::settingsAllowed() as $key => [$tab, $section, $f]) {
            if (($only !== null && $tab !== $only) || !self::canTab($tab)) {
                continue;
            }
            $row = ['key' => $key, 'label' => (string)($f['label'] ?? $key), 'type' => (string)$f['type'], 'value' => Options::get($key, $f['default'] ?? null)];
            if (!empty($f['help'])) {
                $row['help'] = (string)$f['help'];
            }
            foreach (['min', 'max', 'pattern'] as $k) {
                if (isset($f[$k])) {
                    $row[$k] = $f[$k];
                }
            }
            if (isset($f['options'])) {
                $row['options'] = match (true) {
                    is_array($f['options']) => $f['options'],
                    $f['options'] === 'timezones' => 'An IANA time zone such as "Europe/Berlin" or "UTC".',
                    $f['options'] === 'pages' => 'The id of a published page (list_content type page).',
                    default => Settings::options($f['options']),
                };
            }
            $label = Settings::tabs()[$tab]['label'] . ' › ' . (Settings::tabs()[$tab]['sections'][$section]['label'] ?? $section);
            $groups[$tab][$label][] = $row;
        }
        return $groups;
    }

    public static function toolGetSettings(array $a): array
    {
        return ['settings' => self::settingsRead(isset($a['group']) ? (string)$a['group'] : null),
            'not_available' => 'Secrets and keys, security, email/SMTP, AI provider, REST API, webhooks, MCP, custom code, backups, scheduled tasks and updates are not exposed through MCP.'];
    }

    public static function toolUpdateSettings(array $a): array
    {
        $allowed = self::settingsAllowed();
        $values = $a['values'];
        if (!$values) {
            throw new ToolError('Send at least one setting in values.');
        }
        $sections = [];
        foreach ($values as $key => $v) {
            if (!isset($allowed[$key])) {
                throw new ToolError("“{$key}” cannot be changed through MCP (unknown, or a protected setting). Use keys from get_settings.");
            }
            [$tab, $section, $f] = $allowed[$key];
            if (!self::canTab($tab)) {
                throw new ToolError("The user of this key may not change “{$key}” (needs " . Settings::cap($tab) . ').');
            }
            if ($f['type'] === 'toggle' && !is_bool($v) && !in_array($v, [0, 1, '0', '1'], true)) {
                throw new ToolError("“{$key}” is a toggle: send true or false.");
            }
            if ($f['type'] !== 'checkboxes' && is_array($v)) {
                throw new ToolError("“{$key}” takes a single value.");
            }
            $sections["$tab/$section"][$key] = $v;
        }
        $errors = [];
        foreach ($sections as $ts => $changes) {
            [$tab, $section] = explode('/', $ts, 2);
            // The section is saved as a whole (like the dashboard form): start from the current values.
            $input = [];
            foreach (Settings::section($tab, $section)['fields'] ?? [] as $f) {
                if (!isset($f['key']) || $f['type'] === 'secret') {
                    continue;
                }
                $cur = array_key_exists($f['key'], $changes) ? $changes[$f['key']] : Options::get($f['key'], $f['default'] ?? null);
                $input[$f['key']] = match (true) {
                    $f['type'] === 'toggle' => (bool)$cur,
                    is_array($cur) => array_map('strval', $cur),
                    $cur === null => '',
                    default => (string)$cur,
                };
            }
            $errors = array_merge($errors, Settings::save($tab, $section, $input));
        }
        log_activity('mcp_settings_saved', implode(', ', array_keys($values)));
        $now = [];
        foreach (array_keys($values) as $key) {
            $now[$key] = Options::get($key);
        }
        return ['saved' => !$errors, 'values' => $now] + ($errors ? ['errors' => $errors] : []);
    }
}
