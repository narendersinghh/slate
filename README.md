<p align="center"><img src="admin/assets/brand/logo.svg" alt="Slate" height="64"></p>

# Slate CMS

A fast, secure, SEO-first content management system, the flexibility of WordPress without the bloat.

- **Modern admin**: clean dashboard, command palette (⌘/Ctrl + K), dark mode, fully responsive.
- **AI first: Goraiya**: the built-in AI (✦ in the top bar) writes complete pages in your style and designs templates, as drafts. Works with Claude, OpenAI, Gemini or local models.
- **Import pages**: bring HTML/CSS/JS pages into Slate from a zip, a folder, the separate files of a page or a link (the page and every file it uses, optionally the pages it links to). Keep exactly the same design, use your site's styles for chosen parts only (typography, colours, buttons, links, images, spacing) or switch the page to your site's styles completely, per page; then edit any text, image, icon or slider by clicking on the live page.
- **Content model built in**: custom post types, taxonomies and custom fields (20 field types incl. repeater, gallery, relationship). No plugins needed.
- **SEO built in**: meta titles/descriptions with templates, live Google preview & on-page analysis, robots meta, *noindex the whole site*, canonical URLs, Open Graph/Twitter, JSON-LD schema graph (Organization, WebSite, Article, Breadcrumbs, FAQ…), XML sitemaps, virtual robots.txt, redirects (incl. regex & 410).
- **Integrations**: Google Tag Manager, GA4, Search Console, Bing, Yandex, Pinterest, Meta Pixel, Microsoft Clarity, LinkedIn Insight, AdSense, plus custom header/body/footer code.
- **Media**: library with automatic optimization **on by default**: WebP, 87% quality, longest edge 1600px, transparency preserved, SEO-friendly file names, editable alt/title/caption, rename files (links update automatically).
- **AI assistant**: presets for Anthropic Claude, OpenAI, OpenRouter, Google Gemini, Groq, Mistral, DeepSeek, Ollama or any OpenAI-compatible endpoint. Improve/shorten/expand/fix text, generate FAQs, drafts, SEO meta, excerpts and image alt text.
- **Frontend editing**: logged-in editors click *Edit on page* to change titles, content, text and image fields right on the live site.
- **Speed**: one query loads all settings + content model; custom fields live on the row (no meta joins); full-page static cache serves visitors with **zero** database queries; HTML minification; lazy images with width/height.
- **Security**: Argon2id passwords, login rate-limiting & lockout, TOTP two-factor auth, custom admin URL, CSRF protection on every write, strict session handling, security headers/HSTS, upload MIME validation & no-execute uploads folder, encrypted secrets (API keys, 2FA), HTML sanitizer for non-admin roles.
- **Logs**: activity log (who did what, by user and role, "3 min ago") and error log (server errors, code conflicts and visitors' JavaScript errors, grouped with counts); bulk resolve and download as a TXT report for a developer; retention settings.
- **Roles**: Administrator, Editor, Author, Contributor, Subscriber with granular capabilities.
- **Revisions**: compare any saved version with the current one and restore it.
- **Email**: SMTP or server mail for password resets, forms and modules; forgot-password by email.
- **Backups & migration**: database and files, scheduled with retention; restore any backup (database, files or both) from the dashboard with an automatic safety copy; move a complete site to another Slate install with a one-file migration package or a server-to-server transfer link (links, table prefix and encrypted settings handled).
- **Scheduled tasks**: server cron or visitor-triggered; modules add their own jobs.
- **REST API**: headless content API with per-user API keys (off by default).
- **Connect AI (MCP)**: built-in Model Context Protocol server, so Claude, ChatGPT, Cursor and any other agent can build the whole site with every Slate feature (design system, content model, templates, designed pages, menus, SEO, forms, media, backups) and extend it with new modules (reviewed by you first, unless you allow installing). Apps connect by pasting the address and signing in (OAuth); developer tools use a key. Off by default; *Connect AI* in the top bar sets it up. See [docs/mcp.md](docs/mcp.md).
- **Modules** · Slate’s name for plugins. The official [slate-modules](https://github.com/narendersinghh/slate-modules) are listed on every site with one-click install & activate. Install others from a zip, GitHub or registries, create one with AI, update with rollback; crashing modules switch themselves off.
- **Updates**: Slate looks for updates every 6 hours and shows a notice; nothing installs until you click *Update* (automatic backup and rollback). Two channels: *Release* (published GitHub releases) or *Beta* (every new commit). A copy installed with Git is disconnected from Git on its first update, so hosting auto-deploys never overwrite it.

## Brand

Logo files live in `admin/assets/brand/`: `logo.svg` (wordmark for light backgrounds), `logo-white.svg` (for dark backgrounds), `logo-mark.svg`, `logo-mark-light.svg` (for dark backgrounds) and `favicon.svg` (follows the browser's light or dark tabs).
Logo: two stacked slates, a dark one with chalk lines on an orange one. Colours: brand orange `#F26B2D` (scale `#FFF5EF` → `#5C2008`) and ink `#14171C`. Type: **Inter** for headings and UI text (self-hosted). The dashboard has three themes: Mixed (default), Light and Dark.

## Forms

Install the **Forms** module (**Modules → Available**, from [slate-modules](https://github.com/narendersinghh/slate-modules)), then **Content → Forms → Add new**: add one row per field, set the button text, messages and who gets
the email. Place it with the **☑ Form** button in any rich-text editor, a *Form* custom field, `{{form:contact}}` in Templates or
`[form slug="contact"]` anywhere in content. Entries land in **Submissions** (filter, mark read/spam, reply, export CSV).

## Templates

**Templates** in the sidebar lets you design every page type without touching theme files: single pages for each post
type, archives, taxonomy archives, 404 and search. Write HTML with simple tags, `{{title}}`, `{{{content}}}`,
`{{field:tagline}}`, `{{field:photo|image}}`, `{{#each field:faqs}}{{item:question}}{{/each}}`,
`{{#query type=product limit=6}}…{{/query}}`, `{{#posts}}…{{/posts}}`, plus optional CSS. “Reset to starter” builds a
template that already shows every custom field. Preview it, then switch it **Active**.

## Migrating a WordPress site

1. **Modules → Available** → install and activate **Site Migration** (it brings **Auto CPT Generator** along).
2. In WordPress: **Users → Profile → Application Passwords** → create one named “Slate”.
3. In Slate: **WordPress import** → enter the site URL, admin username and the application password → **Analyse site**.
4. Review what was detected, keep the options on (including *Mirror the design*) → **Start import**. Keep the tab open; it runs in resumable batches.
5. Check the site, then point the domain at Slate. Old URLs keep working (identical paths or 301 redirects).

Or over SSH, from the Slate folder, once the module is installed (prompts for the application password, never stored in shell history):

```bash
php bin/slate import:wordpress --url=https://example.com --user=your-wp-admin
```

Forms of the old site keep working: submissions appear under **Submissions**. Rebuild them under Content → Forms when convenient.
After the domain switch, theme assets that were never requested during testing can no longer be fetched from the old server, browse the main pages on the Slate URL before switching DNS so everything is cached locally.

## Requirements

- PHP **8.2+** with `pdo_mysql` or `pdo_sqlite`, `gd` (with WebP), `sodium`, `mbstring`, `curl`, `zip`, `fileinfo`
- MySQL 5.7+/MariaDB 10.3+ **or** SQLite 3 (zero-config)
- Apache with `mod_rewrite` (`.htaccess` included) or nginx (`nginx.conf.example` included)

## Install

1. Upload the files to your web root (or a sub-folder).
2. Make the root folder and `content/` writable by PHP.
3. Visit your site, the installer opens at `/install`. Choose MySQL or SQLite, create the admin account.
4. Sign in at `/admin` (you can change this URL under **Settings → Security**).

Local development:

```bash
php -S localhost:8000 dev-server.php
```

## Where things are

| Area | Location in admin |
|---|---|
| Content (posts, pages, your custom types) | Sidebar → Content |
| Post types / taxonomies / custom fields | Sidebar → Content model |
| Everything else (SEO, integrations, menus, media optimization, cache, security, AI, updates) | **Settings** → top tabs → left sections |

Settings tabs: **General** (identity, homepage, permalinks, locale, users) · **SEO** (titles, indexing, per-type defaults, sitemap, robots.txt, schema, social, redirects) · **Integrations** (Google, other services, custom code) · **Media** · **Appearance** (theme, menus) · **Performance** · **Security** · **Logs** (activity, errors, log settings) · **AI** · **System** (updates, maintenance, info).

## Project structure

```
index.php            Front controller
core/                Framework (Slate\* classes), helpers, template API
admin/               Dashboard: routes, JSON API, views, assets (vanilla JS/CSS, no build step)
themes/default/      Default theme (templates/, partials/, assets/, theme.json, functions.php)
modules/             Installed modules (not tracked in this repository)
docs/                Developer guides (docs/modules.md)
content/             Uploads, cache, backups, SQLite DB (never touched by updates)
```

## Theme API (cheat sheet)

```php
<?php partial('header'); ?>
<?= editable('title', 'h1') ?>              // editable on the live site
<?= editable('content') ?>
<?= e(field('client')) ?>                   // custom field
<?= image(field('hero'), ['class' => 'hero']) ?>
<?php foreach (query(['type' => 'project', 'limit' => 6]) as $p): ?>
  <a href="<?= e(permalink($p)) ?>"><?= e($p['title']) ?></a>
<?php endforeach; ?>
<?= menu('primary') ?>  <?= breadcrumbs() ?>  <?= paginate() ?>
```

Template hierarchy: `template-{name}` → `front-page` → `single-{type}-{slug}` → `single-{type}` / `page` → `single` → `index`; archives: `archive-{type}` → `archive`; taxonomies: `taxonomy-{tax}-{term}` → `taxonomy-{tax}` → `taxonomy` → `archive`. Also `home`, `search`, `404`, `maintenance`.

Always call `slate_head()`, `slate_body_open()` and `slate_footer()`, they output SEO tags, schema, analytics, custom code and the admin bar.

## Modules

Modules are Slate's plugins: everything site-specific (a shop, bookings, a directory, an integration) lives in one.
**Modules → Add new** installs a zip, a GitHub repository (or one folder of it) or any zip URL, creates a blank module, or
has the AI assistant write one for you to review. **Modules → Available** lists every module offered by your registries, JSON files anyone can publish (Modules → Sources). Updates are backed up and roll back on failure; a module that crashes is
switched off automatically so the site stays up.

```
modules/my-module/module.json   {"name":"My module","version":"1.0.0","requires":"0.6.0","depends":{"other":">=1.0"}}
modules/my-module/module.php
modules/my-module/migrations/001-tables.php   (optional, run once)
```

```php
use Slate\Hooks; use Slate\Modules; use Slate\Router;
Hooks::add('the_content', fn($html, $post) => $html . '<p>Thanks for reading</p>');
Hooks::add('routes', fn(Router $r) => $r->get('/hello', fn() => print 'Hello'));
Modules::adminPage('My module', 'my-module', fn() => print 'Hello from the dashboard');
Modules::settings([['key' => 'my_module_greeting', 'type' => 'text', 'label' => 'Greeting', 'default' => 'Hi']]);
```

Full guide, manifest, hooks, APIs, migrations, registries, CLI: **[docs/modules.md](docs/modules.md)**. Dashboard UI kit
(list tables, settings, page headers) so module screens match the core: **[docs/admin-ui.md](docs/admin-ui.md)**.

Official modules (Forms, Site Migration, Auto CPT Generator) live in **[slate-modules](https://github.com/narendersinghh/slate-modules)**,
which is also the default registry. Site-specific features belong in your own modules, kept on your server (no repository needed) or in a repository of your own, never in Slate itself.

## Releasing updates

The updater (Settings → System → Updates) reads **GitHub Releases** of `narendersinghh/slate` (configurable).

1. Bump `SLATE_VERSION` in `core/bootstrap.php` (and `SLATE_DB_VERSION` + a migration in `core/Slate/Schema.php` if the schema changes).
2. Update `CHANGELOG.md`, commit, tag and publish a release, e.g. `v0.2.0`.
3. Optionally attach a `slate.zip` asset; otherwise the source zipball is used.

Sites then see “Update available”. Updating backs up the current core to `content/backups/`, replaces `core/`, `admin/`, `themes/default/` and `index.php`, and never touches `config.php`, `content/`, `modules/` or other themes. Customise a copy of the default theme rather than editing it in place.

## Security notes

See **[docs/security.md](docs/security.md)** and **Settings → Security → Security check**. In short: separate admin domain
or custom admin URL, 2FA for every administrator, HTTPS + HSTS, a server cron for the daily file integrity check, SMTP for alerts.

## Roadmap

- AI site assistant that can search and edit any content via tool calls, with approval
- Loop/query blocks for frontend editing
- Revisions & autosave history, QR code for 2FA setup, multilingual content
