# Building Slate modules

A module is a folder in `modules/` that adds features to a Slate site: a shop, bookings, memberships, a directory,
an API, an integration… Anyone can write one, by hand or with the AI builder (Modules → Add new → Create with AI),
and share it as a zip, a GitHub repository or through a registry.

```
modules/my-shop/
  module.json        manifest (required)
  module.php         entry file, loaded on every request while active (required)
  src/               classes, autoloaded when declared in module.json
  views/ assets/     anything else the module needs
  migrations/        001-create-tables.php, 002-…  run once each, in order
  uninstall.php      removes the module's data when deleted with "Also delete its data"
```

## module.json

```json
{
  "name": "My Shop",
  "slug": "my-shop",
  "description": "Products, cart and checkout.",
  "version": "1.0.0",
  "author": "You",
  "homepage": "https://example.com",
  "requires": "0.6.0",
  "requires_php": "8.2",
  "depends": { "payments": ">=1.0" },
  "autoload": { "SlateModules\\MyShop\\": "src/" },
  "source": "https://github.com/you/slate-my-shop",
  "settings": "my-shop",
  "tags": ["ecommerce"],
  "data": { "tables": ["shop_orders"], "options": ["my_shop_*"] },
  "health": ["/cart"]
}
```

| Key | Meaning |
|---|---|
| `slug` | Folder name; lowercase letters, numbers, `-`, `_`. Defaults to the folder/repository name. |
| `requires` / `requires_php` | Minimum Slate / PHP version. |
| `depends` | Other modules needed (`{"slug": "constraint"}` or `["slug"]`). Constraints: `*`, `1.2.0`, `>=1.2`, `^1.0`, `~1.4`, `1.*`. They are activated automatically and cannot be deactivated while you need them. |
| `autoload` | PSR-4 map. Prefixes must start with `SlateModules\`. |
| `source` | Where updates come from: a zip URL, a GitHub repository or a folder in one (`…/tree/main/my-shop`). Filled in automatically when installed from a URL. |
| `settings` | Slug of a custom settings page (only if you do not use `Modules::settings()`). |
| `icon` | Icon shown in the sidebar and on the Modules screen (a name from `core/Slate/Icons.php`, e.g. `cart`). |
| `data` | What the module stores: `tables` (names without the prefix, as in `{{shop_orders}}`) and `options` (names, or a prefix ending in `*`, at least 3 characters before it). Snapshotted before every update and restored if the update fails. Without it, updates take a full database backup instead. |
| `health` | Public paths (`/cart`) that must still answer 200 after an update. |

## module.php

```php
<?php
declare(strict_types=1);

use Slate\Hooks;
use Slate\Modules;
use Slate\Router;

// Content filters & actions
Hooks::add('the_content', fn(string $html, array $post) => $html . '<p>Thanks for reading</p>');
Hooks::add('head', fn() => print '<meta name="x" content="y">');

// Public URLs (GET routes also answer HEAD)
Hooks::add('routes', function (Router $r): void {
    $r->get('/cart', fn() => print my_shop_cart_page());
    $r->post('/api/cart/{id:\d+}', function (string $id): void {
        \Slate\Csrf::check();                         // forms posted by your own pages
        json_response(['ok' => true, 'id' => (int)$id]);
    });
});

// Admin pages: label, slug (URL /admin/m/<slug>), render, capability, icon, section ("main" | "settings" | "hidden"), badge.
// They appear in the sidebar under Modules → <your module>. Build them with ListTable / AdminUi, see docs/admin-ui.md.
Modules::adminPage('Orders', 'my-shop-orders', function (): void {
    echo \Slate\AdminUi::header('Orders', 'Everything people bought.', 'cart');
}, 'manage_settings', 'cart');

// Settings: rendered by the standard settings screen (the module's Settings tab, /admin/m/my-shop/settings) and searchable.
Modules::settings([
    ['key' => 'my_shop_currency', 'type' => 'select', 'label' => 'Currency', 'default' => 'USD', 'options' => ['USD' => 'US dollar', 'EUR' => 'Euro']],
]);

// Lifecycle
Hooks::add('module_activated_my-shop', fn() => null);
Hooks::add('module_deactivated_my-shop', fn() => null);
Hooks::add('module_updated_my-shop', fn(string $from, string $to) => null);
```

### Hooks

| Hook | Kind | Arguments → return |
|---|---|---|
| `init` | action | after modules & theme load, before routing |
| `routes` | action | `Router $r`: register public URLs |
| `route_path` | filter | `string $path` → path Slate should resolve (map your URL scheme onto Slate's) |
| `admin_routes` | action | `Router $r`: extra admin URLs under `/admin/…` |
| `head`, `body_open`, `footer` | action | print into the page |
| `the_content` | filter | `string $html, array $post` → html |
| `html_output` | filter | full page HTML → html |
| `permalink`, `term_link` | filter | url of a post / term |
| `menu_item` | filter | `$item, ?$post, ?$term` → one resolved menu item (url, label, children) |
| `html_lang`, `html_dir` | filter | `<html lang>` / `dir` (themes print `<html <?= html_attrs() ?>>`) |
| `route_resolved` | action | `$kind, $vars`, the URL is resolved, nothing rendered yet: redirect or 404 here |
| `frontend_vars` | filter | `$vars, $kind` → variables passed to the theme/template |
| `listing_pages` | filter | `$pages, $kind, $vars` → number of pages of a listing (null = unknown); a page number past it answers 404. Set it when a module listing has its own page size |
| `sitemap_posts`, `sitemap_entry`, `sitemap_urlset` | filter | rows of a sitemap page; lines of one `<url>` entry (return `[]` to drop it); the opening `<urlset>` tag |
| `posts_query_args` | filter | change `Posts::query()` arguments (e.g. default filters) |
| `posts_query_sql` | filter | `[$where, $params, $joins], $args` → add SQL conditions/joins to every `Posts::query()` |
| `post_types`, `taxonomies` | filter | add content types and taxonomies in code |
| `field_groups` | filter | add custom-field groups in code |
| `post_before_save` | filter | post data before it is written |
| `post_saved`, `post_deleted`, `media_uploaded` | action | react to changes |
| `settings_tabs`, `settings_saved` | filter / action | add settings screens |
| `seo_title`, `seo_description`, `seo_robots`, `seo_head`, `seo_schema`, `seo_schema_node` | filter | SEO output |
| `seo_variables` | filter | `[token => [label, example]]`, `$kind` ('post'/'term'), `$object`, `$sub` (type or taxonomy): extra template variables, offered as insert buttons and filled in the previews; fill them on the page with `seo_title` / `seo_description` |
| `seo_panel_tabs` | filter | `[key => ['label' => …, 'render' => fn(): string]]`, `$kind`, `$object`: extra tabs in the SEO panel of posts and terms; their inputs are posted with the form |
| `seo_type_settings_extra` | filter | `''`, `$kind` (post/term), `$slug`, `$definition`: HTML added inside that type's row in SEO › Content types (inputs are posted with the screen; mark text fields `data-seo-insert` to receive the variable buttons) |
| `seo_types_saved` | action | `$types`, `$taxonomies`: after SEO › Content types is saved; read your own fields from `$_POST` |
| `template_special_pages` | filter | `[key => ['label', 'help', 'icon', 'starter', 'tags']]`: a page your module renders that sites can design as a Special template. Render it with `Templates::resolve('special', key)` and `Templates::renderPage($tpl, ['data' => […]])`; templates read `{{data.x}}`, `{{#each data.list}}…{{/each}}`, `{{#if data.x}}` |
| `url_changed` | action | `($oldPath, $newPath)`: a published post, page or term moved to a new address. Slate has already updated links in content, fields, SEO, menus, templates, components, popups and the imported header and footer, and added a 301; update links your module stores itself |
| `link_keeper_enabled` | filter | `true`, `$oldPath`, `$newPath`: return false to skip updating links for one move |
| `sitemap_term_urls` | filter | `[url]`, `$term`: the addresses of a term page in its taxonomy sitemap; add more when one term has several pages |
| `seo_breadcrumbs` | filter | `[['label','url'], …]`, `Seo::$ctx`: the breadcrumb trail (schema and visible breadcrumbs) of the current page |
| `tracking_prelude` | filter | `''`: HTML printed before every tracker in `<head>` (Google consent mode defaults, for example) |
| `tracking_consent_gate` | filter | `[]` → `['meta_pixel' => 'marketing', 'clarity' => 'analytics', 'adsense' => 'marketing']`: those trackers are printed as `<script type="text/plain" data-slate-consent="…">` (external ones keep their address in `data-src`) for a consent module to run once the visitor agrees |
| `term_saved` | action | `$id`, `$taxonomy`, `$data`: after a term is created or changed (dashboard and MCP) |
| `template_tag`, `template_lookup`, `template_block` | filter | add `{{tags}}`, conditions and `{{#blocks}}` to Templates |
| `template_block_args` | filter | `($schema, $name, $args)`: describe a `{{#block}}`'s settings so team members can change them on the page (List settings); return `['label' => …, 'args' => ['key' => ['label' => …, 'type' => select\|number\|toggle\|text\|date\|taxonomy\|post_type\|terms, 'options' => [value => label], 'taxonomy_arg' => 'taxonomy']]]` |
| `design_system_css` | filter | CSS variables of the design system |
| `modules_loaded` | action | every active module is loaded |
| `webhook_events` | filter | add events (then `Webhooks::dispatch('shop.order_paid', $data)`) |
| `page_cacheable` | filter | return `false` to keep the current response out of the page cache (or call `PageCache::skip()`) |
| `page_cache_kind` | filter | `'single'` or `'listing'`, mark pages that list other content as listings so "smart" purges refresh them |
| `cache_warm_paths` | filter | paths the background task re-warms after a purge |
| `cron_jobs` | filter | `['name' => ['every' => 3600, 'label' => '…', 'run' => fn() => …]]`: scheduled tasks |
| `api_routes` | action | `Router $r`: extra REST endpoints under `/api/v1/…` |
| `api_post`, `api_types` | filter | shape API output / choose exposed content types |
| `mail_send` | filter | `(null, $message)` → return `true`/`false` to deliver mail yourself (e.g. an email API) |
| `backup_paths` | filter | extra paths to include in files backups |
| `cli_commands` | filter | `['name' => ['Help text', fn(array $opts, string $arg, callable $out, callable $fail)]]`: add `php bin/slate <name>` commands |

### Listings with their own page count

Slate answers 404 for a page number past the last page of a listing (`/blog/page/99/`), counting pages from the
`result` the view gets (`Posts::query`). When a module shows more, or other, items than that query (a term archive that
also lists the items of its sub-terms, a listing with its own page size, items from another table), its pages go past
Slate's count and real pages would answer 404. Report the real number with `listing_pages`:

```php
Hooks::add('listing_pages', function (?int $pages, string $kind, array $vars): ?int {
    if ($kind === 'taxonomy' && ($vars['term']['taxonomy'] ?? '') === 'region') {
        $ids = array_merge([(int)$vars['term']['id']], MyModule::childTermIds((int)$vars['term']['id']));
        $total = Posts::query(['type' => 'person', 'term' => $ids, 'limit' => 1])['total'];
        return max(1, (int)ceil($total / MyModule::PER_PAGE));
    }
    return $pages; // null = unknown: no page number is refused
});
```

### Core APIs

```php
use Slate\{DB, Options, Posts, Terms, Media, ContentModel, Auth, Http, Ai, Csrf, Session, PageCache, Mailer, Revisions};

DB::exec("CREATE TABLE IF NOT EXISTS {{shop_orders}} (…)");   // {{name}} adds the table prefix
DB::all('SELECT * FROM {{posts}} WHERE type = :t', ['t' => 'product']);
DB::row(...); DB::val(...); DB::insert(...); DB::update(...); DB::transaction(fn() => ...);

Options::get('my_shop_settings', []);  Options::set('my_shop_settings', $v);
Posts::query(['type' => 'product', 'status' => 'publish', 'limit' => 12, 'page' => 1, 'orderby' => 'title', 'order' => 'asc',
    'fields' => ['color' => 'red', 'lang' => null]]);   // custom-field equality; null = not set
DB::jsonField('p.fields', 'color');   // SQL expression for a custom field (MySQL + SQLite)
Posts::find($id); Posts::findBySlug('product', 'blue-shirt'); Posts::save($data, $id);
Terms::all('category'); Media::url($mediaId, 'medium');
Auth::user(); Auth::can('edit_posts'); Http::json('POST', $url, $headers, $payload); Ai::complete($prompt);
Mailer::send('a@b.com', 'Subject', '<p>HTML</p>', ['reply_to' => 'c@d.com']);   // SMTP when configured
Revisions::snapshot($post, $newData);   // before Posts::save(), to make a change undoable
```

Rendering module pages: `Frontend::page($kind, $vars, ['theme-template'])` or `Frontend::content($kind, $html)` (inside the theme's header/footer). `Frontend::resolving()` is true while core matches the URL.

Helpers: `e()` (escape), `site_url()`, `admin_url()`, `url()`, `json_response()`, `redirect()`, `input()`, `csrf_field()`,
`slugify()`, `log_activity()`, `field()`, `permalink()`, `query()`, `menu()`, `image()`.

## Migrations

`migrations/001-orders.php` runs once on activation; files added in later versions run after an update. Each file either
runs its statements directly or returns a callable:

```php
<?php
use Slate\DB;
return function (): void {
    DB::exec("CREATE TABLE IF NOT EXISTS {{shop_orders}} (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, total DECIMAL(10,2) NOT NULL, created_at DATETIME NOT NULL)");
};
```

Write SQL that works on MySQL/MariaDB; when you need SQLite support too, check `DB::$driver` (`mysql` or `sqlite`).

## Updates

Modules installed from a registry or a URL (they have a `source`) update **automatically**: the scheduled task checks the
registries twice a day (every 12 hours) and installs new compatible versions one at a time (at most three per run).
Local modules (no `source`, made on the site or uploaded as a zip, or a git checkout) are never touched. Site owners can
switch automatic updates off, for the whole site or per module, under Modules › Sources or with the switch on a module's card.

Every update, automatic or manual (the **Update** / **Try again** buttons, `php bin/slate module:update <slug>`), runs the
same pipeline and records each step in an update log (Modules › Sources › Update log, files in
`content/backups/modules/logs/`):

1. **Preflight**: download; check the `sha256` when the registry publishes one; unpack to a staging folder; read the
   manifest; check `requires`, `requires_php`, `depends` and the constraints of modules that depend on this one; syntax
   check every PHP file (`php -l` when a PHP command line is available, otherwise PHP's parser); code scan. A version that
   adds a **high-risk capability** (shell commands, evaluated or obfuscated code) is held until someone approves it.
2. **Backup**: the module folder as a zip, and its data: the `data` tables and options, or the whole database when
   nothing is declared.
3. **Swap and migrate**: the folders are swapped by renaming; then, in a separate PHP process with a time limit (120 s,
   `'module_update_timeout'` in `config.php`), every active module is loaded and the module's new `migrations/*.php` and
   its `module_updated_<slug>` hook (`$from`, `$to`) run, then its `module_health_<slug>` filter.
4. **Verify**: the module loaded, the migration succeeded, no module was switched off, no new fatal error in the PHP
   error log, and the homepage, the dashboard, the module's admin pages and its `health` paths answer 200 (each compared
   with the same check before the update).
5. **On failure** the files, the data snapshot and the module's records (active state, migrations, version) are put back,
   and the report (step, message, file and line, log excerpt) appears on the module's card and on the dashboard with
   **Try again** and **Skip this version**. Administrators get an email. A failed version is not retried automatically;
   a newer one is. An update that stops responding (killed process, hang) is rolled back by the first request after
   10 minutes.
6. **On success** the new files are trusted by the security check and the page cache is cleared.

Make updates safe:

- Declare `data`, so a failed update restores exactly your tables and options (fast) instead of the whole database.
  Modules that also change core tables (posts, terms, users…) should leave `data` out, so the full backup covers those.
- Make migrations additive: add columns and options, do not drop or rename what the previous version reads, so a rollback
  of the code alone always works.
- Optional health check, run after the migration:

```php
// Return a message to fail the update (it is then undone), or pass $result on.
Hooks::add('module_health_my-shop', fn($result) => \Slate\Options::get('my_shop_schema') >= 3 ? $result : 'The orders table was not upgraded.');
```

## Safety rules Slate applies

- Every PHP file is syntax-checked before it is installed or activated; broken modules are refused.
- A module that crashes while loading is **switched off automatically** and the error is shown on the Modules page, so
  the site stays up. Create an empty file `content/safe-mode` to start without any module (e.g. over FTP).
- Before installing or activating, the Modules page lists what the code can do (shell commands, evaluated code,
  file writes, network calls, database tables…), so whoever installs it can decide.
- Updates back up the installed version and its data to `content/backups/modules/`, are verified, and are undone
  automatically if anything fails (see Updates above).
- PHP files inside `modules/` can never be opened directly from the web.
- Site owners can switch installing off entirely with `'modules_locked' => true` in `config.php`.

## Write modules that are good citizens

- Escape everything you print with `e()`; check `Auth::can()` in admin pages and `Csrf::check()` on POSTs.
- Use prepared statements (`DB::all($sql, $params)`), never string-built SQL with request data.
- Prefix options, tables, CSS classes and functions with your slug.
- Keep work out of `module.php`'s top level: register hooks there, do the work inside them.
- Never edit core files; everything is possible through hooks. Missing a hook? Open an issue.

## Sharing a module

- **Zip**: the zip must contain `module.json` at its root or in one top folder.
- **GitHub**: `https://github.com/you/repo`, or one folder of a repository holding several modules:
  `https://github.com/you/slate-modules/tree/main/my-shop`. Private repositories work with a token (Modules → Sources).
- **Registry**: publish a JSON file and add its URL under Modules → Sources:

```json
{
  "name": "My registry",
  "modules": [
    { "slug": "my-shop", "name": "My Shop", "description": "…", "version": "1.0.0", "requires": "0.6.0",
      "author": "You", "homepage": "https://…", "download": "https://github.com/you/slate-modules/tree/main/my-shop",
      "sha256": "optional checksum of the zip download", "tags": ["ecommerce"] }
  ]
}
```

- **Keep it on your server only**: a site-specific module needs no repository. It lives in `modules/<slug>/` on the
  site (included in your hosting backups), and **Download** on the Modules page (or `php bin/slate module:export <slug>`)
  packages it as a zip you can install on any other Slate site.

Command line: `php bin/slate module:list | module:make <slug> | module:install <url|zip> | module:activate <slug> |
module:deactivate <slug> | module:update <slug> [--approve] | module:check <slug> | module:export <slug> | module:delete <slug>`.

## Site pages modules link to

`privacy_url()` returns the address of the privacy policy page chosen under Settings › General › Homepage & reading
(empty when none is set). Templates use `{{site.privacy_url}}`. Link to it instead of a fixed path such as `/privacy-policy/`.
