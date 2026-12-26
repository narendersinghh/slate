// MCP page building: write_page keeps https and root-relative <link> tags and (for users allowed unfiltered HTML) head
// scripts, with a warning for whatever it removes; meta descriptions keep words apart; plan_site ignores starter content;
// shareable preview links; self-hosted fonts; trash_content.
// Needs a running Slate site: SLATE_URL, SLATE_USER, SLATE_PASS.
import { test, expect } from '@playwright/test';

const BASE = process.env.SLATE_URL || 'http://127.0.0.1:8000';
const USER = process.env.SLATE_USER || 'citest';
const PASS = process.env.SLATE_PASS || 'ci-password-123';

test.setTimeout(180_000);
test.describe.configure({ mode: 'serial' });

const rid = Date.now().toString(36).slice(-6);
let key = '';
let seq = 0;

async function login(page) {
  await page.goto(`${BASE}/admin/login`);
  await page.fill('input[name=login]', USER);
  await page.fill('input[name=password]', PASS);
  await page.click('button[type=submit]');
  await expect(page).toHaveURL(/\/admin\/?$/);
}

async function call(request, name, args = {}) {
  const res = await request.post(`${BASE}/api/mcp`, {
    headers: { Authorization: `Bearer ${key}`, 'Content-Type': 'application/json', Cookie: '' },
    data: { jsonrpc: '2.0', id: ++seq, method: 'tools/call', params: { name, arguments: args } },
  });
  expect(res.status(), `${name} HTTP status`).toBe(200);
  const r = await res.json();
  expect(r.error, `${name}: ${JSON.stringify(r.error)}`).toBeUndefined();
  return r.result;
}

async function ok(request, name, args = {}) {
  const r = await call(request, name, args);
  expect(r.isError, `${name}: ${r.content?.[0]?.text}`).toBeFalsy();
  return r.structuredContent;
}

/** A public page as a visitor (no cookies): status, headers and HTML. */
async function visit(request, url) {
  const res = await request.get(url, { headers: { Cookie: '' }, maxRedirects: 0 });
  return { status: res.status(), headers: res.headers(), html: await res.text() };
}

test('setup: MCP on, read & write key', async ({ page }) => {
  await login(page);
  await page.goto(`${BASE}/admin/connect-ai`);
  const turnOn = page.locator('button[type=submit][name=enabled][value="1"]');
  if (await turnOn.count()) await turnOn.click();
  await expect(page.locator('button[type=submit][name=enabled][value="0"]')).toHaveCount(1);
  await page.goto(`${BASE}/admin/profile#api-keys`);
  const form = page.locator('#api-keys form[action$="/profile/api-keys"]');
  await form.locator('input[name=name]').fill(`E2E pages ${rid}`);
  await form.locator('select[name=scope]').selectOption('write');
  await form.locator('button[type=submit]').click();
  key = (await page.locator('#api-keys code.secret').innerText()).trim();
  expect(key).toMatch(/^slt_/);
});

test('write_page: head links and scripts', async ({ request }) => {
  const head = [
    '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Syne:wght@400;700&display=swap">',
    '<link rel="stylesheet" href="/content/e2e-root.css">',
    '<link rel="stylesheet" href="http://insecure.example.com/x.css">',
    '<link rel="stylesheet" href="relative/y.css">',
    '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>',
    "<link rel='preload' href='/content/e2e-font.woff2' as='font' type='font/woff2' crossorigin>",
    '<script type="importmap">{"imports":{"gsap":"https://cdn.example.com/gsap.js"}}</script>',
  ].join('');
  const out = await ok(request, 'write_page', {
    title: `Head e2e ${rid}`, publish: true,
    html: `<!doctype html><html><head><title>x</title>${head}<style>.hero{color:var(--color-primary)}</style></head><body><main class="hero"><h1>Head test ${rid}</h1><p>Body.</p></main></body></html>`,
  });
  const warn = (out.warnings || []).join(' ');
  expect(warn).toContain('insecure.example.com');
  expect(warn).toContain('relative/y.css');
  expect(warn).not.toContain('fonts.googleapis.com');
  expect(warn).not.toContain('importmap');

  const { html } = await visit(request, out.url);
  expect(html).toMatch(/href="https:\/\/fonts\.googleapis\.com\/css2\?family=Syne:wght@400;700&(amp;)?display=swap"/); // quoted https
  expect(html).toContain('href="/content/e2e-root.css"'); // quoted root-relative
  expect(html).toContain('rel="preconnect" href="https://fonts.gstatic.com"');
  expect(html).toMatch(/rel=["']preload["'] href=["']\/content\/e2e-font\.woff2["']/); // preload, single quotes
  expect(html).not.toContain('insecure.example.com'); // http
  expect(html).not.toContain('relative/y.css'); // relative
  expect(html).toContain('<script type="importmap">'); // kept: this user may use unfiltered HTML
  await ok(request, 'trash_content', { id: out.id, any_status: true });
});

test('meta descriptions keep words apart', async ({ request }) => {
  const item = await ok(request, 'create_content', {
    type: 'page', title: `Words ${rid}`, publish: true,
    content: '<h2>Welcome to Slate</h2><p>This is your homepage.</p><ul><li>One</li><li>Two</li></ul>',
  });
  const { html } = await visit(request, item.url);
  const desc = (html.match(/<meta name="description" content="([^"]*)"/) || [])[1];
  expect(desc).toBe('Welcome to Slate This is your homepage. One Two');
  expect(html).toContain('"description":"Welcome to Slate This is your homepage. One Two"');
  await ok(request, 'trash_content', { id: item.id, any_status: true });
});

test('plan_site: starter content is not built work; launch lists what is missing', async ({ request }) => {
  const plan = await ok(request, 'plan_site');
  const c = plan.checklist;
  expect(c.pages.have).toHaveProperty('unchanged_starter_pages');
  expect(Array.isArray(c.launch.missing)).toBe(true);
  if (c.launch.missing.length) expect(c.launch.status).not.toBe('done');
});

test('shareable preview link: visitor view, noindex, no cache, revocable', async ({ page, request }) => {
  const draft = await ok(request, 'create_content', { type: 'page', title: `Preview ${rid}`, content: `<p>Secret draft ${rid}</p>` });
  expect(draft.status).toBe('draft');
  const link = draft.share_preview;
  expect(link?.url).toMatch(/\?preview=\d+&token=[a-f0-9]{16}\.[a-f0-9]{64}$/);

  // Not without the token, not with a tampered one.
  expect((await visit(request, link.url.replace(/&token=.*/, ''))).status).toBe(404);
  expect((await visit(request, link.url.slice(0, -4) + '0000')).status).toBe(404);

  const v = await visit(request, link.url);
  expect(v.status).toBe(200);
  expect(v.html).toContain(`Secret draft ${rid}`);
  expect(v.html).toContain('<meta name="robots" content="noindex, nofollow"');
  expect(v.headers['x-robots-tag']).toContain('noindex');
  expect(v.headers['cache-control']).toContain('no-store');

  // A signed-in editor opening the link sees the visitor's page: no admin bar.
  await login(page);
  await page.goto(link.url);
  await expect(page.locator('body')).toContainText(`Secret draft ${rid}`);
  await expect(page.locator('#slate-bar')).toHaveCount(0);

  // The same link comes back while it is fresh; another one on request.
  expect((await ok(request, 'get_content', { id: draft.id })).share_preview.url).toBe(link.url);
  const week = await ok(request, 'create_preview_link', { id: draft.id, hours: 168 });
  expect(week.url).not.toBe(link.url);

  // The editor shows the links; revoking one stops it at once.
  await page.goto(`${BASE}/admin/content/page/${draft.id}`);
  await expect(page.locator('[data-preview-links] [data-preview-link]')).toHaveCount(2);
  const revoked = await ok(request, 'revoke_preview_links', { id: draft.id, link_id: link.link_id, revoke: true });
  expect(revoked.revoked).toBe(1);
  expect((await visit(request, link.url)).status).toBe(404);
  expect((await visit(request, week.url)).status).toBe(200);

  // Trashing the item ends its links.
  const t = await ok(request, 'trash_content', { id: draft.id });
  expect(t.trashed).toBe(true);
  expect((await visit(request, week.url)).status).toBe(404);
});

test('self-hosted fonts: upload, family, @font-face and preload', async ({ request }) => {
  // A WOFF2 header is enough for the server checks; the bytes are not a usable font.
  const bytes = Buffer.concat([Buffer.from('wOF2'), Buffer.alloc(60, 1)]);
  const up = await ok(request, 'upload_media', { data: bytes.toString('base64'), filename: `e2e-font-${rid}.woff2` });
  const mediaId = up.id ?? up.media?.id;
  expect(mediaId).toBeTruthy();
  const notFont = await ok(request, 'upload_media', { data: Buffer.from('hello').toString('base64'), filename: `e2e-text-${rid}.txt` }).catch(() => null);

  const before = await ok(request, 'get_design_system');
  const name = `E2E Font ${rid}`;
  let probe = null;
  try {
    const saved = await ok(request, 'save_font_family', { name, faces: [{ media_id: mediaId, weight: '100 900' }], fallback: 'sans-serif', use_as: ['heading'] });
    expect(saved.fonts.heading).toBe(name);
    expect(saved.family.faces[0].variable).toBe(true);
    if (notFont) {
      const bad = await call(request, 'save_font_family', { name: `${name} bad`, faces: [{ media_id: notFont.id ?? notFont.media?.id }] });
      expect(bad.isError).toBe(true);
    }
    expect((await ok(request, 'get_design_system')).self_hosted_fonts.map((f) => f.name)).toContain(name);

    probe = await ok(request, 'create_content', { type: 'page', title: `Fonts ${rid}`, content: '<p>Type test</p>', publish: true });
    const { html } = await visit(request, probe.url);
    expect(html).toContain(`@font-face{font-family:"${name}"`);
    expect(html).toContain('font-weight:100 900');
    expect(html).toContain('font-display:swap');
    expect(html).toMatch(/<link rel="preload" href="[^"]+\.woff2" as="font" type="font\/woff2" crossorigin>/);
    expect(html).toContain(`--font-heading:"${name}"`);
    expect(html).not.toContain(`family=${name.replace(/ /g, '+')}`); // never asked from Google Fonts

    const refuse = await call(request, 'delete_font_family', { name });
    expect(refuse.isError).toBe(true);
    const del = await ok(request, 'delete_font_family', { name, confirm: true });
    expect(del.roles_reset_to_default).toContain('heading');
    expect((await visit(request, probe.url)).html).not.toContain(`font-family:"${name}"`);
  } finally {
    await call(request, 'delete_font_family', { name, confirm: true });
    await call(request, 'update_design_system', { fonts: { heading: before.fonts.heading, body: before.fonts.body } });
    if (probe) await call(request, 'trash_content', { id: probe.id, any_status: true });
  }
});

test('trash_content: drafts only unless any_status, never the homepage', async ({ request }) => {
  const live = await ok(request, 'create_content', { type: 'page', title: `Live ${rid}`, content: '<p>Live</p>', publish: true });
  const refused = await call(request, 'trash_content', { id: live.id });
  expect(refused.isError).toBe(true);
  expect(refused.content[0].text).toContain('any_status');
  const t = await ok(request, 'trash_content', { id: live.id, any_status: true });
  expect(t.previous_status).toBe('publish');
  expect((await visit(request, live.url)).status).toBe(404);
  const again = await ok(request, 'trash_content', { id: live.id });
  expect(again.trashed).toBe(false);
});

test('header and footer templates: theme pages, designed pages, links by id; menu marks the parent item', async ({ request }) => {
  const list0 = await ok(request, 'list_templates');
  const menus0 = await ok(request, 'list_menus');
  const primaryBefore = menus0.locations.find((l) => l.location === 'primary')?.menu_id || null;
  const made = { templates: [], items: [], menu: null };
  try {
    const about = await ok(request, 'create_content', { type: 'page', title: `About parts ${rid}`, slug: `about-parts-${rid}`, content: '<p>About</p>', publish: true });
    made.items.push(about.id);
    const head = await ok(request, 'save_template', { name: `Header ${rid}`, kind: 'header', target: 'site', enabled: true,
      html: `<header class="e2e-head-${rid}"><a href="{{site.url}}">{{site.name}}</a>{{menu:primary}}</header>`, css: `.e2e-head-${rid}{padding:10px}` });
    made.templates.push(head.id);
    expect(head.kind).toBe('header');
    const foot = await ok(request, 'save_template', { name: `Footer ${rid}`, kind: 'footer', target: 'site', enabled: true,
      html: `<footer class="e2e-foot-${rid}">© {{year}} <a class="e2e-about" href="{{link:${about.id}}}">About</a>{{template:footer}}</footer>` });
    made.templates.push(foot.id);

    const list = await ok(request, 'list_templates');
    expect(list.site_parts.header.map((x) => x.id)).toContain(head.id);
    expect(list.site_parts.footer.map((x) => x.id)).toContain(foot.id);
    expect((await ok(request, 'get_template', { id: foot.id })).html).toContain('{{link:');

    // Theme pages (a page, the 404) use them instead of the theme's own header and footer; the footer never prints itself.
    for (const url of [about.url, `${BASE}/no-such-page-${rid}/`]) {
      const v = await visit(request, url);
      expect(v.html).toContain(`class="e2e-head-${rid}"`);
      expect(v.html.match(new RegExp(`class="e2e-foot-${rid}"`, 'g')).length).toBe(1);
      expect(v.html).toContain(`href="/about-parts-${rid}/"`);
      expect(v.html).toContain(String(new Date().getFullYear()));
      expect(v.html).not.toContain('class="site-header"');
      expect(v.html).not.toContain('class="site-footer"');
    }

    // A designed page places them with tags: the footer inside its last section.
    const page = await ok(request, 'write_page', { title: `Parts page ${rid}`, slug: `parts-page-${rid}`, publish: true,
      html: '<!doctype html><html><head><style>.x{color:red}</style></head><body>{{template:header}}<section class="x"><h1>Parts</h1></section><section class="last"><p>End</p>{{template:footer}}</section></body></html>' });
    made.items.push(page.id);
    const d = (await visit(request, page.url)).html;
    expect(d).toContain(`class="e2e-head-${rid}"`);
    expect(d).toMatch(new RegExp(`<section class="last">[\\s\\S]*class="e2e-foot-${rid}"[\\s\\S]*</section>`));

    // Menus: the item for a section is marked on its pages ("Also current on"), on sub-items and below its address.
    const svc = await ok(request, 'create_content', { type: 'page', title: `Design ${rid}`, slug: `web-design-${rid}`, content: '<p>Design</p>', publish: true });
    made.items.push(svc.id);
    const menu = await ok(request, 'save_menu', { name: `Parts menu ${rid}`, location: 'primary', items: [
      { label: 'Services', type: 'custom', url: `/services-${rid}/`, match: `/web-design-${rid}/` },
      { label: 'Company', type: 'custom', url: '#', children: [{ label: '', type: 'post', object_id: about.id }] },
    ] });
    made.menu = menu.menu.id;
    expect(menu.menu.items[0].match).toBe(`/web-design-${rid}/`);
    const s = (await visit(request, svc.url)).html;
    expect(s).toMatch(new RegExp(`<li class="menu-item current-parent"><a href="/services-${rid}/">`));
    const a = (await visit(request, about.url)).html;
    expect(a).toMatch(/<li class="menu-item current-parent has-children"><a href="#">Company<\/a>/);
    expect(a).toMatch(new RegExp(`<li class="menu-item current"><a href="/about-parts-${rid}/" aria-current="page">`));

    // Display conditions: a second header only on pages under About and on /web-design-…/, never on one child; the most specific wins.
    const child = await ok(request, 'create_content', { type: 'page', title: `Team ${rid}`, slug: `team-${rid}`, parent_id: about.id, content: '<p>Team</p>', publish: true });
    const quiet = await ok(request, 'create_content', { type: 'page', title: `Jobs ${rid}`, slug: `jobs-${rid}`, parent_id: about.id, content: '<p>Jobs</p>', publish: true });
    made.items.push(child.id, quiet.id);
    const special = await ok(request, 'save_template', { name: `Section header ${rid}`, kind: 'header', target: 'site', enabled: true,
      html: `<header class="e2e-section-${rid}">Section</header>`, conditions: { show: [`children:${about.id}`, `url:/web-design-${rid}/*`, 'bogus:1'], hide: [`item:${quiet.id}`] } });
    made.templates.push(special.id);
    expect(special.conditions).toEqual({ show: [`children:${about.id}`, `url:/web-design-${rid}/*`], hide: [`item:${quiet.id}`] });
    expect(special.shows_on).toContain(`Pages under “About parts ${rid}”`);
    expect(special.active).toBe(true);
    expect((await ok(request, 'get_template', { id: head.id })).active).toBe(true); // different conditions: both stay in use
    const header = async (url) => ((await visit(request, url)).html.match(/class="e2e-(head|section)-/) || [])[1];
    expect(await header(child.url)).toBe('section');
    expect(await header(svc.url)).toBe('section');
    expect(await header(quiet.url)).toBe('head');
    expect(await header(about.url)).toBe('head');
    // An item template narrowed to pages under About.
    const tpl = await ok(request, 'save_template', { name: `Under about ${rid}`, kind: 'single', target: 'page', enabled: true,
      html: `<main class="e2e-under-${rid}">{{title}}</main>`, conditions: { show: [`children:${about.id}`, 'front'] } });
    made.templates.push(tpl.id);
    expect(tpl.conditions.show).toEqual([`children:${about.id}`]); // "front" does not fit an item template
    expect((await visit(request, child.url)).html).toContain(`class="e2e-under-${rid}"`);
    expect((await visit(request, about.url)).html).not.toContain(`class="e2e-under-${rid}"`);
  } finally {
    if (made.menu) await ok(request, 'delete_menu', { id: made.menu, confirm: true });
    if (primaryBefore) {
      const m = menus0.menus.find((x) => x.id === primaryBefore);
      if (m) await ok(request, 'save_menu', { id: m.id, name: m.name, location: 'primary', items: m.items });
    }
    for (const id of made.templates) await ok(request, 'delete_template', { id, confirm: true });
    for (const id of made.items) await call(request, 'trash_content', { id, any_status: true });
    expect(Array.isArray(list0.site_parts.header)).toBe(true);
  }
});
