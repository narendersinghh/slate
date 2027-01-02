# AI agents (MCP)

Slate has a built-in [Model Context Protocol](https://modelcontextprotocol.io) server. AI agents such as Claude Code,
Claude Desktop, ChatGPT, Cursor or VS Code can connect to it and build or manage the site: read the content model and
design system, set up the design system, content model, templates, pages, menus, SEO and forms, edit pages part by part,
import images and pages, and undo changes.

- Endpoint: `https://your-site.com/api/mcp` (Streamable HTTP, JSON-RPC 2.0 over POST, stateless)
- Off by default. It does not depend on the REST API switch.
- Protocol versions: 2025-11-25, 2025-06-18, 2025-03-26, 2024-11-05.

## Setup

Everything is on one page: **AI › Connect AI apps** in the sidebar (or **Connect AI** in the top bar, next to Goraiya).

1. Click **Turn on**.
2. Pick your app and follow its two or three steps:
   - **Claude** (web, desktop, mobile): Settings › Connectors › Add custom connector › paste the address › Connect.
   - **ChatGPT**: Settings › Apps & Connectors › Advanced settings › Developer mode, then Create › paste the address, OAuth.
   - **Claude Code**: `claude mcp add --transport http <name> https://your-site.com/api/mcp`, then `/mcp` › Authenticate.
   - **Cursor** and **VS Code**: one-click *Add to Cursor* / *Add to VS Code* buttons.
   - **Any other app**: add a remote MCP server with the address; sign in, or create a key if it asks for a header.
3. The app opens Slate's sign-in page: sign in and click **Allow access** (choose *Read & build* or *Read only*). The app
   gets its own key, listed under *Connected* on the same page, where you can disconnect it.

The same page holds the options (what AI may do with modules, sign-in on/off). Goraiya (the built-in assistant) and the
brand voice are the other two tabs of **AI**.

Sign-in follows the MCP authorization spec: OAuth 2.1 authorization code with PKCE (S256), dynamic client registration,
`/.well-known/oauth-protected-resource` and `/.well-known/oauth-authorization-server`.

### With a key (servers, scripts, CI)

Create one with *Create a key* in the app's panel (or Profile › API keys). *Read only* keys let an agent look around;
*Read & write* keys let it build. The key acts as its user, with that user's role; for a narrower agent create a user
with the Author or Editor role and make the key there. Examples (replace `slt_…`):

**Claude Code**

```bash
claude mcp add --transport http slate https://your-site.com/api/mcp --header "Authorization: Bearer slt_…"
```

**Claude Desktop** (`claude_desktop_config.json`, needs Node.js; `mcp-remote` bridges to the HTTP server)

```json
{
  "mcpServers": {
    "slate": {
      "command": "npx",
      "args": ["-y", "mcp-remote", "https://your-site.com/api/mcp", "--header", "Authorization:${SLATE_AUTH}"],
      "env": { "SLATE_AUTH": "Bearer slt_…" }
    }
  }
}
```

**Cursor, VS Code, Windsurf and other clients with remote MCP support**

```json
{
  "mcpServers": {
    "slate": { "type": "http", "url": "https://your-site.com/api/mcp", "headers": { "Authorization": "Bearer slt_…" } }
  }
}
```

Any client that can send an `Authorization: Bearer` header works. Clients that only offer OAuth sign-in cannot connect
directly yet; use a bridge such as `mcp-remote`.

Test it from a terminal:

```bash
npx @modelcontextprotocol/inspector --cli https://your-site.com/api/mcp --transport http \
  --header "Authorization: Bearer slt_…" --method tools/list
```

## Tools

Every tool lists its JSON schema with descriptions in `tools/list`. Call `get_site` first, and `describe_capabilities` to
see which tools the key may use. Examples show the `arguments` of a `tools/call`.

The server also offers the prompt **`create_module`** (argument `feature`) and the resource **`slate://guide/modules`**
(the module developer guide) for extending the site with new features, and the prompt **`build_site`** (`prompts/get`, optional argument `brief`) and the same text as the
resource **`slate://guide/build-site`** (`resources/read`): a short guide that builds a site in this order: plan
(`plan_site`, `save_site_plan`), design system, content model, templates and reusable parts, pages, images, menus, SEO,
forms, and a final check (`audit_design_system`). The server instructions sent on `initialize` give the same order.

"Needs" names the dashboard capability. Tools marked *write* need a *Read & write* key; tools marked *confirm* delete
something and only run with `"confirm": true` (and are logged).

### Site

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `get_site` | Name, URL, theme, content types with fields and taxonomies (with terms), design system, templates, field groups, menus and locations, active modules, what the key may do (`you.tools`). | any key | `{}` |
| `describe_capabilities` | Every tool by group with available yes/no and why, and what MCP does not expose. | any key | `{}` |
| `get_current_user` | The key's user: name, role, capabilities, author profile, key name and scope. No other users. | any key | `{}` |
| `update_my_profile` | The key's own author profile: display name, bio, job title, photo (media id), website, author page, profile links. Only the values sent change. | `edit_posts`, write key | `{"bio": "…", "avatar": 412}` |
| `list_modules` | Installed modules: name, version, active, dashboard pages. Read-only. | `manage_modules` or `manage_settings` | `{}` |

### Planning

Agents are led to plan before they build: first the design system (colour palette with roles, type scale for h1-h6,
body, small and button with phone sizes, spacing and section rhythm, radius and shadows, container and breakpoints, a set
of global classes), then the content model, templates, reusable sections and pages. Pages are then built from the global
classes and `var(--…)` variables, with page CSS only for one-off layout.

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `plan_site` | Start here. The build order; a checklist of what the site has and what is missing per step (`checklist.design_system.missing`, …); the plan stored by earlier sessions (`stored_plan`); design-system issues; a `plan_template` to fill in: palette roles, a type scale from `base_size` × `ratio` (h6 = base … h1 = base × ratio⁵), spacing and shadow scales, container and breakpoints, recommended classes (with `exists`) and `starter_classes` with ready-made CSS for `update_design_system`. `optional_tools` lists component/popup tools when the site has them. | `manage_menus` or `manage_settings` | `{"brief": "Garden studio", "base_size": 17, "ratio": 1.25}` |
| `save_site_plan` | Store the plan agreed with the user so later sessions continue from it. Sections (`brief`, `audience`, `goals`, `design_system`, `content_model`, `templates`, `components`, `pages`, `navigation`, `seo`, `notes`, `steps`) replace the stored ones, others stay; `replace: true` replaces the whole plan (`{}` deletes it). `steps` tracks progress per step (`todo`, `doing`, `done`, `skipped`). Plain data only (tags stripped, 200 KB max). Does not change the site. | write, `manage_menus` or `manage_settings` | `{"plan": {"brief": "…", "pages": [{"title": "Home", "sections": ["hero", "services", "cta"]}], "steps": {"plan": "done"}}}` |

`get_site` shows whether a plan exists (`site_plan`). The plan is stored in the option `site_plan`.

### Content

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `list_content` | Items of one or all types: status, URL, designed page yes/no. Filters: status, search, order, paging. | any key | `{"type": "page", "status": "publish"}` |
| `get_content` | One item in full: content, excerpt, fields, terms, SEO, URL, designed page (head + body), revision count. | any key | `{"id": 12}` |
| `search` | Content, terms, media and templates at once. | any key | `{"query": "garden"}` |
| `create_content` | New item of any public type with content, excerpt, fields, terms, SEO, parent, featured image. Draft unless `publish: true`. | write, `edit_posts` | `{"type": "service", "title": "Garden design", "fields": {"price": 490}, "terms": {"area": ["North"]}, "seo": {"title": "Garden design", "schema_type": "Service"}}` |
| `update_content` | Change only what is sent. Fields merge, terms replace per taxonomy sent, SEO keys merge. `status` can publish/unpublish. | write, can edit the item | `{"id": 12, "seo": {"description": "Calm, green gardens."}}` |
| `get_revisions` | Earlier versions of an item; with `revision_id` one version in full plus a diff to the current one. | can edit the item | `{"id": 12}` |
| `restore_revision` | Put an earlier version back; the replaced version becomes a revision too. | write, can edit the item | `{"id": 12, "revision_id": 40}` |

### Content model

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `get_content_model` | All post types, taxonomies and field groups in full, plus field types, editor features and icons. | `manage_content_model` | `{}` |
| `save_post_type` | Create or change a post type (send only what changes; `original_slug` renames). | write, `manage_content_model` | `{"slug": "service", "singular": "Service", "plural": "Services", "rewrite": "services"}` |
| `delete_post_type` | Delete a custom type; its items too with `delete_content`. | write, confirm, `manage_content_model` | `{"slug": "service", "confirm": true}` |
| `save_taxonomy` | Create or change a taxonomy for one or more types. | write, `manage_content_model` | `{"slug": "area", "post_types": ["service"], "hierarchical": true}` |
| `delete_taxonomy` | Delete a custom taxonomy and its terms. | write, confirm, `manage_content_model` | `{"slug": "area", "confirm": true}` |
| `save_field_group` | Create or change a group of custom fields (all field types, repeaters with `sub_fields`, relations, taxonomy fields) shown on types and/or taxonomies. | write, `manage_content_model` | `{"title": "Details", "post_types": ["service"], "fields": [{"name": "price", "label": "Price", "type": "number"}]}` |
| `delete_field_group` | Delete a field group (stored values stay on the content). | write, confirm, `manage_content_model` | `{"id": "g1a2b3c4d", "confirm": true}` |

### Terms

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `list_terms` | Terms of a taxonomy with fields, count and URL. | any key | `{"taxonomy": "category"}` |
| `save_term` | Create or change a term: name, slug, description, parent, fields, SEO. | write, `manage_terms` | `{"taxonomy": "area", "name": "North", "description": "<p>Our northern team.</p>"}` |
| `delete_term` | Delete a term (content stays). | write, confirm, `manage_terms` | `{"id": 7, "confirm": true}` |

### Designed pages and on-page editing

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `write_page` | Save a complete HTML document as a page that keeps its own design (new item or existing one). Texts, images and repeating parts become click-to-edit on the live page. | write, `edit_posts` | `{"title": "Home", "html": "<!doctype html><html><head><style>…</style></head><body>…</body></html>"}` |
| `get_page_structure` | The editable parts of an item (ids `e…` for elements, `l…` for repeating groups), the same ids the on-page editor uses. | can edit the item | `{"id": 8}` |
| `edit_page` | Change parts by id like a person on the live page: text, attributes, images, styles, tags, remove, duplicate/move/remove items of repeating groups, bind a group to live content (`loop_dynamic`). One revision per call. | write, can edit the item, `frontend_edit` | `{"id": 8, "ops": [{"op": "text", "id": "e1", "html": "Gardens that <em>thrive</em>"}]}` |
| `import_pages_from_url` | Fetch public pages with their CSS, images and fonts (SSRF-safe) and save each as a designed page (`design`: keep or site). | write, `edit_posts`, `unfiltered_html` | `{"urls": ["https://example.com/"], "design": "keep"}` |

### Templates

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `list_templates`, `get_template` | Site templates (single, archive, term, 404, search), HTML and CSS. | `manage_content_model` | `{"id": "t1a2b3c4d"}` |
| `save_template` | Create or change a template (send only what changes). One active template per kind/target (`enabled: true`). Each change keeps the previous version. Scripts are removed for users without `unfiltered_html`. | write, `manage_content_model` | `{"kind": "single", "target": "service", "html": "<h1>{{title}}</h1>{{{content}}}<p>{{field:price}}</p>", "enabled": true}` |
| `undo_template` | Put back the previous version (up to 20 are kept). | write, `manage_content_model` | `{"id": "t1a2b3c4d"}` |
| `get_template_structure` | Static parts of a template that can be edited one by one (ids `te…`). | `manage_content_model` | `{"id": "t1a2b3c4d"}` |
| `edit_template_parts` | Change those parts with the `edit_page` operations; only the changed bytes are rewritten. | write, `manage_content_model` | `{"id": "t1a2b3c4d", "ops": [{"op": "text", "id": "te1", "html": "Our services"}]}` |
| `delete_template` | Delete a template. | write, confirm, `manage_content_model` | `{"id": "t1a2b3c4d", "confirm": true}` |

### Components (reusable sections and loop items)

A component is a section or card designed once (HTML + CSS) and placed on many pages; each placement keeps its own
content. Parts that change per placement are marked with `data-slot="name"` (an `img` is an image slot, an `a` a link slot,
`ul`/`ol` a list, a block of paragraphs rich text, anything else text; force one with `data-slot-type`). Changing the
component updates every page that uses it; their slot content stays.

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `list_components` | Components with their slots and how many pages and templates use each. | `edit_posts` | `{}` |
| `get_component` | HTML, CSS, slots, an example placement and where it is used. | `edit_posts` | `{"name": "cta-band"}` |
| `save_component` | Create or change one (send only what changes). `kind`: `section` or `item` (a card for repeating groups). CSS is scoped to the component unless `scoped: false` (`&` or the outer element's class is the component itself). Each change keeps the previous version and updates the pages using it. | write, `manage_content_model` | `{"name": "cta-band", "html": "<section class=\"cta-band\"><h2 data-slot=\"title\">Ready?</h2><a class=\"btn\" data-slot=\"button\" href=\"/contact/\">Talk to us</a></section>", "css": "&{padding:var(--section-space) 0}"}` |
| `undo_component` | Put back the previous version (up to 20 are kept). | write, `manage_content_model` | `{"name": "cta-band"}` |
| `delete_component` | Delete a component. Pages keep its last markup but lose its CSS and stop following it. | write, confirm, `manage_content_model` | `{"name": "cta-band", "confirm": true}` |

Placing a component:

- **Designed pages** (`write_page`): `<div data-component="cta-band"><h2 data-slot="title">Grow with us</h2><a data-slot="button" href="/start/">Start</a></div>`.
  Slots left out keep the component's default. `<slate-component name="cta-band">…</slate-component>` and
  `{{component:cta-band title="…"}}` work too. The page stores the placement with the component's markup, so its slots
  get the usual ids: `get_page_structure` lists every placement under `components` (slot name → id), and `edit_page`
  (or a person on the live page) changes them with `text`, `attr` and `image` operations. Design changes to a placement
  (`style`, `tag`, removing a part) are refused: change the component instead. Removing the whole placement is allowed.
- **Templates**: `{{component:cta-band}}` (defaults; `title="…"` replaces a text slot, an image or link slot takes a
  URL) or `{{#component name=cta-band}}<h2 data-slot="title">{{title}}</h2>{{/component}}` for live values.
- **Repeating groups**: a component of kind `item` is the card of a group. `edit_page` with
  `{"op": "loop_component", "id": "l1", "component": "team-card"}` turns every item into a placement (their texts, images
  and links move into the slots in order); `"save_as": "team-card"` first saves the group's first item, with the page CSS
  it uses, as a new item component (needs `manage_content_model`); `"component": ""` unlinks. Groups on other pages can
  use the same card while keeping their own items, or a dynamic source (`loop_dynamic` works on top).

### Design system

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `get_design_system` | Colours, fonts (heading, body, optional accent), type scale, layout (site width, gutters, section spacing, breakpoints), global classes (with hover, tablet and mobile styles), custom CSS variables, suggested fonts. | `manage_menus` or `manage_settings` | `{}` |
| `update_design_system` | Change only what is sent: colours, classes and variables are added or replaced by id/name, `remove_*` deletes; fonts, type scale and layout merge. Colours may have a `role`, classes a `group`. | write, `manage_menus` or `manage_settings` | `{"colors": [{"id": "brand", "value": "#2a7d4f", "role": "primary"}], "classes": [{"name": "card", "css": "padding:24px", "hover": "box-shadow:0 8px 24px rgba(0,0,0,.15)"}]}` |
| `audit_design_system` | Read-only check, each issue with `severity` (error, warning, suggestion), `area`, `message` and `fix`: colours without roles, missing roles (primary, text, background), duplicate colours, low contrast (text on background, white on primary); missing type keys, headings that do not get smaller, body text too small or too tight; a `.container` that ignores `var(--container)`/`var(--gutter)`; missing common classes, empty, duplicate and near-duplicate classes, palette colours, `font-family` and px font sizes written into classes; variables that repeat a palette colour or replace a built-in; and (with `include_pages`, default true) designed pages and templates with hard-coded colours or fonts, large page CSS without variables, no global classes, or page classes defined again in several places. Imported pages are counted but not flagged. | `manage_menus` or `manage_settings` | `{"include_pages": true}` |

Colour roles (`colors[].role`, optional; a colour whose id is a role name has that role): `primary`, `secondary`,
`accent`, `text`, `heading`, `muted`, `background`, `surface`, `border`, `success`, `warning`, `danger`. Class groups
(`classes[].group`, optional, otherwise guessed from the name): `buttons`, `text`, `layout`, `cards`, `utilities`.
`get_site` and `get_design_system` return both.

Layout and responsive options of `update_design_system` (all px; the CSS variable each one becomes):

| Option | Default | Range | Variable / effect |
|---|---|---|---|
| `layout.container` | 1200 | 600-2400 | `--container`: the content width. `.container` is exactly this wide inside, with `--gutter` added on each side |
| `layout.gutter` | 24 | 0-120 | `--gutter`: side padding of `.container` |
| `layout.gutter_mobile` | 16 | 0-120 | `--gutter-mobile`; `--gutter` switches to it up to `bp_mobile` |
| `layout.section_space` | 80 | 0-300 | `--section-space`: vertical padding of `.section` |
| `layout.section_space_mobile` | 56 | 0-300 | `--section-space-mobile`; `--section-space` switches to it up to `bp_mobile` |
| `layout.bp_tablet` | 1024 | 320-2400 | `--bp-tablet`; tablet class styles apply in `@media (max-width: bp_tablet px)` |
| `layout.bp_mobile` | 640 | 320-2400 | `--bp-mobile`; mobile class styles apply in `@media (max-width: bp_mobile px)`; kept below `bp_tablet` |
| `layout.radius`, `layout.button_radius` | 12, 10 | 0-60 | `--radius`, `--radius-button` |
| `fonts.accent` | none | a font name or `""` | `--font-accent` (falls back to the heading font), loaded from Google Fonts with the others |

Each item of `classes` may also have `tablet` and `mobile` declarations (like `css` and `hover`, no braces), e.g.
`{"name": "grid-3", "css": "display:grid;grid-template-columns:repeat(3,1fr);gap:24px", "tablet": "grid-template-columns:1fr 1fr", "mobile": "grid-template-columns:1fr"}`.

Designed pages written by AI (`write_page`, Goraiya) that use `var(--…)` get the design-system variables, fonts and global
classes on the live page (not the heading and body element styles, so the page's own CSS stays in charge). Imported
pages keep exactly their own styles.

### Menus

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `list_menus` | Menus with their items (resolved URLs) and the theme's locations. | `manage_menus` or `manage_settings` | `{}` |
| `save_menu` | Create a menu or replace one by id: name, location (taken from any other menu), nested items linking to items, terms or URLs. | write, `manage_menus` or `manage_settings` | `{"name": "Main", "location": "primary", "items": [{"label": "Services", "type": "custom", "url": "/services/", "children": [{"label": "", "type": "post", "object_id": 6}]}]}` |
| `delete_menu` | Delete a menu. | write, confirm, `manage_menus` or `manage_settings` | `{"id": "menu-1a2b3c", "confirm": true}` |

### Popups

Modals, corner slide-ins, top/bottom bars and full-screen overlays (Marketing › Popups). The content is designed HTML
(design-system classes and variables, template tags such as `{{form:slug}}`) or rich text. Any element with
`data-popup="slug"` or a link to `#popup-slug` opens a popup on any page (the popup is added to that page);
`{{popup:slug}}` in a template or designed page (or `[popup slug="…"]` in content) places it with its automatic triggers;
`show_on` (`all`, `types`, `paths`) shows it automatically elsewhere. Automatic triggers: `on_load` + `delay`,
`on_scroll` + `scroll_percent`, `on_exit`; `frequency` `always`, `session` or `days` (`frequency_days`), remembered in
the visitor's browser. Optional `starts_at`/`ends_at` dates. Saving or deleting clears the page cache.

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `list_popups` | Popups with status (active, off, scheduled, ended), layout, where they show and what opens them. | `manage_menus` or `manage_settings` | `{}` |
| `get_popup` | One popup: content, CSS, look, triggers, frequency, display rules, schedule, `open_with` snippets, preview link. | `manage_menus` or `manage_settings` | `{"slug": "newsletter"}` |
| `save_popup` | Create a popup or change one by id (only the fields sent change). New popups are off unless `active: true`. `<style>` in the content moves to `css`; scripts and event handlers are removed. | write, `manage_menus` or `manage_settings` | `{"name": "Newsletter", "layout": "modal", "content": "<h2>Join us</h2>{{form:newsletter}}", "on_scroll": true, "scroll_percent": 50, "frequency": "days", "frequency_days": 14, "show_on": "types", "types": ["post"]}` |
| `delete_popup` | Delete a popup (buttons that open it then do nothing). | write, confirm, `manage_menus` or `manage_settings` | `{"id": "pp1a2b3c4d", "confirm": true}` |

### SEO

Per-item SEO (title, description, focus keyword, canonical, robots, Open Graph, share image, nofollow, schema type) is
part of `create_content` / `update_content`. Global SEO settings (title templates, indexing, sitemap, robots.txt,
organisation schema, social) are settings keys starting with `seo_` (`update_settings`).

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `get_seo_settings` | Global SEO settings, defaults per type and taxonomy, schema types, title variables, which instant-indexing engines are on (never their keys). | `manage_settings` | `{}` |
| `set_seo_defaults` | Defaults of one type (title template, robots, schema, sitemap, share image) or taxonomy (title template, robots, sitemap, archive schema). | write, `manage_settings` | `{"type": "service", "title_template": "%title% %sep% Services %sep% %site%", "schema": "Service"}` |
| `get_schema_mapping` | For a type and schema: the schema.org properties (required ones marked), the sources and the current mapping. | `manage_settings` | `{"type": "service"}` |
| `set_schema_mapping` | Set the schema type and where properties come from (`@title`, `field:price`, `tax:area`, `=fixed text`). | write, `manage_settings` | `{"type": "service", "schema": "Service", "map": {"offers.price": "field:price", "provider.name": "=Green Studio"}}` |
| `list_redirects` | Redirect rules. | `manage_settings` | `{}` |
| `add_redirects` | Add rules (301/302/307/308/410, regex), replacing rules with the same source. | write, `manage_settings` | `{"redirects": [{"from": "/old-page/", "to": "/new-page/"}]}` |
| `remove_redirects` | Remove rules by source. | write, `manage_settings` | `{"from": ["/old-page/"]}` |
| `request_indexing` | Ask Google / IndexNow to crawl published items now (needs instant indexing switched on). Addresses need `manage_settings`. | write, `publish_posts` | `{"ids": [12]}` |

### Media

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `list_media` | Media library: URL, size, alt text. `kind`: image, video, document, noalt (no alt text), unused (images used nowhere). | `edit_posts` | `{"kind": "unused"}` |
| `upload_media_from_url` | Import a public file into the media library (optimised like any upload), with alt text and file name. | write, `upload_media` | `{"url": "https://images.example.com/team.jpg", "filename": "team-photo", "alt": "Our team"}` |
| `create_media_upload` | For a file on the user's computer: a one-time upload link (single use, 15 minutes by default, `expires_minutes` up to 60). Send the file with `curl -F "file=@photo.jpg" LINK`; the JSON answer has the new id and URL. | write, `upload_media` | `{"filename": "clinic-reception", "alt": "Reception lounge"}` |
| `upload_media` | Upload a file sent inline as base64 (or a `data:` URL), up to 8 MB, for apps that cannot run curl. | write, `upload_media` | `{"data": "iVBORw0KGgo…", "filename": "clinic-reception.jpg", "alt": "Reception lounge"}` |
| `update_media` | Alt text, title, caption, private copyright record (`rights`: source, author, license, checked, notes), or rename the file (links in content follow). | write, `upload_media` (`manage_media` for others' files) | `{"id": 31, "alt": "Garden with a pond", "rights": {"license": "CC BY 4.0"}}` |
| `bulk_media` | Like `update_media` for up to 200 items in one call; each saved on its own, errors listed per item. | write, `upload_media` | `{"items": [{"id": 31, "alt": "…"}, {"id": 32, "rights": {"checked": "2027-01-02"}}]}` |

Every upload, whichever tool brings it in, goes through the same pipeline as the dashboard: allowed file types, the
size limit (Settings › Content › Uploads), SEO file names, WebP conversion, resizing and a thumbnail.

**Upload links** (`create_media_upload`) answer `POST` (or `PUT`) at `/api/mcp/upload/slu_…` with the file as the
multipart field `file`, or the raw bytes as the body (name it with `?filename=photo.jpg` or an `X-Filename` header).
Answers are JSON: `201` with the media item, `422` when the file is refused (the link stays valid until it expires, so
send a corrected file), `404` once used or unknown, `410` when expired, `403` when the key was revoked or its user may no
longer upload. The token is only stored as a hash (in `content/cache/mcp/uploads`), and the upload runs as the key's user.

```bash
curl -sS -F "file=@/path/to/clinic-reception.jpg" https://example.com/api/mcp/upload/slu_…
```

### Settings

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `get_settings` | The settings this key may see, grouped, with types, options and help. | per group: `manage_settings` (`manage_menus` for Appearance, `manage_updates` for System) | `{"group": "general"}` |
| `update_settings` | Change settings by key, validated like the dashboard. | write, as above | `{"values": {"site_title": "Green Studio", "front_page": "page", "front_page_id": 8}}` |

Exposed groups: site identity (except the admin email), homepage and reading, permalinks, date and language, revisions,
image optimisation, uploads (except the allowed file types), theme, SEO (titles, indexing, sitemap, robots.txt, schema,
social), analytics IDs, site verification, page cache and HTML output, AI brand voice, maintenance mode.

### Modules (extend the site)

What agents may do with modules is the owner's choice, **AI › Connect AI apps › Options › Modules written by AI**: *Review first* (default: drafts that you review and install), *AI may install them* or *Not allowed*. Module tools need a read & write key of a user who may manage modules
(administrators).

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `get_module_guide` | The module developer guide, the rules every module follows and the site's module mode. | `manage_modules` | `{}` |
| `list_available_modules` | Modules in the site's registries (official Slate modules first), installed or not. | `manage_modules` | `{}` |
| `get_module_source` | Text files of an installed module, to understand or extend it. | `manage_modules` | `{"slug": "slate-forms", "path": "module.php"}` |
| `create_module` | Write a module from its files (syntax check + code scan). *Review* mode: saved as a draft, the result has the review link. *Install* mode: installed (and with `activate` switched on). `replace: true` updates an installed module (backed up, undone on failure). | write, `manage_modules` | `{"slug": "bookings", "name": "Bookings", "files": {"module.json": "{…}", "module.php": "<?php …"}, "activate": true}` |
| `install_module` | Install a registry module (e.g. Forms, Comments, Shop, Multilingual) and switch it on. Install mode only. | write, `manage_modules` | `{"slug": "slate-forms"}` |
| `set_module_active` | Switch an installed module on or off. Install mode only. | write, `manage_modules` | `{"slug": "bookings", "active": false}` |

### Backups

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `list_backups` | Backups with time, label and what they contain. | `manage_updates` | `{}` |
| `create_backup` | A restore point before big changes (database, optionally files). Restoring stays with a person (Settings › System › Backups). | write, `manage_updates` | `{"label": "Before redesign"}` |

### Forms (Forms module)

Modules add their own tools. The Forms module (2.1+) adds:

| Tool | What it does | Needs | Example |
|---|---|---|---|
| `list_forms` | Forms with field and entry counts and embed codes. | `edit_others_posts` | `{}` |
| `get_form` | One form: fields, settings, entries, embed codes. | `edit_others_posts` | `{"id": 7}` |
| `save_form` | Create (from a template or own fields) or change a form: fields, messages, emails, limits, status. Keeps a revision. Place it with `{{form:slug}}`. | write, `edit_others_posts` | `{"title": "Contact", "template": "contact", "settings": {"submit_label": "Send"}}` |
| `list_form_entries` | Entry counts per form. The entries themselves only when **Forms › Settings › Let AI agents read entries** is on (never IP addresses or browser details). | `edit_others_posts` | `{"form_id": 7}` |

Results come as JSON text plus `structuredContent`. Problems an agent can fix (unknown type, not allowed, read-only key,
missing `confirm`) come back as tool results with `isError: true`; malformed calls (unknown tool, wrong argument types,
unknown arguments, values over their size limits) as JSON-RPC error `-32602`.

### Designing pages

`write_page` takes a complete HTML document (`<!doctype html><html><head>…</head><body>…</body></html>`) and stores it as
a page that keeps exactly that design (the same format as imported pages and pages made by Goraiya). Visitors get the
page with Slate's SEO tags; editable texts, images, icons and repeating groups (card lists, sliders) are marked so people
can change them by clicking on the live page, and lists can be connected to live content. Agents are told to put CSS in
the head, make it responsive, build the page from the global classes (`.container`, `.section`, `.btn`, `.card` …) and
the design-system CSS variables from `get_site` (page CSS only for one-off layout, no hard-coded brand colours, fonts or
font sizes), write real copy and alt texts; scripts are kept only for users allowed to use unfiltered HTML.
`audit_design_system` reports pages that drift from the design system.

## Not available through MCP

These are left out on purpose, whatever the key's role:

- **Users and roles.** Only the key's own user can be read (`get_current_user`).
- **Deleting modules**, and installing or activating them unless the owner allows it (see *Modules* above; by default
  agents only write drafts that a person reviews and installs).
- **Secrets**: API keys, AI provider keys, update tokens, the Google service-account key, IndexNow key management, SMTP credentials.
- **Security settings**: dashboard address, IP lists, security headers and CSP, two-factor, sessions; also email delivery,
  REST API, webhooks and MCP settings, custom head/body/footer code, restoring backups, scheduled tasks and core updates.
- **Deleting content items** (unpublish them instead).
- **Form entries**, unless the site allows it in the Forms settings.

## Safety model

- **Keys and roles**: every call needs an API key (pasted, or issued by OAuth sign-in after a person approves). A read-only key can never change anything; a write key can do what
  its user's role allows, nothing more. Revoke a key in the profile and the agent loses access immediately.
- **Drafts first**: new content is a draft unless the agent passes `publish: true` *and* the user may publish
  (Contributors' content always stays a draft). The server instructions tell agents to ask before publishing.
- **Revisions**: every update, design and restore keeps the previous version (Settings → General → Writing decides how
  many). `restore_revision` or the dashboard's Revisions screen undoes any agent change.
- **Capabilities**: every tool checks the same capability as the dashboard screen it stands for (see the tables).
- **Deletions**: deleting a type, taxonomy, field group, term, template, menu or popup needs `"confirm": true`; agents are told to
  ask the user first. Every deletion is logged.
- **Revisions and versions**: content changes keep revisions; template changes keep up to 20 versions (`undo_template`).
- **Sanitising**: users without `unfiltered_html` cannot store scripts or event handlers, in content, designed pages,
  templates or term descriptions. Arguments have size limits (HTML up to 1 MB, request body up to 12 MB).
- **Secrets**: never part of any result; settings are read and written through an allow-list, and keys that look like
  secrets are refused even inside allowed groups.
- **Media imports**: only public http(s) addresses on standard ports; private, loopback and reserved networks are
  refused, the resolved address is pinned for the download and every redirect is checked again. File type and size
  limits of the media library apply.
- **Upload links**: random 192-bit tokens, stored only as a SHA-256 hash, single use (claimed atomically), expire after
  15 minutes (at most 60), and stop working when the key that made them is revoked or its user loses `upload_media`.
  Inline uploads (`upload_media`) are capped at 8 MB.
- **Browser protection**: requests with an `Origin` header are only accepted from the site itself or the REST API's
  allowed origins (Settings → Integrations → REST API → CORS), against DNS-rebinding attacks.
- **Rate limit**: 120 requests per minute per key (filter `mcp_rate_limit`); failed keys count towards the sign-in
  lockout like the REST API.
- **Activity log**: every write is logged with an `mcp_` action (`mcp_content_created`, `mcp_content_updated`,
  `mcp_page_written`, `mcp_page_edited`, `mcp_media_uploaded`, `mcp_revision_restored`, `mcp_post_type_saved`,
  `mcp_template_saved`, `mcp_design_saved`, `mcp_menu_saved`, `mcp_settings_saved`, `mcp_menu_deleted`, `mcp_popup_saved`, `mcp_popup_deleted`, `mcp_module_drafted`,
  `mcp_module_installed`, `mcp_module_updated`, `mcp_backup_created`, …); OAuth approvals as `oauth_approved`.

## For module developers

- `mcp_tools` filter: add or change tools. Each entry is `name => ['title', 'description', 'inputSchema',
  'annotations', 'write' => bool, 'cap' => 'capability' or ['any', 'of'], 'destructive' => bool, 'group' => 'Label',
  'handler' => callable(array $args): array]`. Throw `Slate\ToolError` for errors the agent should see. Tools with
  `'write' => true` refuse read-only keys, `'cap'` is checked before the handler runs, `'destructive' => true` requires
  `"confirm": true` (add a `confirm` boolean to the schema). See `modules/slate-forms/src/McpTools.php`.
- `mcp_types` filter: content types the server exposes (default: all public types).
- `mcp_rate_limit` filter: requests per minute per key.
