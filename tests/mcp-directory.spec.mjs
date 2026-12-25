// Directory sites: true/false and number filters in {{#query}}, limit=all, designed pages get the heading styles, terms
// given by name reuse a term whose slug differs, bulk_content, the save_site_plan step names, the searchable {{#list}}
// block (synonyms, misspellings, chips, page numbers) and the link checker for URL fields.
// Needs a running Slate site: SLATE_URL, SLATE_USER, SLATE_PASS. The link check needs the fixtures server on 127.0.0.1:8191
// and bin/ci-import (as in CI).
import { test, expect } from '@playwright/test';

const BASE = process.env.SLATE_URL || 'http://127.0.0.1:8000';
const USER = process.env.SLATE_USER || 'citest';
const PASS = process.env.SLATE_PASS || 'ci-password-123';
const FIXTURES = process.env.SLATE_FIXTURES_URL || 'http://127.0.0.1:8191';

test.setTimeout(240_000);
test.describe.configure({ mode: 'serial' });

const rid = Date.now().toString(36).slice(-6);
const type = `lst${rid}`;
const topic = `topic${rid}`;
const region = `region${rid}`;
let key = '';
let seq = 0;
const made = { pages: [], items: [], templates: [] };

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

async function visit(request, url) {
  const res = await request.get(url.startsWith('http') ? url : BASE + url, { headers: { Cookie: '' } });
  return { status: res.status(), html: await res.text() };
}

/** A published designed page around a template snippet; returns its HTML as a visitor sees it. */
async function snippet(request, html) {
  const p = await ok(request, 'write_page', { title: `Snippet ${rid} ${++seq}`, publish: true,
    html: `<!doctype html><html><head><title>S</title></head><body><main><h2>Results</h2>${html}</main></body></html>` });
  made.pages.push(p.id);
  return (await visit(request, p.url)).html;
}

test('setup: MCP on, key, a listing type with 60 items', async ({ page, request }) => {
  await login(page);
  await page.goto(`${BASE}/admin/connect-ai`);
  const turnOn = page.locator('button[type=submit][name=enabled][value="1"]');
  if (await turnOn.count()) await turnOn.click();
  await expect(page.locator('button[type=submit][name=enabled][value="0"]')).toHaveCount(1);
  await page.goto(`${BASE}/admin/profile#api-keys`);
  const form = page.locator('#api-keys form[action$="/profile/api-keys"]');
  await form.locator('input[name=name]').fill(`E2E directory ${rid}`);
  await form.locator('select[name=scope]').selectOption('write');
  await form.locator('button[type=submit]').click();
  key = (await page.locator('#api-keys code.secret').innerText()).trim();
  expect(key).toMatch(/^slt_/);

  await ok(request, 'save_post_type', { slug: type, singular: 'Listing', plural: 'Listings', rewrite: `listings-${rid}` });
  await ok(request, 'save_taxonomy', { slug: topic, singular: 'Topic', plural: 'Topics', post_types: [type] });
  await ok(request, 'save_taxonomy', { slug: region, singular: 'Region', plural: 'Regions', post_types: [type] });
  const fg = await ok(request, 'save_field_group', {
    title: `Listing details ${rid}`, post_types: [type], fields: [
      { name: 'popular', label: 'Popular', type: 'toggle' },
      { name: 'rating', label: 'Rating', type: 'number' },
      { name: 'website', label: 'Website', type: 'url' },
    ],
  });
  made.group = fg.field_group.id;
  // A term whose slug differs from its name: items naming it must reuse it.
  const farm = await ok(request, 'save_term', { taxonomy: topic, name: 'Farming and animals', slug: 'farming' });
  made.farm = farm.term?.id ?? farm.id;
});

test('bulk_content creates and updates many items in one call, with errors per item', async ({ request }) => {
  const items = [];
  for (let i = 1; i <= 60; i++) {
    items.push({
      type, title: `Place ${String(i).padStart(2, '0')} ${rid}`, content: `<p>Number ${i}.</p>`, publish: true,
      fields: { popular: i % 3 === 0, rating: i % 5 },
      terms: { [topic]: [i % 2 ? 'Farming and animals' : 'Plumbing'], [region]: [i % 4 < 2 ? 'North' : 'South'] },
    });
  }
  const first = await ok(request, 'bulk_content', { items: items.slice(0, 50) });
  expect(first.created).toBe(50);
  expect(first.failed).toBe(0);
  const second = await ok(request, 'bulk_content', {
    items: [...items.slice(50), { type: `missing-${rid}`, title: 'No such type' }],
  });
  expect(second.created).toBe(10);
  expect(second.failed).toBe(1);
  const bad = second.results.find((r) => !r.ok);
  expect(bad.index).toBe(10);
  expect(bad.error).toBeTruthy();
  made.items = [...first.results, ...second.results].filter((r) => r.ok).map((r) => r.id);

  // Updates by id in the same tool.
  const up = await ok(request, 'bulk_content', {
    items: [{ id: made.items[0], title: `Plumber One ${rid}` }, { id: made.items[1], fields: { website: `${FIXTURES}/sample-site/index.html` } }],
  });
  expect(up.updated).toBe(2);
  // Over the limit is refused before anything is saved.
  const many = Array.from({ length: 101 }, (_, i) => ({ type, title: `Too many ${i}` }));
  const res = await request.post(`${BASE}/api/mcp`, {
    headers: { Authorization: `Bearer ${key}`, 'Content-Type': 'application/json', Cookie: '' },
    data: { jsonrpc: '2.0', id: ++seq, method: 'tools/call', params: { name: 'bulk_content', arguments: { items: many } } },
  });
  expect((await res.json()).error?.message).toContain('max 100');
});

test('a term given by name reuses the term whose slug differs', async ({ request }) => {
  const terms = await ok(request, 'list_terms', { taxonomy: topic });
  const list = terms.terms || terms.items || terms;
  const farming = list.filter((t) => t.name === 'Farming and animals');
  expect(farming).toHaveLength(1);
  expect(farming[0].slug).toBe('farming');
  expect(list.some((t) => t.slug === 'farming-and-animals')).toBe(false);
  expect(farming[0].count).toBe(30);
});

test('{{#query}} filters true/false and number fields on every database', async ({ request }) => {
  const count = async (args) => {
    const html = await snippet(request, `<ul class="q">{{#query type=${type} limit=all ${args}}}<li>{{title}}</li>{{/query}}</ul>`);
    return (html.match(/<ul class="q">([\s\S]*?)<\/ul>/)[1].match(/<li[ >]/g) || []).length;
  };
  expect(await count('field=popular value=1')).toBe(20);
  expect(await count('field=popular value=true')).toBe(20);
  expect(await count('field=popular value=yes')).toBe(20);
  expect(await count('field=popular value=0')).toBe(40);
  expect(await count('field=popular value=1 op=ne')).toBe(40);
  expect(await count('field=rating value=3')).toBe(12);
  expect(await count('field=rating value=3 op=gte')).toBe(24);
  // limit=all goes past the old cap of 50.
  expect(await count('')).toBe(60);
});

test('designed pages get the heading styles at zero specificity', async ({ request }) => {
  const ds = await ok(request, 'get_design_system');
  made.applyBefore = ds.apply_elements ?? ds.design_system?.apply_elements ?? false;
  await ok(request, 'update_design_system', { apply_elements: true });
  const p = await ok(request, 'write_page', {
    title: `Designed ${rid}`, publish: true,
    html: `<!doctype html><html><head><title>D</title><style>.hero{padding:var(--section-space) 0}</style></head><body><h1 class="hero">Hi ${rid}</h1></body></html>`,
  });
  made.pages.push(p.id);
  const { html } = await visit(request, p.url);
  expect(html).toMatch(/:where\(h1,\s*\.h1\)\s*\{[^}]*font:\s*var\(--type-h1\)/);
});

test('save_site_plan names the allowed step names', async ({ request }) => {
  const res = await request.post(`${BASE}/api/mcp`, {
    headers: { Authorization: `Bearer ${key}`, 'Content-Type': 'application/json', Cookie: '' },
    data: { jsonrpc: '2.0', id: ++seq, method: 'tools/list' },
  });
  const tool = (await res.json()).result.tools.find((t) => t.name === 'save_site_plan');
  for (const s of ['plan', 'design_system', 'content_model', 'templates', 'pages', 'launch']) expect(tool.description).toContain(s);
  const steps = JSON.stringify(tool.inputSchema);
  expect(steps).toContain('"steps"');
  expect(steps).toContain('content_model');
});

test('{{#list}}: search with synonyms and misspellings, chips with counts, page numbers', async ({ request }) => {
  await ok(request, 'update_settings', { values: { search_synonyms: 'plumber, plumbing, pipes', search_misspellings: 'plumbr = plumber', search_suggest: true } });
  const tpl = `{{#list type=${type} per_page=12 filters=${topic},${region} placeholder="Search places"}}<article class="it">{{title}}</article>{{else}}<p class="none">Nothing matches.</p>{{/list}}`;
  const p = await ok(request, 'write_page', { title: `Directory ${rid}`, publish: true,
    html: `<!doctype html><html><head><title>Directory</title></head><body><main class="container">${tpl}</main></body></html>` });
  made.pages.push(p.id);
  const items = (html) => (html.match(/<article class="it"/g) || []).length;

  let { html } = await visit(request, p.url);
  expect(html).toContain('placeholder="Search places"');
  expect(items(html)).toBe(12);
  expect(html).toMatch(/60 listings/);
  expect(html).toContain('class="pagination');
  expect(html).toMatch(/href="[^"]*\?pg=5#list"/);
  expect(html).toMatch(/Farming and animals <span class="sl-chip-count">30<\/span>/);

  // Page 5 holds the last 12.
  ({ html } = await visit(request, `${p.url}?pg=5`));
  expect(items(html)).toBe(12);

  // A chip narrows the list, and the other row's counts follow it.
  ({ html } = await visit(request, `${p.url}?${topic}=farming`));
  expect(html).toMatch(/30 listings/);
  expect(html).toMatch(/North <span class="sl-chip-count">15<\/span>/);
  ({ html } = await visit(request, `${p.url}?${topic}=farming&${region}=north`));
  expect(html).toMatch(/15 listings/);

  // "Plumber One" is found by its own word, by a synonym (pipes) and through a misspelling (plumbr).
  for (const q of ['plumber', 'pipes', 'plumbr']) {
    ({ html } = await visit(request, `${p.url}?q=${q}`));
    expect(html, q).toContain(`Plumber One ${rid}`);
  }
  // Items in the term "Plumbing" match the synonym plumber too (term names are searched): 30 of them plus "Plumber One".
  ({ html } = await visit(request, `${p.url}?q=plumber`));
  expect(html).toMatch(/31 listings for “plumber”/);
  expect(html).toMatch(/Plumbing <span class="sl-chip-count">30<\/span>/);
  expect(html).toContain('?q=plumber&amp;pg=2#list');

  // A typo nothing lists: the closest title word is used, and said so.
  ({ html } = await visit(request, `${p.url}?q=plaec`));
  expect(html).toContain('Showing');
  expect(html).toContain('“place”');
  expect(items(html)).toBe(12);

  // Nothing at all: the {{else}} part. A field's own name matches no item (fields are stored with their names).
  for (const q of ['zzqqxx', 'popular']) {
    ({ html } = await visit(request, `${p.url}?q=${q}`));
    expect(html, q).toContain('Nothing matches.');
  }
  // Search and chips together, and the search box keeps the chip.
  ({ html } = await visit(request, `${p.url}?q=place&${region}=south`));
  expect(html).toMatch(/30 listings for “place”/);
  expect(html).toContain(`<input type="hidden" name="${region}" value="south">`);
});

test('link checker: broken URL fields are listed with the items using them', async ({ request, page }) => {
  await ok(request, 'bulk_content', {
    items: [
      { id: made.items[2], fields: { website: `${FIXTURES}/missing-${rid}.html` } },
      { id: made.items[3], fields: { website: `${FIXTURES}/missing-${rid}.html` } },
    ],
  });
  const out = await ok(request, 'list_broken_links', { check: true });
  expect(out.summary.links).toBeGreaterThanOrEqual(2);
  const broken = out.broken.find((b) => b.url === `${FIXTURES}/missing-${rid}.html`);
  expect(broken, JSON.stringify(out)).toBeTruthy();
  expect(broken.problem).toBe('HTTP 404');
  expect(broken.items.map((i) => i.id).sort()).toEqual([made.items[2], made.items[3]].sort());
  expect(out.broken.some((b) => b.url.endsWith('/sample-site/index.html'))).toBe(false);

  // The report in SEO › Broken links.
  await login(page);
  await page.goto(`${BASE}/admin/settings/seo/links`);
  await expect(page.locator('[data-broken-links]')).toContainText(`missing-${rid}.html`);
  await expect(page.locator('[data-broken-links]')).toContainText(`Place 03 ${rid}`);
  await page.getByRole('button', { name: 'Check now' }).click();
  await expect(page.locator('.flash, .toast, [role=status]').first()).toContainText(/Checked \d+ links/);
});

test('cleanup', async ({ request }) => {
  await ok(request, 'update_settings', { values: { search_synonyms: '', search_misspellings: '' } });
  if (made.applyBefore !== undefined) await ok(request, 'update_design_system', { apply_elements: made.applyBefore });
  for (const id of [...made.pages, ...made.items]) await call(request, 'trash_content', { id, any_status: true });
  if (made.group) await call(request, 'delete_field_group', { id: made.group, confirm: true });
  await call(request, 'delete_taxonomy', { slug: topic, confirm: true });
  await call(request, 'delete_taxonomy', { slug: region, confirm: true });
  await call(request, 'delete_post_type', { slug: type, confirm: true });
});
