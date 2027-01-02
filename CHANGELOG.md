# Changelog

## Unreleased: SEO fixes from a full site check
- **Fix: the update notice could offer an older commit.** A saved check result is dropped as soon as the installed
  commit or version changes (a Git deploy, an update by hand), and Beta only offers a commit that GitHub reports as
  coming after the installed one, never an older or unrelated one. The check runs again within 10 minutes of such a
  change, otherwise every 6 hours as before.
- **/favicon.ico as a real file.** Some servers (LiteSpeed on shared hosting) answer a missing .ico themselves and never
  pass it to Slate. Saving the site icon now writes favicon.ico (48 × 48) to the site folder, and removes it again when
  the icon is cleared; a favicon.ico that Slate did not write is left alone. Sites with a saved icon get the file with
  this update. Slate still answers /favicon.ico where the server passes it on.
- **Docs:** docs/modules.md explains `listing_pages` for listings that count more than Slate's query, such as a term
  archive that also lists the items of its sub-terms.
- **Page numbers past the last page answer 404.** /blog/page/99/ was a normal, indexable copy of the blog; now posts
  pages, content type and term archives, the blog home and search stop at their last page, and a single item with
  /page/2/ is a 404 too. Module listings with their own page size report it with the `listing_pages` filter.
- **Sitemap dates for scheduled content.** lastmod is the later of the last edit and the moment an item went live, in
  the sitemap index and the sitemaps; category and tag sitemaps now have dates (the newest item of each term).
- **Picture sizes: 400, 800 and 1200.** Each picture gets smaller copies (Settings › Content & media › Picture sizes),
  optionally AVIF too, and srcset lists them with their real widths (a portrait's 400 copy is 267 wide, no longer
  claimed as 400w). Older pictures are brought up to date in the background. `{{image:800|sizes:50vw}}`,
  `{{field:photo|image:800|sizes:…}}` and `{{image_url:1200}}` pick a size.
- **Uploads never grow.** A WebP or AVIF within the size limit that would get bigger when saved again (drawings, logos)
  is kept as uploaded.
- **Breadcrumbs of blog posts** include the posts page: Home › Blog › post.
- **Page 2 and later have their own description** ("Page 2: …"), unless the description places %page% itself.
- **/favicon.ico** serves the site icon as a 48 × 48 PNG.
- **Module check:** JavaScript inside PHP strings (such as /re/.exec(text)) is no longer reported as shell commands.
- **Repeated slashes** (//us/) redirect to the single-slash address instead of showing the home page.
- **robots.txt no longer publishes a private dashboard address**; the default /admin/ line stays.
- **Fonts: Load early.** Any font file can be preloaded (Appearance › Fonts, or `preload` in save_font_family), so an
  italic word in a heading no longer makes the layout jump when its file arrives.
- **Private copyright record for media:** source, photographer, license, date checked and notes on each file, in the
  media library and through AI tools (list_media, update_media), never on pages, in feeds or the REST API, and deleted
  with the file. list_media also returns captions.
- **bulk_media** AI tool: change up to 200 media items in one call.
- **Structured data from patterns:** a fixed value may include sources, e.g.
  `https://www.wikidata.org/wiki/{field:wikidata_id}`, and several values separated by " | " (for sameAs); a value whose
  source is empty is left out.
- **Fonts loaded twice:** the design system audit warns when a Google font is also defined by the theme's own CSS.
- **Join style and script files** (Settings › Performance › HTML output, off by default): on designed pages and
  converted themes, the site's own stylesheets and scripts that follow each other load as one file each, in the same
  order, from content/joined (long browser cache; a changed file gives a new address). Files from other sites, tags
  with integrity or other attributes, and scripts that look for their own tag stay as they are; nothing is left out.

## Unreleased: dashboard redesign, three themes, Build with AI
- **New dashboard look.** Rounded white cards, pill buttons, round icon buttons, a calmer type scale with Inter headings
  and a profile card at the foot of the sidebar. Every screen, dialog, menu and module page uses the same parts, at
  every screen width.
- **Three themes: Mixed (default), Light and Dark.** Mixed keeps the sidebar and the key panels (first stat, AI section,
  bulk bar) dark on a light page. Choose one from the sun button in the top bar; the choice is kept per browser.
- **Build with AI.** One top-bar button lists every way to work with AI in Slate (Goraiya, connecting Claude, ChatGPT or
  Cursor over MCP, importing HTML pages, writing with AI in the editor) with what is ready and what needs setting up. The
  dashboard shows the same as a section; the AI box in the sidebar is gone.
- **Simpler dashboard.** Stat cards, Build with AI, then recent edits and activity beside site status, SEO health and a
  quick draft. "New page" sits next to "Write a post".
- **Every screen checked in all three themes and on phones.** Settings pages with their own panels (redirects, system
  info, backups, scheduled tasks, security check, webhooks, API and more) now sit in cards; info notes keep the card's
  rounded corners; module switches are orange like every other switch; content-model icons are soft round chips; the
  users list shows the avatar beside the name; code editors in settings use the full row; the save bar no longer shows
  as a band. Menus stand out in the dark theme, close with Escape and report their state to screen readers; the focus
  ring is easier to see; the bulk bar is light in the Light theme; quick edit opens in a smaller dialog.
- **Dark theme: the side panel stands apart** from the page with a lighter shade and an edge line, and a soft orange
  glow, with the fine grid from the sign-in screen, sits in the top corner of the page and the side panel.
- **Modules page, clearer.** Installed shows only installed modules, active ones first, with All / Active / Inactive /
  Updates filters that stay as chosen after switching a module on or off; modules not installed yet appear as one
  "ready to install" link instead of a second list. Available shows only modules that are not installed, with topic
  chips and search, and says when everything is already installed. Tabs show counts. A pending automatic update can be
  installed straight away with "Update now" on the module's card. Auto-update switches are orange.
- **Edit screens share one structure.** Every editor (users, terms, post types, taxonomies, custom fields, components,
  module details, revisions) has the same header: back button, section label, name and a one-line summary such as who
  uses it. Under it, the work area sits on the left and a side column on the right holds Save first, then settings,
  related links ("Where it is used") and a quiet Delete card at the end. Lists use the same page header with icon and
  description. Sections on every page keep an even gap, so cards no longer touch.
  - The component editor shows a live preview first, then the design, then the slots.
  - The user editor adds a summary (last sign-in, two-factor, content written per type, each linking to the list).
  - The module detail page lists the module's files and its details beside the code check.
- **Header and footer templates.** Templates has two new groups, Header and Footer. Make as many as you need, each with
  HTML, CSS, versions and undo, and a styled starter (brand, menu, dropdowns, phone layout). The one that fits a page
  replaces the theme's header or footer there, blog, search and 404 included; pages none fits keep the theme's own.
  Designed pages place them with `{{template:header}}` and `{{template:footer}}`, for example the footer inside the last
  section. `{{menu:primary}}`, `{{link:123}}`, `{{site.name}}` and `{{year}}` work inside them.
- **Display conditions for every template.** A template says where it shows: "Show on" rules and "Don't show on"
  exceptions.
  - Rules: entire site, front page, one item, pages under a parent, items in a category or tag, all items of a type, a
    listing, a taxonomy's archives, one term's archive, search results, 404, or an address (`/services/*` covers
    /services/ and everything under it).
  - Headers and footers take every rule. Item templates narrow their content type (for example only posts in "News", or
    every page except a few), category templates take terms, and every kind takes addresses.
  - When several templates in use fit a page, the most specific wins (one page before its type, the front page before
    the whole site), then the newest. A new template with the same conditions replaces the old one.
  - The Header and Footer tabs list each template with where it shows; other cards show a template's conditions under
    its name. Previews open on a page where the template shows.
  - AI tools: save_template takes `conditions` (`{"show": ["front", "children:12"], "hide": ["item:40"]}`);
    list_templates and get_template return them with a plain summary, and site_parts lists every header and footer in
    use.
- **Display conditions for popups.** A popup's "Where it shows" is now "Only where placed" or "Pages I choose", with
  the same Show on / Don't show on rules as templates (front page, items, pages under a parent, content types,
  categories, listings, search, 404, addresses such as `/offers/*`). Popups that showed on every page, on some content
  types or on some addresses keep working: their settings become the matching rules. Buttons and links that open a popup
  still work on every page. AI tools: save_popup takes `conditions` (show_on "conditions"); the older show_on values,
  types, paths and exclude_paths are still accepted and stored as conditions.
- **Menus mark the section you are in.** Besides `current` on the exact page, a menu item now gets `current-parent` when
  one of its sub-items is the current page, when the page is below its address, when it links to a parent page of the
  current one, or when the page is listed in its new "Also current on" setting (one address per line, `*` for the rest,
  e.g. `/website-design/` under Services). The default theme highlights it; save_menu takes it as `match`.
- **Links by id in AI-written pages.** The write_page instructions now ask for `{{link:123}}` for the site's own pages, so
  links keep working when a slug changes.
- **Side menu keeps the current page in view** when the menu is longer than the screen.
- **Phones.** The hidden menu no longer shades the left edge; tab rows scroll to the active tab and fade at the edges;
  the activity log, redirects and schema tables stack into cards; the Pages list keeps its dates; page headers, the
  permalink row, media search, security check, templates and modules fit the screen; top-bar menus stay on screen and
  the background no longer scrolls behind the open menu.
- **Page editor follows the dashboard theme** (dark when the dashboard is dark) instead of the device setting.
- **Search preview** in the editor keeps a space between a heading and the next paragraph.
- **Module pages** show a short description in the header and the full one once below; no duplicate Settings buttons.
- **"Match the site's design" also follows the heading font.** The dashboard takes the site's heading and body fonts
  (self-hosted families included) and its primary colour, in every theme.
- **Default theme no longer turns dark by itself.** It followed the visitor's device dark mode and only darkened the
  background, so headings in the site's own colours became unreadable. The site now always shows the colours set in
  Appearance › Design system. (The dashboard theme never affected the site.)
- **New logo: stacked slates.** A dark slate with chalk lines on an orange one. The front slate turns lighter on dark
  backgrounds (dark sidebar, dark theme, sign-in panel, dark browser tabs for the favicon) so it never disappears.

## Unreleased: share preview links, self-hosted fonts, trash_content, directory sites
- **Searchable lists: `{{#list}}`.** `{{#list type=listing per_page=24 filters=topic,region placeholder="Search listings"}}…{{else}}…{{/list}}`
  shows a search box, one row of chips per taxonomy with live counts (each row counts with the other filters and the search
  applied), the result count, the items and page numbers (`?q=…&topic=…&pg=2`). Plain links and a GET form, so it works
  without JavaScript and every state has its own address; it takes the same field and term filters as `{{#query}}`, sorts
  by title unless `orderby` is given and puts title matches first when searching. The search looks in titles, excerpts,
  content, custom fields and the names of each item's terms; every word must match.
- **Settings › General › Search.** "Words that mean the same" (one group per line: `plumber, plumbing, pipes`), "Common
  misspellings" (`plumbr = plumber`) and "Suggest a correction": when nothing matches, the closest word of the site's
  titles and term names is used ("plumer" › "plumber", a swapped letter pair counts as one edit) and the list says so. Also
  for AI through `update_settings` (`search_synonyms`, `search_misspellings`, `search_suggest`).
- **Broken links in URL fields.** A scheduled task checks the links in URL fields (also inside repeaters) of published items,
  25 each hour, each about once a week (HEAD, then GET when a server refuses HEAD; redirects followed with the same address
  checks as page import). A link is broken when it is gone (404, 410) or fails twice in a row. SEO › Broken links lists them
  with the items and fields that use them, and "Check now" checks 50 that are due; can be switched off there. AI tool
  `list_broken_links` (with `check: true` to check 25 first).
- **AI tool `bulk_content`.** Creates and updates up to 100 items in one call (an item with `id` is updated, one without is
  created), with the same fields as `create_content` / `update_content`. Each item reports its own result, so one bad item
  does not stop the others (unless `stop_on_error`); the call counts once against the rate limit.
- **`{{#query}}` takes `limit=all`** (up to 2000 items) and up to 500 otherwise, instead of stopping at 50.
- **`save_site_plan` names its step names** (plan, design_system, content_model, templates, pages, launch) and their states
  in the description and in the input schema.
- **Fix: true/false fields never matched `field=… value=1` on SQLite.** Toggle fields are stored as JSON booleans; `1`, `true`,
  `yes`, `on` and `0`, `false`, `no`, `off` now match them on SQLite and MySQL, and `op=ne` works too. Number fields compared
  with `value=3` now match on SQLite as well.
- **Fix: designed pages did not get the heading styles** (`h1, .h1 { font: var(--type-h1) }`, also body text and small) when
  "Apply these styles to body text and h1 to h6 automatically" is on (Appearance › Styles). They now get them inside
  `:where()`, so the page's own CSS still wins.
- **Fix: a term given by name created a duplicate** when an existing term had that name but another slug ("Farming and
  animals" with the slug `farming`). The editor and the AI tools now look for the exact name first, then the slug.
- **Share preview links.** A signed link that lets anyone without an account see a draft as visitors will
  (`?preview=ID&token=…`): no admin bar or editor (even when signed in), `noindex, nofollow` in the robots meta and
  `X-Robots-Tag`, `Cache-Control: no-store`, never stored in the page cache. Links last 24 hours by default (up to 30 days),
  are listed in the editor's new "Share preview" box (copy, revoke, new link for 24 h / 3 / 7 / 30 days) and stop working
  when revoked, expired, or when the item is trashed. AI tools: `get_content`, `create_content`, `update_content` and
  `write_page` return `share_preview` for unpublished public items; `create_preview_link` and `revoke_preview_links`.
- **Self-hosted fonts.** Appearance › Fonts uploads WOFF2 / WOFF files into families (weight per file, or a range such as
  `100 900` for a variable font; normal or italic; fallback stack) and makes a family the heading, body or accent font.
  The Styles font pickers list self-hosted families too. Slate prints the `@font-face` rules with `font-display: swap`,
  preloads the main file of the heading and body fonts and never requests these families from Google Fonts. Font files
  are accepted by the media library and the AI upload tools when their contents really are WOFF2 / WOFF, whatever the
  allowed-extensions setting says. AI tools: `save_font_family` (with `use_as`), `delete_font_family`; `get_design_system`
  lists `self_hosted_fonts`.
- **AI tool `trash_content`.** Moves an item to the trash (restorable from the dashboard's Trash view; nothing is deleted
  permanently). Drafts and pending items only unless `any_status: true`; never the homepage or the posts page; other
  people's items need `delete_others_posts`.
- **Fix: `write_page` removed every quoted stylesheet link** from the head (`href="https://…"` lost its quote to backtracking).
  https:// and root-relative links (stylesheets, preconnect, preload) are kept; http:// and relative links are removed.
- **Fix: `write_page` removed head scripts** (importmaps, animation libraries) for users allowed unfiltered HTML. The head now
  follows the same rule as the body, and everything removed from the head is listed in `warnings`.
- **Fix: automatic meta descriptions joined words** across headings, paragraphs and list items
  ("Welcome to SlateThis is…"); block tags now become spaces.
- **Fix: `plan_site` reported "pages" and "launch" as done on a new site.** Untouched starter pages and the starter menu no
  longer count; "launch" also lists site-wide noindex, the default tagline, a missing homepage description and a homepage
  still showing the starter text.

## 0.35.0: unused images, author boxes, reviewed date
- **Media › Unused images.** The media library opens on "All images"; the new "Unused images" tab (needs `manage_media`) lists
  images that nothing on the site uses. Checked: content items of every status (body, excerpt, featured and share image, custom
  fields with image, gallery, file and repeater sub-fields, `data-media-id` of designed pages), terms, user profiles, every
  setting and option (logo, site icon, default and per-type share images, templates, components, popups, menus, design system,
  Site Mirror parts, module settings), and text files of the active theme, active modules and `content/assets`. Modules can
  report their own usage with the filter `media_usage`. Old revisions and template undo history are not counted.
- **Select all, download, delete.** "Download … as ZIP" gives the stored files plus `manifest.csv` (id, file, title, alt,
  caption) to keep before deleting. "Delete selected / all unused" asks for confirmation, checks usage again at that moment
  (an image put into content meanwhile is kept) and writes each deleted file (`media_deleted_unused`) and a summary
  (`media_unused_cleanup`) to the activity log. AI tool `list_media` takes `kind: "unused"` (and `noalt`).
- **Author profiles.** Users › edit and Profile add a photo, job title, author page (any page, e.g. "About the author") and
  profile links, next to the bio and website. Saving a profile no longer drops other stored profile values.
- **Author template tags.** `{{author.name}}`, `{{author.bio}}` (`{{{author.bio}}}` keeps line breaks), `{{author.image}}`
  (`{{author.image:full}}`), `{{author.image_url}}`, `{{author.url}}` (author page, else website), `{{author.job_title}}`,
  `{{author.website}}`, with `{{#if author.bio}}` and the like; `author_info($post)` in PHP. Filter `author_info` lets a module
  change the author of an item.
- **Reviewed date.** The editor's Publish box has "Last reviewed" (stored as `seo.reviewed_at`, also settable over the AI tools).
  Templates show it with `{{reviewed}}` / `{{reviewed:F j, Y}}` and `{{#if reviewed}}`; `{{#if updated}}` is true when an item
  changed at least a day after it was published (for "Updated on" lines). Schema: `lastReviewed` on the WebPage.
- **Author schema.** The article author is a full Person: profile link, bio, photo, job title and `sameAs` links, also for
  mapped schema types whose author is the post author.
- AI tool `update_my_profile` sets the key's own author profile; `get_current_user` returns it.

## 0.34.0: table of contents, better article schema
- **Table of contents.** `{{{toc}}}` lists an item's h2 sections with links (nothing when it has fewer than 3; `{{{toc:4}}}`
  sets the minimum). `toc($post)` does the same in PHP.
- **Linkable sections.** Headings (h2, h3) in content get an id made from their text when they have none, so every
  section has its own address (`/post/#why-goals-fail`). Settings › Reading can turn it off (`content_heading_ids`).
- **Article schema.** Articles and blog posts add `articleSection` (first category), `keywords` (tags) and `wordCount`.
  SEO › Schema › "Author in article schema" chooses the post author or the organization (for editorial content).

## 0.33.0: pagination groups, links by id
- **Pagination in groups.** `{{{pagination}}}` (and `paginate()`) shows a group of page numbers, 5 by default (Settings ›
  Homepage & reading › Page numbers shown). Pages 1 to 4 show 1 to 5; reaching the last number of a group shows the next group
  (5 to 9, 9 to 13); an ellipsis links to the pages before or after. Previous and next are arrow icons with accessible labels.
  New options `base`, `args`, `anchor`, `class` and `window`, and the `pagination_args` filter, let modules use core pagination
  (keeping their filters in page links) instead of their own.
- **Links by id in templates.** `{{link:123}}` prints the address of content item 123, so template links follow slug changes.
- **Main image first.** `{{image:size|priority}}` and `image($id, ['priority' => true])` load the image above the fold first
  (no lazy loading, `fetchpriority="high"`). Alt text always comes from the media library.
- **Module pages can be noindex.** A module page that sets `Seo::$ctx['seo']['robots_index'] = 'noindex'` gets a noindex robots
  tag, without a module filter.
- **Error log: no more bot noise.** Browser errors whose stack trace names no script file (only `<anonymous>` frames, code that
  bots, scrapers and automation tools inject into pages, such as "self.x7k2… is not a function") are no longer logged.

## 0.32.0: clear leftover custom schema
- **Leftover schema from a previous site.** New AI tool `clear_custom_schema` lists content with its own custom JSON-LD (often a
  migrated SEO plugin's whole graph) and empties it on request. Custom schema nodes that reuse the `@id` of a node Slate already outputs
  (`#website`, `#organization`, `#webpage`) are now skipped, so Slate's own site name and organization are never contradicted.

## 0.31.0: clean pagination
- **Clean pagination everywhere.** New helpers `page_url($n, $base)` and `current_page()` give every listing one address per
  page (`/blog/`, `/blog/page/2/`); `{{{pagination}}}` uses them. `/…/page/1/` and `?e-page-<id>=N` (page-builder loops on
  imported sites) redirect permanently to the clean address.

## 0.30.0: clean_page_assets
- New AI tool `clean_page_assets`: removes captured stylesheets (by address) or inline styles (by id) from every Site Mirror page
  and listing in one go, e.g. WordPress block-library CSS or emoji styles left from the previous site. Counts first, applies on request.

## 0.29.0: bulk reads, request limit, colour utilities
- **Bulk reads for AI tools:** `get_content` takes `ids` (up to 100 items in one request) and `parts` (only fields, only SEO…),
  so bulk work over thousands of items needs a few dozen requests instead of thousands.
- AI request limit raised from 120 to 240 per minute per key (still adjustable with the `mcp_rate_limit` filter).
- Design system colour utilities are `.text-{colour}` / `.bg-{colour}` only; the WordPress-style aliases
  `.has-{colour}-color` / `.has-{colour}-background-color` are no longer printed on every page.

## 0.28.0: Site Mirror head editing
- **Site Mirror head, foot and body classes are editable** with the AI tools `get_site_parts` / `edit_site_part`
  (parts `head`, `foot`, `body_class`; `remove` drops head or foot items by id), with the same 20 versions and undo as the header and footer.
  For cleaning up what was captured from the previous site (unused styles and scripts).

## 0.27.0: busy database fallback, SEO fixes
- **Busy database no longer breaks pages.** A refused MySQL connection ("too many connections", a restarting socket) is
  retried up to 4 times with short waits. If it still fails, an anonymous visitor gets the last cached copy of the page
  (up to a week old) instead of an error. Only when there is none: a 503 page with a title, `Retry-After: 30`,
  `noindex` and `no-store`, so search engines treat it as temporary.
- **Breadcrumbs:** a content type whose address has a placeholder (`%nationality%/profile`) no longer adds a
  broken `/%nationality%/profile/` crumb. New filter `seo_breadcrumbs` lets modules adjust the trail.
- **Site Mirror:** WordPress `…-js-before/after` snippets run guarded, so a blocked jQuery or wp script no longer
  throws "jQuery is not defined".
- **Updates:** core folders are copied next to the live ones and swapped by renaming, so no request meets a missing file.
- **Posts page SEO:** the page chosen as posts page (e.g. /blog/) now uses its own SEO title and meta description.
- New filter `sitemap_term_urls`: a module can list several addresses for one term in the taxonomy sitemap.
- Page cache keeps outdated copies for a week as that fallback (a visit still replaces them; sweep removes older ones).

## 0.26.0: theme folder rename
- **Site Mirror theme folder renamed** from `themes/wp-mirror` to `themes/mirror` (its files are served from `/themes/mirror/`).
  Sites using it move over on their own after the update.

## 0.25.0: privacy page, term counts, update backups
- **Privacy policy page.** Settings › General › Homepage & reading › "Privacy policy page". Templates link to it with
  `{{site.privacy_url}}` and modules with `privacy_url()`; it is chosen by page, so the link follows a new address.
- **Fix: term counts.** A category's or term's number of items now updates when a post is published, scheduled, published
  on schedule or trashed, not only when its terms change. A daily job recounts everything, which also corrects counts
  that went stale before.
- **Fix:** Search and replace links made no safety backup before replacing (since 0.24.0).
- **Update backups.** Core and module backups made before updates: the 5 newest are kept, and each can be deleted (or all
  at once) under Settings › System › Updates and on a module's page.
- **Fix:** a module's previous versions (and data snapshots) were matched by name prefix, so "shop" also listed, pruned
  and could restore the backups of "shop-extras".

## 0.24.0: links follow address changes
- **Links follow address changes.** When a published page, post or term gets a new slug or parent, every link to its old address
  (content, custom fields, SEO, menus, templates, components, popups, imported header and footer, redirect targets) is updated,
  links to pages below it follow, and the old address redirects with a 301. Automatic redirects step aside when new content
  takes the old address. Settings › General › Permalinks › "Update links when an address changes" (on by default).
  New action `url_changed` for modules.
- **Fix:** Search and replace links (`replace_urls`) failed with an internal error on MySQL: one SQL placeholder was used
  several times, which native prepared statements reject.

## 0.23.0: hooks for cookie consent modules
- **Hooks for cookie consent modules.** `tracking_prelude` prints code before the trackers (Google consent mode defaults go
  there), and `tracking_consent_gate` holds the Meta pixel, Microsoft Clarity and AdSense until a consent module runs them.
  Nothing changes on sites without such a module.

## 0.22.0: module pages can use templates
- **Module pages can use templates.** A module can register its own special page (filter `template_special_pages`); it
  appears under Templates › Special pages and in `list_templates` (`special_pages`), and a template for it receives the
  module's values as `{{data.key}}`, `{{#each data.list}}` and `{{#if data.key}}`.

## 0.21.1
- SEO › Content types: the title preview in each row is plain text, not link blue.

## 0.21.0: simpler SEO › Content types with module extension points
- **SEO › Content types, redesigned.** A short explainer shows where a page's title comes from (the page's own SEO, then
  this screen, then the site default). Each content type and taxonomy is one row with its title preview and indexing
  state; open it to edit the templates next to a search-result preview, with character counts. Variable buttons insert
  into the field you selected. The sitemap switch no longer overlaps its label.
- Previews in the SEO panel and settings fill in `%sitename%`, `%sitedesc%` and `%page%` too.
- **Module extension points:** `seo_type_settings_extra` (add a section inside a row of SEO › Content types) and the
  `seo_types_saved` action (save it). Module fields marked `data-seo-insert` receive the variable buttons.
- Custom CSS can be read and changed by connected AI apps (`custom_css` in `get_settings` / `update_settings`), as announced in 0.20.0.

## 0.20.0: logo sizes, editable imported header and footer, Custom CSS, clearer SEO screens with module extension points
- **Logo size, and the logo in imported designs.** Settings › Site identity has *Logo height in the header* and *Logo
  height in the footer* (px; the width follows the image). Site Mirror (imported) headers and footers now show
  Settings › Logo in place of the old site's name: the first link to the homepage whose text is the site name, or that
  already holds an image, gets the logo, keeps its link and an accessible name. The default theme uses the header
  height too. New theme helper `site_logo('header'|'footer')`.
- **Clearer SEO panel and SEO › Content types.** The SEO panel shows the template a page falls back to, its preview fills
  in every variable with an example and uses the site's own separator, and variables are buttons that insert themselves
  where the cursor is. Term pages no longer show a card inside a card. SEO › Content types lists each type and taxonomy as
  a block with its templates, a live preview and the indexing options side by side.
- **SEO extension points for modules.** `seo_variables` (extra template variables, shown in panels and settings),
  `seo_panel_tabs` (extra tabs in the SEO panel of posts and terms) and the `term_saved` action.
- **Description template for taxonomies.** SEO › Content types › Taxonomies has a description template next to the title
  template (variables as in titles, plus %title%/%term%), used for term pages that have no description of their own;
  `set_seo_defaults` accepts `description_template`. Modules can add their own variables through the `seo_description` filter.
- **Edit the imported header and footer.** Template tags now work in the Site Mirror header and footer (`{{site.name}}`,
  `{{{component:NAME}}}`, `{{menu:primary}}` and tags from modules), and connected AI apps can read and change that
  markup with `get_site_parts` and `edit_site_part` (exact text replacements; the last 20 versions are kept and
  `undo` puts the previous one back; the page cache is cleared).
- **Settings › Appearance › Custom CSS.** CSS for this website only, printed last in `<head>` so it can adjust imported
  and theme styles. Tags are removed, so it holds CSS and nothing else; connected AI apps can read and change it with
  `get_settings` / `update_settings` (`custom_css`). Scripts and other HTML stay in Integrations › Custom code.
- Development happens on `main` only: end-to-end tests run on every push and pull request to `main`.
- Dependabot removed: it only proposed updates to the test tools, which are now updated by hand.
- **Links follow the website address automatically.** Slate remembers every address the site has had, and notices a
  change however it happens: in Settings › General › Website address, by editing `config.php`, or by restoring the
  site on another domain. Links to all earlier addresses, to the www or non-www form of the current one, and to copies
  of the site found in the content (a staging or migration copy: a host whose links mostly point at this site's own
  posts or uploads) are pointed to the current address in content, SEO data and schema, menus, settings and module
  data. This runs after every change and once a week (which also catches content imported from a copy), makes a
  database backup first and only when something will change, and is recorded in the activity log. Website address
  shows when it last ran, what it fixed and the earlier addresses, with a Check now button. Addresses escaped once or
  twice inside JSON are rewritten too; longer host names that merely start the same are left alone. Any other old
  address can still be fixed by hand there, or with the `replace_old_address` tool for connected AI apps.
- **Robots settings brought over from an old site no longer keep pages hidden.** SEO › Indexing now lists published
  content and terms whose own robots setting (noindex, nofollow, forced index) differs from the default for their type,
  with *Reset selected* and *Reset all* to put them back to the default. These items kept their own setting even with
  "Noindex the entire website" off; most came from Rank Math, Yoast and similar plugins via the migration. Also as the
  `reset_robots_overrides` tool for connected AI apps (lists first; apply resets all or the items given) and on the
  command line: `php bin/slate seo:robots [--reset]`.
- **Search & replace links** (Settings › General): change one address to another in content, custom fields, SEO data
  (canonical, schema) and menus, e.g. `/blog/` to `/articles/` or an old domain to the current one. Matches http and
  https, with or without www, links escaped inside JSON and root-relative links on this site; the rest of each link is
  kept, and `/blog` does not match `/blog-2`. Check shows how many items and which; replacing makes a database
  backup first and is recorded in the activity log. Also as the `replace_urls` tool and `php bin/slate urls:replace
  <from> <to> [--apply]`.
- **Renaming the site** (Site title) updates stored SEO titles, descriptions, social titles and schema of content and
  terms, and the site-wide SEO texts that still use the old name. Body text is left as written.
- Old post addresses redirect: a published post asked for by an older address format (`/post-name/` after posts moved
  to `/blog/post-name/`, date-based links from a previous site) now gets a 301 to its current address instead of a 404.
  One lookup, only on requests that would otherwise be a 404.
- **Logs** (Administration › Logs, three tabs):
  - *Activity logs*: every action with user, role (kept with the entry), action, details, IP and time shown as
    "3 min ago" / "4 hr ago" with the exact date beside it. Filter by user, role, action and period, search, sort,
    choose columns, export CSV, or tick rows (or all matching) and *Download as TXT*. Failed sign-ins, quick edits,
    bulk actions and duplicates are now recorded too. Replaces Settings › Security › Activity log (old address redirects).
  - *Error logs*: fatal errors, uncaught exceptions, warnings and code conflicts (redeclared functions/classes) on the
    server; failing scheduled tasks, modules, REST API and AI-app requests; and JavaScript errors and rejected promises
    in the browsers of visitors and team members (website and dashboard). The same error is one row with a counter,
    labelled with the code it came from (Slate core, a module or theme), source and area. Views Open / Resolved / All,
    filters, details page with stack trace, page, user and browser; bulk *Mark as resolved*, *Mark as open*,
    *Download as TXT* (a ready-to-send report for a developer) and *Delete*. Open errors show as a badge in the sidebar
    and in Site status. Modules can record their own problems with `log_error()`.
  - *Log settings*: how long activity and errors are kept (7 days to 5 years, or forever), and whether browser errors
    and PHP notices/deprecations are recorded. Old entries are removed by the daily clean-up.
  Uncaught exceptions now show a short "Something went wrong" page instead of a blank one; content/slate-error.log is
  still written. Database version 5 (adds the error log and a role column to the activity log).
- Relative times across the dashboard read "3 min ago", "4 hr ago", "2 days ago", "3 wk ago" instead of "3m ago" / a date.
- **Tag Manager and GA4 IDs** can be pasted as the whole snippet or in lower case: the ID (GTM-XXXX, G-XXXX) is taken
  from it instead of the save failing with *invalid format*. The tracking toggle explains that signed-in team members
  don't see the codes in View source.
- **Site-wide noindex is shown where it overrides**: the SEO panel of each item (Advanced) and SEO › Content types warn
  when the whole website is set to noindex, with a link to SEO › Indexing.
- **Website address can be changed in the dashboard** (Settings › General › Website address): add https or www, or
  move to another domain. *Check* confirms the new address already reaches this site (hosting, DNS, SSL) and counts the
  saved items that still use the old one; *Change address* makes a database backup, rewrites those links (content,
  revisions, menus, SEO, settings, module data; http and https, plain and JSON forms; other domains untouched), switches
  the address and can send every other address (old domain, www/non-www, http) to it with a 301. You are signed in on
  the new address automatically. CLI: `php bin/slate site:url <url> [--no-links] [--no-redirect]`.

## 0.19.0: Connect AI, restore and migrate from the dashboard, official modules out of the box, drip publishing
- **Drip publishing**: content lists have a new *Schedule* bulk action. Pick how many items go live right away, how many
  follow per day, the start date and time (site timezone) and the order (as listed, random, by title, oldest or newest
  first); the rest are scheduled, spread evenly over each day, and go live by themselves. Works on the selected rows or on
  every row that matches the current filters. Scheduled items show when they go live in the Date column.
- MCP `create_content` and `update_content` accept `publish_at` (site time such as "2026-12-24 09:00", or ISO 8601 with
  an offset) to schedule an item.
- Bulk actions in any list (`ListTable`) can ask for values with `fields` (text, number, date, date-time or a choice);
  modules get them as `bulk_fields[<action>][<name>]`.
- **Designed pages** (imported, written by AI or with their own HTML) no longer show their text in the visual editor:
  the edit screen offers *Edit on the page* (opens the live page with the on-page editor) and *Edit as code* (the whole
  page as one HTML document in a real code editor: syntax colours for HTML, CSS and JS, line numbers, *Wrap lines*,
  *Format*, find & replace, font size, full screen, Tab/Shift+Tab indenting, Ctrl/⌘+/ comments; saving re-reads the
  page, keeps the chosen design and a revision). Pages and items of any
  content type without their own design keep the visual editor.
- **Agents plan before they build** (MCP): new tools `plan_site` (what the site has and what is missing per step, the
  stored plan, design-system issues, and a plan template: palette roles, a type scale from base size × ratio with phone
  sizes, spacing and shadow scales, container and breakpoints, recommended global classes with ready-made CSS),
  `save_site_plan` (the agreed plan is kept for later sessions; steps track progress) and `audit_design_system`
  (colours without roles or with low contrast, broken type scale, duplicate and near-duplicate classes, hard-coded
  colours and fonts in classes, pages and templates, page CSS repeated across pages, a `.container` that ignores the
  Content width). The server instructions, the `build_site` prompt and `write_page` now lead in the order plan ›
  design system › content model › templates and reusable parts › pages, with pages built from global classes and
  variables. Colours can have a `role` and classes a `group` (optional, older data keeps working).
- **Appearance › Styles is easier**: colour roles with contrast badges and a live preview of the palette; a type-scale
  generator (base size + ratio fills h1–h6 and small) and Desktop / Tablet / Phone previews with the real fluid sizes;
  classes grouped (Buttons, Text, Layout, Cards, Utilities) with group filters, search by name or property, an
  *Add from library* list of common classes, Desktop / Tablet / Phone previews of a class (its tablet and mobile styles)
  and a note on `.container` with *Use the built-in rule*; variables grouped by kind with spacing-scale and shadow
  presets; a container diagram in Layout; a new **Check** tab. Previews, tabs and searches no longer mark the form as
  changed.
- Fix: saving Appearance › Styles from a tab opened earlier no longer reverts what was changed meanwhile elsewhere (an
  AI agent or another tab), such as the content width or a class: only what was changed on the screen is saved and a
  notice names settings changed in both places. An old built-in `.container` rule is never stored again.
- **Components: reusable sections and loop items** (Design › Components, MCP `list_components`, `get_component`,
  `save_component`, `undo_component`, `delete_component`): design a section or card once with `data-slot` parts, place
  it on designed pages (`<div data-component="cta-band">…</div>`) and in templates (`{{component:cta-band}}`), and every
  page follows a design change while keeping its own texts, links and images (still editable on the live page and with
  `edit_page`; `get_page_structure` lists the placements). Cards of repeating groups can be shared between pages: the
  group panel on the page (or the `loop_component` op) saves an item as a loop item component or uses a saved one.
  Scoped CSS, 20 versions with undo, a "where it is used" list and delete with confirmation.
- **Popups** (Marketing › Popups, MCP `list_popups`, `get_popup`, `save_popup`, `delete_popup`): modals, corner
  slide-ins, top/bottom bars and full-screen overlays, designed in HTML with the design system (template tags and
  `{{form:slug}}` work inside) or as rich text. Open one from any page with `data-popup="slug"` or a link to
  `#popup-slug`, place it with `{{popup:slug}}`, or show it automatically on all pages, some content types or some
  addresses after N seconds, on scroll or on exit intent, every view, once per visit or once every N days, with optional
  start and end dates. Accessible (dialog semantics, focus trap, Esc, focus returns, reduced motion, no layout shift);
  the markup and a small script are only added to pages that use a popup. Preview unsaved changes, duplicate, switch
  on/off, delete.
- **Content width is exact**: `.container` now makes the content exactly `layout.container` wide (e.g. 1200px) and adds
  the gutter outside it. Before, the 24px side padding was taken out of the width, so content was 48px narrower than
  the setting. Saved sites still using the built-in rule are corrected automatically; edited `.container` rules are
  left as they are. The default theme's page width follows the same rule.
- **Upload local files over MCP**: agents are no longer limited to public URLs. `create_media_upload` returns a
  one-time upload link (single use, 15 minutes, `curl -F "file=@photo.jpg" LINK`, multipart or raw body) and
  `upload_media` takes a file inline as base64 (up to 8 MB) for apps without a terminal. Both run as the key's user and
  use the same pipeline as every upload (type and size checks, SEO name, WebP, resize, thumbnail, alt text);
  `upload_media_from_url` now shares that code.
- **Responsive design system** (Appearance › Styles and `update_design_system`): the site width stays
  `layout.container` (default 1200px); new `layout.gutter` (side padding of `.container`, default 24) and
  `layout.gutter_mobile` (16), `layout.section_space_mobile` (56), and breakpoints `layout.bp_tablet` (1024) and
  `layout.bp_mobile` (640, always kept below tablet). New CSS variables `--gutter`, `--gutter-mobile`,
  `--section-space-mobile`, `--bp-tablet`, `--bp-mobile`; below the mobile breakpoint `--gutter` and `--section-space`
  switch to the phone values. The built-in `.container` class now uses `var(--gutter)` (saved sites keep their own
  `.container` until edited). Global classes can have **Tablet** and **Mobile** styles, printed in
  `@media (max-width: …)` blocks after the base rules. Sites saved earlier never get more section space on phones
  than on desktop.
- **Accent font**: an optional third font (`fonts.accent`, e.g. Instrument Serif) as `var(--font-accent)`, falling
  back to the heading font. Google Fonts now load weights 300-800 with italics (single-weight families such as
  Instrument Serif, Bebas Neue and DM Serif Display load regular + italic).
- **AI**, one page for everything AI (sidebar › Tools › AI, or *Connect AI* in the top bar): *Connect AI apps* (turn on,
  pick Claude, ChatGPT, Claude Code, Cursor, VS Code or any app, follow 2-3 steps; one-click buttons for Cursor and
  VS Code; example requests; connected apps; modules awaiting review; options), *Goraiya assistant* and *Brand voice*.
  The AI section and the MCP section are gone from Settings (old addresses redirect).
- **Profile page**: two columns (account and API keys, security beside), no sticky card that hid the Save button while
  scrolling, readable 2FA setup key, tidy API key list. Settings rows stack on phones again; the search box no longer wraps.
- **Sign in from AI apps (OAuth 2.1)**: Claude.ai, ChatGPT and other apps connect with just the address
  `/api/mcp`; you sign in and approve, the app gets its own revocable key. PKCE, dynamic client registration and the
  standard discovery documents, as the MCP spec asks.
- **Agents extend Slate with modules**: new MCP tools `get_module_guide`, `list_available_modules`, `get_module_source`,
  `create_module`, `install_module`, `set_module_active`, plus the prompt `create_module` and the resource
  `slate://guide/modules`. By default modules written by agents wait as drafts for your review; you can allow
  installing. Updates are backed up and undone automatically when they fail.
- **Backups over MCP**: `create_backup` and `list_backups`, so agents save a restore point before big changes.
- **Updates only when you click Update**, with a notice in the dashboard (top of every screen, sidebar and
  dashboard) as soon as one is found (checked every 6 hours, Scheduled tasks). Choose the channel under Settings ›
  System › Updates: *Release* (published GitHub releases) or *Beta* (every new commit on a branch, default main; notes
  list the commits since the installed one). Sites installed with Git (e.g. a hosting panel clone) can now use the
  updater too: the first update moves `.git` into `content/backups/`, so no host auto-deploy can overwrite the site.
  `bin/` and the `wp-mirror` theme are now updated as well.
- Fix: a module installed and activated in the same request (Install & activate) no longer reports “Module not found”.
- **Restore any backup from the dashboard** (Settings → System → Backups & migration): database only, files only or
  both. A safety backup of the current site is made first, so every restore can be undone from the same list.
  Backups are grouped by time, can carry a label and be uploaded from your computer.
- **Migrate a whole site between Slate installs**: *Migration package* makes one file with the database and files;
  *Transfer link* gives a secret 24-hour link the new site downloads it from (server to server, no size limit from
  uploads). Links are rewritten to the new address, a different table prefix is handled, and encrypted settings
  (API keys, two-factor) keep working. CLI: `backup:create --package`, `backup:link`, `backup:import <file|url> --restore`,
  `backup:restore <set> [--files|--all]`.
- **Official Slate modules listed automatically**: the Modules screen shows the modules of
  [slate-modules](https://github.com/narendersinghh/slate-modules) on a new site, with one-click *Install & activate*.
  The official registry is always included (switch off with `'modules_official' => false` in config.php) and a copy
  ships with Slate, so the list shows even when GitHub cannot be reached.

## 0.18.0: edit everything on the page, Goraiya everywhere, safer and more automatic
- **Templates editable on the page**: the fixed texts, buttons and images of a template can be changed right on
  the page. Page-specific designs (Home, Leaders) say "This page's design"; shared templates show how many pages a
  change affects first. Every template keeps its last 20 versions with Undo. Live lists keep working.
- **Goraiya everywhere**: a redesigned drawer (status, starting cards, formatted replies, result cards, Copy and Try
  again). In the editor and on the page: select text or a section and Goraiya improves, shortens, changes the tone,
  revamps or deletes it, always with a preview. The old AI box is gone. New Goraiya icon.
- **On-page editor**: design pass over every panel (spacing, grouping, sizes, phones); text toolbar no longer hides
  behind the save bar.
- **Import pages**: several files for one page (HTML, CSS, JS) linked automatically, import from a link (with the
  page's styles, fonts, images and linked pages), and a choice per page: keep the original design or use the site's
  styles (switchable later).
- **SEO and Appearance have their own sections**, and module settings live with each module (tabs at the top).
- **Styles editor**: colour cards, custom CSS variables, typography with live samples, global classes with live
  preview, snippets and hover styles, layout sliders.
- **SEO**: structured data per content type with field mapping, item lists on taxonomy pages, instant indexing
  (Google Indexing API and IndexNow, automatic and on request, also in bulk), descriptions without shortcodes.
- **Templates screen and editor**: one card per page type; editor with live preview of unsaved code, tag palette,
  line numbers, Ctrl/Cmd S.
- **Content model** screens rebuilt: clear lists, simpler type and taxonomy editors, field group builder with
  drag and drop and preview. Field names never change when a label is renamed.
- **Modules**: one card design with on/off switches; modules update automatically (checked twice a day) with
  backup, migration, verification and automatic undo, and a clear report with Try again when an update fails.
- **MCP**: AI agents can build a complete site (content model, templates, design system, designed pages, menus,
  SEO, media, settings, forms); sensitive features are excluded.
- Forms 2.1 and Site Migration 2.0 (separate modules): visual form builder and a much more complete WordPress import.
- Fixes: saving an existing item in the dashboard posted to a wrong address; the dashboard editor writes paragraphs;
  one scrollbar in the editor; AI HTML is cleaned before it is shown or inserted.

## 0.17.0: edit every page, easier settings and menus
- **Edit on the page now works on every page**, not only imported and AI-made ones: content shown by a Template or the
  theme, the item's title, custom fields and featured image, and term pages (name and term fields). Stored content is
  changed only where you edited (every other byte stays the same); parts that come from loops, modules or templates
  show a hint instead. Visitors get exactly the same HTML as before.
- **Import report**: after an import each page lists what needs attention (files missing from the upload, links to the
  old domain, forms that post elsewhere, images without alt text, files loaded from other servers) and how many parts
  are editable. Built in, no AI needed; "Improve with Goraiya" can fix the rest.
- **New menu builder**: search pages, posts, any content type or terms by title (works with thousands of items), tick
  several and add them at once, add custom links, drag and drop to reorder and to nest (up to three levels), with
  buttons for keyboard users. Each item opens to rename it, change its link or open it in a new tab.
- **Settings on small screens**: no more sideways scrolling or overlapping text; code samples and wide tables scroll
  inside their box, button rows wrap, the save bar is a solid bar that no longer floats over fields.
- Updates page says "Up to date" instead of showing an older release as the latest.
- Arrow characters replaced with proper icons on buttons and links; paths in help texts use "Settings › AI".
- Fix: the Goraiya button lost its colour on hover.

## 0.16.0: AI first, import, edit on the page
- **The visual builder (GrapesJS) is removed.** Slate is AI first instead.
- **Goraiya** (the sparrow, top bar, Ctrl/⌘ J): a chat drawer that builds the site with you. It writes complete pages
  in the site's style, designs templates for content types, changes designed pages and connects their lists to live
  content. Everything is a draft until a person publishes. Quick provider setup right in the drawer; works with Claude,
  OpenAI, Gemini, local models and more.
- **Import pages**: upload a .zip, a folder or files (HTML, CSS, JS, images, fonts). Each page becomes a Slate page with
  exactly the same design: assets stored in uploads, links between pages pointed at their new addresses, original titles
  and descriptions kept, optional homepage. Slate's own styles stay out of these pages.
- **Edit on the page**: on imported and AI-made pages, team members click any element:
  texts (inline editing, heading level, bold/italic/underline/strike, links, colour, size, alignment, reset to the
  site's styles, AI rewrite), images (replace from upload or library, alt text with AI suggestion, size, aspect ratio,
  fit, focus point), icons (class or SVG), and repeating groups such as card lists and sliders (reorder, duplicate,
  delete, or make them dynamic: posts of any type or terms of a taxonomy, with field mapping, and back to static).
  One revision per save, conflict check, phone-friendly panels.
- Templates: new `{{#terms taxonomy=… limit=… orderby=…}}` block.
- MCP: `write_page` (complete HTML document, click-to-edit) replaces `design_page`.
- Dashboard: "Build your site with Goraiya" start card until AI is connected and the first pages exist.
- Fix: curly quotes after a closing word (e.g. “Greatest Canadian”) came out as opening quotes since 0.14.0.

## 0.15.0: AI-first building
- **Design with AI** in the visual builder: describe a whole page, add a section, or select an element and say what
  to change. The result is ordinary, editable builder content in your design system (colours, fonts, classes),
  class-based CSS, images as placeholders for the media library, scripts removed, one undo step, never auto-published.
- **MCP server** (`/api/mcp`, off by default, Settings → Integrations → AI agents): Claude, ChatGPT or any MCP client
  can read the site, create and update content (drafts by default, revision first), design pages as editable builder
  designs, import media from public URLs (SSRF-guarded), search, and restore revisions. Scoped API keys, rate limit,
  Origin checks, everything logged. See docs/mcp.md.
- **Templates in the visual builder**: "Design visually" adds template blocks (title, content, image, fields, terms,
  item lists, pagination); loops and conditions become locked code blocks saved back verbatim; the original code is kept
  and "Back to code editor" restores it exactly. Visitors still go through the same template engine.
- Locked template-code blocks in page designs too; stored content leaves template logic out (search, excerpts, meta).
- The builder parses CSS itself, so values with CSS variables in shorthands (`background: var(--color-primary)`) are
  kept exactly (the browser parser dropped them).
- AI requests to Claude use `claude-opus-5-5` with an effort level and server-side refusal fallbacks; no temperature.
- Tests: a fake AI provider (`bin/mock-ai`) lets the builder's AI features run in CI without keys.

## 0.14.1: Builder safeguards
- Converting an item to a visual design saves a revision first and remembers the original content; "Use classic
  editor" restores it exactly (the design is kept for later).
- Content with template logic asks for confirmation before converting.
- The canvas shows a locked preview of the site's real header and footer (never saved into the page).
- A drop the builder does not take can no longer make the browser navigate.

## 0.14.0: Visual page builder
- **Visual builder** (GrapesJS 0.23.8, vendored, BSD-3): drag and drop, full style manager, desktop/tablet/mobile
  breakpoints, layers, undo/redo, HTML/CSS code view, saved reusable blocks, section starters (hero, features, CTA,
  testimonial, FAQ, image grid) and dynamic blocks (title, excerpt, form, latest posts) rendered by Slate.
  Your design-system colours and fonts come first and CSS variables work everywhere; images come from the media
  library. Styles are always class-based (no element ids), and visitors get plain HTML + CSS: no builder scripts,
  page-cached like any page. Inside the site header/footer or on a blank page. Saves create revisions.
- Optional at three levels: per item (classic editor or visual design, switch any time without losing either),
  per content type and site-wide (Settings → Content & media → Visual builder). The builder's files load only on
  the builder screen.
- Updates: `package.json` pins GrapesJS, `npm run vendor` copies it into `admin/assets/vendor/`; Dependabot proposes
  new versions after a 14-day cooldown, a Playwright test drags, styles, undoes, saves, reloads and checks the
  visitor page (screenshots kept as artifacts); patch versions merge into develop automatically when green, others
  wait for a person. Nothing is released to live automatically.
- Dashboard: stats first, site status and settings shortcuts in a compact side column; Settings expands in the
  sidebar and has a top-bar menu; every module page gets the same header and tabs (drawn by the core), wizards get
  a step indicator; themed scrollbars and file fields.
- No em dashes in the dashboard's text; the AI assistant avoids them too (Settings → AI assistant → Brand voice).

## 0.13.0: Cleaner dashboard
- **Sidebar**: Content, Modules (each module's pages grouped under its name, with counts), Design (Templates, Menus,
  Theme & styles) and Administration. Groups expand without leaving the page.
- **Settings reorganised**: one navigation with every category and section, a search box that finds any setting,
  an overview page, and new categories (Content & media, Email, Dashboard access). Old addresses redirect.
- **Site status** on the dashboard and settings overview: search-engine visibility, maintenance, page cache, email,
  backups, core files, dashboard address and your sign-in security, with quick switches.
- **List tables** (content, users, taxonomy terms, modules): column chooser with drag-to-reorder (remembered per user),
  custom-field columns, sortable columns, filters per taxonomy/author/month/search-engine visibility, compact or
  comfortable rows, page size, numbered pages, bulk actions on every matching row (publish, draft, add/remove term,
  change author, show/hide in search engines, trash), CSV export and **Quick edit**.
- **Private dashboard domain, guided**: Settings → Security → Dashboard access checks that the subdomain reaches this
  site, switches, and signs you in there with a one-time link; a **bridge kit** covers hosts that give subdomains
  their own folder; IP allow-list editor that refuses to lock you out.
- **For modules**: `Modules::settings()` (declarative settings, shown under Settings → Modules), `Slate\ListTable`,
  `Slate\AdminUi` (header, tabs, KPIs, empty states, pills), `icon` in module.json, page sections
  `main` / `settings` / `hidden`, `checkboxes` settings field, `Posts::query()` `month`, `noindex` and
  `orderby => 'field:name'`. Guide: docs/admin-ui.md.
- Modules list redesigned (filter by active/inactive/updates, Open and Settings links); phones get a settings jump
  menu and collapsible filters.

## 0.12.0: Hooks for modules
- `<html>` language and direction from `html_attrs()` / `html_lang` / `html_dir` filters (themes and Templates use it).
- Routing: `Frontend::resolving()`, `route_resolved` action (redirect/404 before rendering), `frontend_vars` filter.
- `Frontend::page()` and `Frontend::content()` render module pages through the theme and the normal output pipeline;
  `Theme::wrap()` never nests `<main>` when the theme's header already opens one (also fixes admin Templates on such themes).
- Sitemaps: `sitemap_posts`, `sitemap_entry`, `sitemap_urlset` filters (e.g. hreflang alternates).
- Menus: `menu_item` filter.
- Fix: saving or deleting a custom-field group no longer stores groups that modules add at runtime.
- Multilingual 1.1 and Shop 1.1 use these hooks (no more workarounds).

## 0.11.0: Module foundations
- `Posts::query(['fields' => […]])`: filter by custom-field values (null = not set), portable via `DB::jsonField()`.
- `posts_query_args` and `posts_query_sql` hooks: modules can add conditions to every content query (used by Multilingual).
- Module scanner: fixed a pattern that silently disabled the "writes files" / "sends email" checks; `$var()`,
  `->method()` and `::method()` calls no longer count, fully-qualified `\copy()` / `\mail()` still do.
- New official modules in slate-modules: **Comments**, **Multilingual** and **Shop** (products, cart, checkout, orders,
  Stripe/Razorpay).

## 0.10.0: Passkeys, webhooks, automatic tasks, faster cache
- **Passkeys** (WebAuthn): sign in with Face ID, Touch ID, Windows Hello, a phone or a security key; user verification
  required, counts as two-factor; ES256 and RS256; clone detection via signature counter. Profile → Passkeys.
- **Webhooks**: content created/updated/published/unpublished/deleted, media uploaded, form submitted, backup created,
  security alert (+ module events). Signed (HMAC-SHA256 with timestamp), sent after the response, retried with back-off,
  delivery log with retry, test button, SSRF protection. Settings → Integrations → Webhooks.
- **Scheduled tasks run automatically**: after any page view, cached pages included, without delaying the visitor
  (finishes the response first; self-trigger fallback elsewhere). No cron setup needed; a server cron stays optional.
- **Email works with no setup**: "Automatic" sending uses SMTP when configured, otherwise the server's mail().
- **Page cache** (optional, on by default): purges are instant at any size (generation counters instead of deleting
  files; outdated files are swept in the background); "smart" mode refreshes only the edited item + listing pages;
  important pages are re-warmed in the background; never-cache paths and bypass cookies for dynamic sites;
  `PageCache::skip()` / `page_cacheable` for modules.
- Private admin host without side effects: previews and View links stay on the admin host, passkeys bound to the parent
  domain, dashboard assets hidden on the public host.
- DB v3: passkeys, webhook_deliveries.

## 0.9.0: Security
- **Separate admin domain**: `admin_host` in config.php (or `php bin/slate admin:host`), the dashboard only answers on
  that host and is a plain 404 everywhere else; the public site on the admin host is only shown to signed-in team members.
- **Dashboard IP allow-list** (`admin_ips`, IPv4/IPv6 CIDR). Recovery from SSH: `admin:url`, `admin:host`, `admin:ips`.
- **File integrity monitor**: core verified against the official GitHub files of the installed commit/release, modules and
  other code against a trusted snapshot, executables and `.htaccess` changes in data folders always flagged; daily task,
  email alert, dashboard warning, `php bin/slate integrity:check | integrity:trust`. Installs/updates through Slate are
  trusted automatically.
- **Security check** page (Settings → Security): HTTPS, HSTS, dashboard address/host/IPs, 2FA coverage, debug, config.php
  permissions, PHP, backups, cron, email, API, risky module code, integrity.
- "Require two-factor auth for administrators" is now enforced (until set up, only the profile page is reachable).
- Email alert when someone with settings access signs in from a new address.
- No fingerprints: no `X-Slate-Cache` header (only with debug), no "cached by" comment, neutral cookie names
  (`sid`, `li`, everyone signs in again once) and element ids.
- `.htaccess`/nginx: blocked paths answer 404; hidden files, `module.json`/`theme.json` and `.example/.bak/.sql…` files blocked.
- Fix: a syntax error in a core file is no longer blamed on (and switches off) the module that happened to be loading.

## 0.8.0: Revisions, email, backups, scheduled tasks, REST API
- **Revisions**: every editor save keeps the previous version (title, content, excerpt, custom fields, SEO); compare with a
  line diff and restore in one click (restoring is undoable too). Settings → General → Writing & revisions (default 25 per item).
- **Email**: one mail system for core and modules, the server's mail() or **SMTP** (STARTTLS/SSL, login), HTML + text,
  test button. Settings → General → Email. `Slate\Mailer::send()`; `mail_send` filter lets a module deliver (e.g. an API service).
- **Forgot password**: reset links by email (one hour, single use, never reveal whether an account exists, rate limited
  with the login lockout); a reset signs the account out everywhere else.
- **Backups**: database (pure PHP, works without mysqldump) and optional files archive in `content/backups/`; daily/weekly
  schedule, retention, download, delete. `php bin/slate backup:create [--files] | backup:list | backup:restore <file>`
  (restore makes a safety backup first).
- **Scheduled tasks**: `cron_jobs` filter for core and modules; runs from a server cron (`php bin/slate cron`) or after
  visits when none is set up. Built-in jobs: scheduled publishing, cleanup (old login attempts, activity log after N days,
  stale temp files and AI drafts), automatic backups, module update checks. Settings → System → Scheduled tasks.
- **REST API** at `/api/v1` (off by default): list/get content with filters and pagination, terms, menus, media; create,
  update and delete with API keys (Profile → API keys; read or read & write, act with the user's permissions, shown once,
  stored hashed); CORS allow-list; `api_routes` / `api_post` / `api_types` hooks.
- Example module removed from the core; `modules/` ships empty.
- Settings `show_if` supports `!=`.

## 0.7.0: Modules live outside the core
- Forms, Site Migration and Auto CPT Generator moved to [slate-modules](https://github.com/narendersinghh/slate-modules),
  which is also the default registry: install them from **Modules → Available**. Slate itself ships only the
  `hello-world` example; installed modules are no longer tracked by the core repository, so `git pull` never touches them.
- Site Migration declares its dependency on Auto CPT Generator.
- `cli_commands` hook: modules add `php bin/slate` commands. `import:wordpress` now comes from the Site Migration module.
- Unknown CLI commands report an error instead of silently printing help.
- **Download** any installed module as an installable zip (Modules → Download, or `php bin/slate module:export <slug>`),
  so site-specific modules can stay on the server and still be reused elsewhere.

## 0.6.0: Open module system
- **Install modules from anywhere**: upload a zip, paste a GitHub repository or a folder inside one
  (`…/tree/main/my-module`, private repositories with a token), any zip URL, or one click from **registries**, plain JSON lists anyone can publish (Modules → Sources). Modules → Available lists everything your registries offer,
  installed or not, with optional sha256 checksums.
- **Updates** for modules from their registry or source, with automatic backup to `content/backups/modules/`, rollback
  on failure and one-click restore of previous versions. Delete modules (optionally running their `uninstall.php`).
- **Create modules** from a blank template or with the **AI module builder**: describe it, review the code and what it
  can do, then install. Developer guide: `docs/modules.md`.
- **Code check** before install/activation: syntax errors are refused; a plain-language list shows what the code can do
  (shell commands, evaluated code, file writes, network calls, own tables…).
- **Crash protection**: a module that fails while loading is switched off automatically and reported on the Modules page, the site stays up. `content/safe-mode` (or `php bin/slate safe-mode:on`) starts without modules.
- Manifest: `depends` with version constraints (activated together, protected from deactivation), `requires_php`,
  PSR-4 `autoload`, `source`, `settings`, `tags`. Per-module `migrations/` run once on activation and after updates
  (also after a git pull or FTP upload).
- Modules can register public URLs with the new `routes` hook (`$r->get('/cart', …)`).
- `'modules_locked' => true` in config.php switches installing/updating/deleting off for hardened sites.
- CLI: `module:list|make|install|activate|deactivate|update|check|delete`, `safe-mode:on|off`.
- `.htaccess`/nginx: `.phtml`, `.phar`, `.php5`, `.inc` files in core, modules, themes and content are blocked too.

## 0.5.1: Security hardening
- Security headers: cached pages now send exactly the same headers as uncached ones (HSTS was missing on cached pages, and
  switching headers off had no effect on them). New **Content-Security-Policy** setting (Settings → Security → Headers) with a
  safe default (`base-uri 'self'; object-src 'none'; frame-ancestors 'self'`), plus `Cross-Origin-Opener-Policy`.
  `X-Powered-By` is removed from cached pages too; the obsolete `interest-cohort` permission is now `browsing-topics`.
- Behind a proxy/CDN, the visitor IP is taken from the right-most `X-Forwarded-For` entry (added by the proxy), so clients
  can no longer forge their IP to dodge login rate limiting.
- PHP 8.4: no more deprecation warnings for session ID settings on every admin request.
- Core docs and examples are now site-neutral.

## 0.5.0: Live templates
- Templates engine: modules can add tags (`template_tag`), conditions (`template_lookup`) and loop blocks (`template_block`);
  `{{term.*}}` values and `{{#each term.field:…}}` on taxonomy archives; dotted paths (`{{item.fields.color}}`);
  templates for one specific item (target `page__home`); filters `|texturize` `|slug` `|pad2` `|host` `|strip` `|upper` `|number`.
- `texturize()` helper (curly quotes, dashes, ellipses outside tags/scripts).
- Hooks `route_path` (modules map their URL schemes) and `term_link`.
- Site Mirror: items created in Slate and listings rendered by Templates get the design's assets automatically.
- Site modules can now render every page of a site from live content through Templates instead of frozen copies.

## 0.4.0: Forms, richer custom fields, brand-neutral mirror
- **Forms module**: build forms under Content → Forms (text, email, phone, URL, number, paragraph, dropdown, radio, checkboxes,
  date, consent, hidden and text blocks; required, width, placeholder, help). Place a saved form anywhere with the **Form** button
  in any editor, a **Form** custom field, `{{form:slug}}` in Templates, `[form slug="…"]` or `slate_form('slug')` in themes.
  AJAX submit with no-JS fallback, honeypot + rate limiting, email notifications with Reply-To, optional redirect.
- **Submissions inbox** (sidebar → Submissions): filter by form / status / text, New · Read · Spam, bulk actions, detail view with
  reply-by-email, CSV export. Form posts to the previous site's endpoints are stored here too.
- Custom fields: new **Taxonomy terms**, **Form** and **Tab** field types; relationship fields can target several post types.
- Site Mirror theme (was "WordPress mirror"): page-builder class names, script globals and asset paths are renamed to neutral
  `slatekit` names and served from `/content/assets/`; missing assets are fetched once and renamed automatically.
- Dashboard: migration tools renamed ("Migration"), no third-party product names in the admin.

## 0.3.5
- WordPress Importer + mirror theme: the site's own "page not found" template is captured and used for 404s.

## 0.3.4
- WordPress Importer: the blog listing (posts page, e.g. `/blog/`) is captured with its Elementor archive template.
- WordPress Importer: post types whose archive URL is a 404 on WordPress get their archive switched off, matching the source.
- WordPress Importer: `start` accepts `options.only` (e.g. `["archives"]`) to re-run selected steps on an existing import.
- Mirror theme: fallback pagination styles no longer leak into mirrored archive templates.

## 0.3.3
- Mirror theme: pages and archives with several Elementor CSS sets (e.g. archive templates) keep all of them in the
  global / local slots, in their original order.

## 0.3.2
- WordPress mirror theme: a page's own Elementor `global-N` / `local-N` stylesheets now take the place of the captured
  page's files in the head, keeping WordPress's cascade order (fixes per-element sizes being overridden by generic rules).

## 0.3.1
- Database layer reconnects and retries once when a shared host closes an idle MySQL connection ("server has gone away").

## 0.3.0: Templates, URL tokens, faithful Elementor Pro migration
- **Templates** (sidebar → Templates): site-wide templates for every post type (single + archive), every taxonomy and the
  404 / search pages. HTML + safe tags (`{{title}}`, `{{field:name}}`, `{{#each field:repeater}}`, `{{#query …}}`, `{{#posts}}`,
  `{{#if}}`, filters like `|image` `|date` `|embed`), per-template CSS, starter generator that lists every custom field,
  click-to-insert tag reference, preview before activating. Active templates override the theme (and imported snapshots).
- Routing: post-type URLs with taxonomy tokens (`%nationality%/profile` → `/in/profile/sadhguru/`), multi-segment bases
  (`us/role`), root-level taxonomy archives (`/in/`), flat or nested child-term URLs.
- Importer: exact ACF field types/labels from ACF REST metadata, date conversion, relationship targets; URL token detection;
  Rank Math SEO + rich schema (Person, Book, Event, FAQ…) from the rendered page; snapshots of Elementor Pro single templates
  and archive pages so dynamic layouts look identical; parallel page fetching; mirrored assets reused across pages.

## 0.2.1
- `php bin/slate import:wordpress --url=… --user=…`, run the full WordPress import from the command line (SSH), with a hidden
  password prompt; activates the modules automatically and can be re-run to sync. Also `cache:clear` and `version`.
- `bin/` is blocked from web access (.htaccess, nginx example, dev server).

## 0.2.0: WordPress migration, design system, new brand
- New brand: origami-bird-on-slate logo, Instrument Serif + Inter, #F26B2D palette; redesigned admin (light & dark).
- **Design system** (Settings → Appearance → Design system): global colours, fonts, type scale, layout tokens and global CSS classes
  for the website, exposed as CSS variables and mapped to Elementor `--e-global-*` variables; optional "match the admin to my website".
- **Auto CPT Generator** module: create post types, taxonomies and custom fields from a live WordPress site, a WXR export,
  a plain-English description (AI) or JSON.
- **WordPress Importer** module: REST API (application password) or WXR import of settings, content model, terms, media
  (auto-optimized), all post types, ACF fields (incl. repeaters, images, relations), SEO (Yoast, Rank Math, or any plugin via page head),
  menus, front/blog page, logo, permalink structure, identical URLs (hierarchical pages & categories) and automatic 301s for anything that differs.
  Resumable batches; re-running updates instead of duplicating.
- **Design mirror**: captures theme / Elementor CSS, JS, fonts, header, footer, popups, per-page Elementor CSS and single-post layouts
  into the new "WordPress mirror" theme; brand colours & fonts imported into the design system.
- Compatibility layer: old `/wp-content/uploads/…` URLs 301 to optimized copies, missing theme/plugin assets are fetched on demand,
  `?p=` / `?page_id=` links redirect, Elementor form submissions are stored (Form submissions inbox) and emailed.
- Updater: falls back to tags when no release exists; disabled automatically on Git-deployed sites (updates arrive via push).
- Hierarchical taxonomy URLs (/category/parent/child/), Posts::flush(), lazy options API for modules, PHP blocked under wp-content/.

## 0.1.0: Initial release
- Core: PHP 8.2+, MySQL/MariaDB or SQLite, front controller, hooks, modules.
- Admin: modern dashboard, command palette (⌘K), dark mode, responsive.
- Roles & capabilities, Argon2id passwords, login rate limiting, TOTP two-factor, custom admin URL, CSRF, security headers, activity log.
- Content model: custom post types, taxonomies and field groups (20 field types incl. repeater, gallery, relation).
- Rich text editor with AJAX save, scheduling, revisions-ready schema, duplicate, bulk actions.
- Media library with automatic optimization (WebP, 87% quality, 1600px max edge, transparency preserved), SEO file renaming, alt text.
- SEO: titles/meta templates, per-item SEO panel with live Google preview & analysis, robots meta, noindex site, canonical, Open Graph/Twitter, JSON-LD schema graph, breadcrumbs, XML sitemaps, virtual robots.txt, redirects manager.
- Integrations: GTM, GA4, Search Console, Bing, Yandex, Pinterest, Meta Pixel, Clarity, LinkedIn, AdSense, custom head/body/footer code.
- AI assistant with presets: Anthropic Claude, OpenAI, OpenRouter, Google Gemini, Groq, Mistral, DeepSeek, Ollama, custom.
- Frontend (on-page) editing for titles, content, text and image fields.
- Full-page static cache, HTML minification, menus, maintenance mode.
- Core updates from GitHub Releases with automatic backup.
