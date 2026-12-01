// End-to-end: reusable components (global sections) and reusable loop items.
// A component is saved over MCP and placed on two designed pages with their own content; a design change reaches both
// pages while their texts stay; slot content is edited with edit_page (design changes to a placement are refused); a
// repeating group's card is saved as an item component and shared with a group on another page; templates use
// {{component:…}}; the dashboard screen lists, edits and deletes components; read-only keys and deletes without confirm fail.
// Needs a running Slate site: SLATE_URL, SLATE_USER, SLATE_PASS.
import { test, expect } from '@playwright/test';

const BASE = process.env.SLATE_URL || 'http://127.0.0.1:8000';
const USER = process.env.SLATE_USER || 'citest';
const PASS = process.env.SLATE_PASS || 'ci-password-123';

test.setTimeout(120_000);
test.describe.configure({ mode: 'serial' });

const rid = Date.now().toString(36).slice(-6);
const CTA = `e2e-cta-${rid}`;
const CARD = `e2e-card-${rid}`;
const keys = {};
const made = {};

async function login(page) {
  await page.goto(`${BASE}/admin/login`);
  await page.fill('input[name=login]', USER);
  await page.fill('input[name=password]', PASS);
  await page.click('button[type=submit]');
  await expect(page).toHaveURL(/\/admin\/?$/);
}

async function createKey(page, name, scope) {
  await page.goto(`${BASE}/admin/profile#api-keys`);
  const form = page.locator('#api-keys form[action$="/profile/api-keys"]');
  await form.locator('input[name=name]').fill(name);
  await form.locator('select[name=scope]').selectOption(scope);
  await form.locator('button[type=submit]').click();
  return (await page.locator('#api-keys code.secret').innerText()).trim();
}

let seq = 0;
async function tool(request, name, args = {}, key = keys.write) {
  const res = await request.post(`${BASE}/api/mcp`, {
    headers: { Authorization: `Bearer ${key}`, 'Content-Type': 'application/json', Cookie: '' },
    data: { jsonrpc: '2.0', id: ++seq, method: 'tools/call', params: { name, arguments: args } },
  });
  expect(res.status(), `${name} HTTP status`).toBe(200);
  const r = await res.json();
  if (r.error) return { error: r.error };
  const text = r.result.content[0].text;
  return r.result.isError ? { isError: true, text } : { data: r.result.structuredContent, text };
}

async function ok(request, name, args = {}) {
  const r = await tool(request, name, args);
  expect(r.error, `${name}: ${JSON.stringify(r.error)}`).toBeUndefined();
  expect(r.isError, `${name}: ${r.text}`).toBeFalsy();
  return r.data;
}

async function visit(request, url) {
  const res = await request.get(url, { headers: { Cookie: '' } });
  expect(res.status(), url).toBe(200);
  return res.text();
}

const doc = (body, css = '') => `<!doctype html><html><head><style>${css}</style></head><body>${body}</body></html>`;

test('setup: MCP on, a read & write and a read-only key', async ({ page }) => {
  await login(page);
  await page.goto(`${BASE}/admin/connect-ai`);
  const turnOn = page.locator('button[type=submit][name=enabled][value="1"]');
  if (await turnOn.count()) await turnOn.click();
  keys.write = await createKey(page, `E2E components write ${rid}`, 'write');
  keys.read = await createKey(page, `E2E components read ${rid}`, 'read');
  expect(keys.write).toMatch(/^slt_/);
});

test('a section component placed on two pages follows design changes, each page keeps its content', async ({ request }) => {
  const saved = await ok(request, 'save_component', {
    name: CTA, label: `CTA ${rid}`,
    html: `<section class="cta-band"><h2 data-slot="title">Ready to start?</h2><p data-slot="text">Default text</p>`
      + `<a class="btn" data-slot="button" href="/contact/">Talk to us</a><small class="cta-note">Design v1</small></section>`,
    css: '& { padding: 40px; } .cta-band h2 { color: rgb(1, 2, 3); } p { margin: 0; }',
  });
  expect(saved.created).toBe(true);
  expect(Object.keys(saved.slots)).toEqual(['title', 'text', 'button']);
  expect(saved.slots.button.type).toBe('link');
  expect(saved.example_placement).toContain(`data-component="${CTA}"`);

  const listed = await ok(request, 'list_components');
  expect(listed.components.map((c) => c.name)).toContain(CTA);

  // Two pages: one fills every slot, one only the title (the rest keeps the defaults).
  made.a = await ok(request, 'write_page', {
    title: `Components A ${rid}`, slug: `components-a-${rid}`, publish: true,
    html: doc(`<main><h1>Page A ${rid}</h1><div data-component="${CTA}"><h2 data-slot="title">Grow with A ${rid}</h2>`
      + `<p data-slot="text">Text of A ${rid}</p><a data-slot="button" href="/start-a/">Start A</a><span>ignored markup</span></div></main>`),
  });
  made.b = await ok(request, 'write_page', {
    title: `Components B ${rid}`, slug: `components-b-${rid}`, publish: true,
    html: doc(`<main><h1>Page B ${rid}</h1><slate-component name="${CTA}"><h2 data-slot="title">Grow with B ${rid}</h2></slate-component></main>`),
  });

  let a = await visit(request, made.a.url);
  expect(a).toContain(`Grow with A ${rid}`);
  expect(a).toContain(`Text of A ${rid}`);
  expect(a).toContain('href="/start-a/"');
  expect(a).toContain('Design v1');
  expect(a).not.toContain('ignored markup');
  expect(a).toMatch(new RegExp(`\\[data-component="${CTA}"\\]\\.cta-band h2\\{ color: rgb\\(1, 2, 3\\)`)); // scoped CSS in the head
  let b = await visit(request, made.b.url);
  expect(b).toContain(`Grow with B ${rid}`);
  expect(b).toContain('Default text');

  // Change the design: a new wrapper, a new slot. Both pages follow; their texts stay.
  const v2 = await ok(request, 'save_component', {
    name: CTA,
    html: `<section class="cta-band cta-v2"><div class="cta-inner"><h2 data-slot="title">Ready?</h2><p data-slot="text">Default text</p>`
      + `<p data-slot="extra">Extra default</p><a class="btn" data-slot="button" href="/contact/">Talk to us</a><small class="cta-note">Design v2</small></div></section>`,
  });
  expect(v2.pages_updated).toBeGreaterThanOrEqual(2);
  a = await visit(request, made.a.url);
  expect(a).toContain('Design v2');
  expect(a).not.toContain('Design v1');
  expect(a).toContain('cta-inner');
  expect(a).toContain(`Grow with A ${rid}`);
  expect(a).toContain(`Text of A ${rid}`);
  expect(a).toContain('Extra default');
  b = await visit(request, made.b.url);
  expect(b).toContain('Design v2');
  expect(b).toContain(`Grow with B ${rid}`);

  const comp = await ok(request, 'get_component', { name: CTA });
  expect(comp.pages.map((p) => p.id).sort()).toEqual([made.a.id, made.b.id].sort());
  expect(comp.versions).toBe(1);
});

test('placement content is edited by id; its design is not', async ({ request }) => {
  const st = await ok(request, 'get_page_structure', { id: made.a.id });
  const pl = st.components.find((c) => c.component === CTA);
  expect(pl).toBeTruthy();
  expect(pl.slots.title.text).toBe(`Grow with A ${rid}`);
  expect(pl.slots.extra.id).toMatch(/^e\d+$/); // the new slot became editable when the design changed
  // Parts of the design have no id.
  expect(st.elements.find((e) => (e.text || '').includes('Design v2'))).toBeUndefined();

  await ok(request, 'edit_page', { id: made.a.id, ops: [
    { op: 'text', id: pl.slots.title.id, html: `Edited title ${rid}` },
    { op: 'text', id: pl.slots.extra.id, html: `Extra of A ${rid}` },
    { op: 'attr', id: pl.slots.button.id, name: 'href', value: '/edited/' },
  ] });
  const a = await visit(request, made.a.url);
  expect(a).toContain(`Edited title ${rid}`);
  expect(a).toContain(`Extra of A ${rid}`);
  expect(a).toContain('href="/edited/"');
  expect(await visit(request, made.b.url)).not.toContain(`Edited title ${rid}`);

  const style = await tool(request, 'edit_page', { id: made.a.id, ops: [{ op: 'style', id: pl.slots.title.id, style: { color: 'red' } }] });
  expect(style.isError).toBe(true);
  expect(style.text).toMatch(/comes from the component/);

  // Undo the design change: the pages go back to v1 and keep their content.
  await ok(request, 'undo_component', { name: CTA });
  const back = await visit(request, made.a.url);
  expect(back).toContain('Design v1');
  expect(back).toContain(`Edited title ${rid}`);
});

test('a loop item saved as a component is shared by repeating groups on two pages', async ({ request }) => {
  const cards = (who) => [1, 2, 3].map((n) => `<article class="tcard"><img src="/p${n}.jpg" alt="${who} ${n}"><h3>${who} person ${n}</h3><p>${who} role ${n}</p></article>`).join('');
  const css = '.tgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}.tcard{padding:12px;border:1px solid #ddd}.tcard h3{margin:0}';
  made.team1 = await ok(request, 'write_page', { title: `Team one ${rid}`, slug: `team-one-${rid}`, publish: true, html: doc(`<section><div class="tgrid">${cards('One')}</div></section>`, css) });
  made.team2 = await ok(request, 'write_page', { title: `Team two ${rid}`, slug: `team-two-${rid}`, publish: true, html: doc(`<section><div class="tgrid">${cards('Two')}</div></section>`, '') });

  const s1 = await ok(request, 'get_page_structure', { id: made.team1.id });
  expect(s1.loops.length).toBe(1);
  await ok(request, 'edit_page', { id: made.team1.id, ops: [{ op: 'loop_component', id: s1.loops[0].id, save_as: CARD, label: `Team card ${rid}` }] });
  const card = await ok(request, 'get_component', { name: CARD });
  expect(card.kind).toBe('item');
  expect(card.css).toContain('.tcard');
  expect(card.pages.map((p) => p.id)).toContain(made.team1.id);

  const s2 = await ok(request, 'get_page_structure', { id: made.team2.id });
  await ok(request, 'edit_page', { id: made.team2.id, ops: [{ op: 'loop_component', id: s2.loops[0].id, component: CARD }] });
  const after2 = await ok(request, 'get_page_structure', { id: made.team2.id });
  expect(after2.components.filter((c) => c.component === CARD).length).toBe(3);
  expect(after2.components[0].loop).toBe(s2.loops[0].id);

  // One design change, both groups follow, each keeps its people.
  const html = card.html.replace('<h3', '<span class="badge">Team v2</span><h3');
  await ok(request, 'save_component', { name: CARD, html });
  const p1 = await visit(request, made.team1.url);
  const p2 = await visit(request, made.team2.url);
  // Count the cards' markup: the page text (with "Team v2") also feeds the meta / Open Graph descriptions in the head.
  const badges = (h) => (h.match(/<span class="badge">Team v2<\/span>/g) || []).length;
  expect(badges(p1)).toBe(3);
  expect(badges(p2)).toBe(3);
  expect(p1).toContain('One person 2');
  expect(p2).toContain('Two person 3');
  expect(p2).toContain('.tcard'); // the card's CSS came along to the page without it

  // Items of a shared group can still be duplicated.
  await ok(request, 'edit_page', { id: made.team2.id, ops: [{ op: 'loop', id: s2.loops[0].id, action: 'duplicate', index: 0 }] });
  expect(badges(await visit(request, made.team2.url))).toBe(4);
});

test('templates place components with {{component:…}}', async ({ request }) => {
  const page = await ok(request, 'create_content', { type: 'page', title: `Tpl page ${rid}`, slug: `tpl-page-${rid}`, content: '<p>Body</p>', publish: true });
  const tpl = await ok(request, 'save_template', { kind: 'single', target: `page__tpl-page-${rid}`, enabled: true,
    html: `<main>{{component:${CTA} title="From template ${rid}"}}{{#component name=${CTA}}}<h2 data-slot="title">{{title}}</h2>{{/component}}</main>` });
  const html = await visit(request, page.url);
  expect(html).toContain(`From template ${rid}`);
  expect(html).toContain(`<h2 data-slot="title"`);
  expect(html).toContain(`Tpl page ${rid}`);
  expect(html).toContain(`data-component-css="${CTA}"`);
  const comp = await ok(request, 'get_component', { name: CTA });
  expect(comp.templates.map((t) => t.id)).toContain(tpl.id);
  await ok(request, 'delete_template', { id: tpl.id, confirm: true });
});

test('safety: read-only key, confirm for delete, invalid designs', async ({ request }) => {
  const ro = await tool(request, 'save_component', { name: `e2e-ro-${rid}`, html: '<div>x</div>' }, keys.read);
  expect(ro.isError).toBe(true);
  expect(ro.text).toMatch(/read-only/);
  const del = await tool(request, 'delete_component', { name: CTA });
  expect(del.isError).toBe(true);
  expect(del.text).toMatch(/confirm/);
  const nested = await tool(request, 'save_component', { name: `e2e-bad-${rid}`, html: '<div><p data-slot="a"><b data-slot="b">x</b></p></div>' });
  expect(nested.isError).toBe(true);
  const dup = await tool(request, 'save_component', { name: `e2e-bad-${rid}`, html: '<div><p data-slot="a">1</p><p data-slot="a">2</p></div>' });
  expect(dup.isError).toBe(true);
});

test('dashboard: list, create, see slots and usage, delete with confirmation', async ({ page, request }) => {
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('dialog', (d) => d.accept());
  await login(page);
  await page.goto(`${BASE}/admin/components`);
  await expect(page.locator(`[data-component-row="${CTA}"]`)).toBeVisible();

  await page.goto(`${BASE}/admin/components/new`);
  const name = `e2e-ui-${rid}`;
  await page.fill('#cmp-label', `UI band ${rid}`);
  await page.fill('#cmp-name', name);
  await page.fill('#cmp-html', '<div class="ui-band"><h2 data-slot="heading">Hello</h2><img data-slot="photo" src="/x.jpg" alt=""></div>');
  await page.fill('#cmp-css', '& { padding: 8px }');
  await page.click('[data-component-form] button[type=submit]');
  await expect(page).toHaveURL(new RegExp(`/admin/components/${name}$`));
  await expect(page.locator('[data-component-slots] tbody tr')).toHaveCount(2);
  await expect(page.locator('[data-component-preview]')).toBeVisible();
  await expect(page.frameLocator('[data-component-preview]').locator('h2')).toHaveText('Hello');

  // A mistake is explained and the typed design is kept.
  await page.fill('#cmp-html', '<div><p data-slot="x">1</p><p data-slot="x">2</p></div>');
  await page.click('[data-component-form] button[type=submit]');
  await expect(page.locator('.alert, .toast, [role=alert]').first()).toContainText(/used twice/);
  await expect(page.locator('#cmp-html')).toHaveValue(/data-slot="x"/);

  // The section component shows where it is used.
  await page.goto(`${BASE}/admin/components/${CTA}`);
  await expect(page.locator('[data-component-usage]')).toContainText(`Components A ${rid}`);

  await page.goto(`${BASE}/admin/components/${name}`);
  await page.click('button:has-text("Delete component")');
  await expect(page).toHaveURL(/\/admin\/components$/);
  await expect(page.locator(`[data-component-row="${name}"]`)).toHaveCount(0);
  expect(errors).toEqual([]);

  // Cleanup over MCP (confirm: true).
  for (const n of [CTA, CARD]) await ok(request, 'delete_component', { name: n, confirm: true });
  const left = await ok(request, 'list_components');
  expect(left.components.map((c) => c.name)).not.toContain(CTA);
});
