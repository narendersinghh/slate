// SEO report fixes: page numbers past the last page of a listing (and /page/2/ after a single item) are a 404; sitemap
// lastmod is the later of the last edit and the publish moment, term sitemaps and their index entry carry one; srcset
// lists the real widths of the smaller copies ({{image:800|sizes:…}}, {{image_url:800}}); the posts page in the
// breadcrumb of a post; "Page 2: " descriptions; /favicon.ico from the site icon; repeated slashes redirect; robots.txt
// and a custom dashboard address; the private copyright record of media (update_media, bulk_media, list_media; never in
// the REST API or pages); small WebP uploads keep their file; fonts marked "Load early"; the module scanner and JavaScript
// .exec( in PHP strings; schema patterns with several sameAs values.
// Needs a running Slate site: SLATE_URL, SLATE_USER, SLATE_PASS. Changes reading settings, the REST API switch, the site
// icon and the dashboard address for a moment and puts them back.
import { test, expect } from '@playwright/test';
import { deflateSync } from 'node:zlib';

const BASE = process.env.SLATE_URL || 'http://127.0.0.1:8000';
const USER = process.env.SLATE_USER || 'citest';
const PASS = process.env.SLATE_PASS || 'ci-password-123';

test.setTimeout(180_000);
test.describe.configure({ mode: 'serial' });

const rid = Date.now().toString(36).slice(-6);
const type = `e2er${rid}`; // a custom type with an archive, for listings and schema patterns
let key = '';
let seq = 0;
const made = { media: [], content: [], templates: [], terms: [], group: null, ahead: null };

// A 64 × 64 WebP saved at low quality (236 bytes): saved again at the site's quality it would be larger.
const SMALL_WEBP = 'UklGRuQAAABXRUJQVlA4INgAAABwBgCdASpAAEAAP5W40l2/u7YkrBqtm/AyiWxtgfAFCN4+fwm/hTPAc+feYwEJYF8Z0w8XLnHs35/T31gA/ufEVEMFLCHrMy3viKYkgNPx1jSfIiTrpshcqkaAJ6gsR3QpY+z4azA1tw1T8xeBGTvNRkOHoNUwNuQBLtsVRBmZt2mAwRHBCOPGNXT9ZKExtc/BzGwCTpHJ2de/5doIllnMSTqinW9n2CEgWECwkK+MjzrRClZewOuVX8kpzZAjB803VZpTNGP8fTnznKue54vKiv8f2JKQAAA=';

// ---------------------------------------------------------------- helpers

const CRC = Array.from({ length: 256 }, (_, n) => {
  let c = n;
  for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
  return c >>> 0;
});
function crc32(buf) {
  let c = 0xffffffff;
  for (const b of buf) c = CRC[(c ^ b) & 0xff] ^ (c >>> 8);
  return (c ^ 0xffffffff) >>> 0;
}
function chunk(kind, data) {
  const len = Buffer.alloc(4);
  len.writeUInt32BE(data.length);
  const body = Buffer.concat([Buffer.from(kind, 'ascii'), data]);
  const crc = Buffer.alloc(4);
  crc.writeUInt32BE(crc32(body));
  return Buffer.concat([len, body, crc]);
}
/** A w × h RGB PNG with a gradient (made here, so the test needs no image files). */
function png(w, h, seed = 0) {
  const raw = Buffer.alloc((w * 3 + 1) * h);
  for (let y = 0; y < h; y++) {
    const row = y * (w * 3 + 1);
    raw[row] = 0;
    for (let x = 0; x < w; x++) {
      const i = row + 1 + x * 3;
      raw[i] = (x * 255 / w + seed) & 255;
      raw[i + 1] = (y * 255 / h) & 255;
      raw[i + 2] = ((x + y) >> 2) & 255;
    }
  }
  const ihdr = Buffer.alloc(13);
  ihdr.writeUInt32BE(w, 0);
  ihdr.writeUInt32BE(h, 4);
  ihdr[8] = 8; // bit depth
  ihdr[9] = 2; // RGB
  return Buffer.concat([Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]), chunk('IHDR', ihdr), chunk('IDAT', deflateSync(raw)), chunk('IEND', Buffer.alloc(0))]);
}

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

/** A public address as a visitor gets it (no session cookie, redirects not followed). */
async function visit(request, url) {
  const res = await request.get(url.startsWith('http') ? url : `${BASE}${url}`, { headers: { Cookie: '' }, maxRedirects: 0 });
  return { status: res.status(), headers: res.headers(), html: await res.text(), body: await res.body() };
}

const path = (url) => new URL(url).pathname;

/** Current values of settings by key (get_settings groups them by tab and section). */
async function settings(request, keys) {
  const all = {};
  for (const tab of Object.values((await ok(request, 'get_settings')).settings)) {
    for (const rows of Object.values(tab)) for (const r of rows) all[r.key] = r.value;
  }
  return Object.fromEntries(keys.map((k) => [k, all[k] ?? null]));
}

/** The JSON-LD graph of a page. */
function graph(html) {
  const m = html.match(/<script type="application\/ld\+json">(.*?)<\/script>/s);
  expect(m, 'JSON-LD').toBeTruthy();
  return JSON.parse(m[1])['@graph'];
}

const metaDescription = (html) => (html.match(/<meta name="description" content="([^"]*)"/) || [])[1];

async function upload(request, bytes, filename, extra = {}) {
  const up = await ok(request, 'upload_media', { data: bytes.toString('base64'), filename, ...extra });
  made.media.push(up.id);
  return up;
}

async function createItem(request, args) {
  const item = await ok(request, 'create_content', { publish: true, ...args });
  made.content.push(item.id);
  return item;
}

// ---------------------------------------------------------------- setup

test('setup: MCP on, key, a type with an archive, a category and posts', async ({ page, request }) => {
  await login(page);
  await page.goto(`${BASE}/admin/connect-ai`);
  const turnOn = page.locator('button[type=submit][name=enabled][value="1"]');
  if (await turnOn.count()) await turnOn.click();
  await expect(page.locator('button[type=submit][name=enabled][value="0"]')).toHaveCount(1);
  await page.goto(`${BASE}/admin/profile#api-keys`);
  const form = page.locator('#api-keys form[action$="/profile/api-keys"]');
  await form.locator('input[name=name]').fill(`E2E seo report ${rid}`);
  await form.locator('select[name=scope]').selectOption('write');
  await form.locator('button[type=submit]').click();
  key = (await page.locator('#api-keys code.secret').innerText()).trim();
  expect(key).toMatch(/^slt_/);

  // Published with a publish time a little ahead (within a minute it goes live at once): its publish moment is later
  // than its last edit.
  const at = new Date(Date.now() + 30_000).toISOString().replace(/\.\d+Z$/, '+00:00');
  const sch = await ok(request, 'create_content', { type: 'post', title: `Ahead ${rid}`, content: '<p>Soon.</p>', publish_at: at });
  made.content.push(sch.id);
  expect(sch.status).toBe('publish');
  expect(Date.parse(sch.published_at)).toBeGreaterThan(Date.parse(sch.updated_at));
  made.ahead = sch.id;

  await ok(request, 'save_post_type', { slug: type, singular: 'Report item', plural: 'Report items', rewrite: `report-${rid}`, has_archive: true });
  const fg = await ok(request, 'save_field_group', {
    title: `Report fields ${rid}`, post_types: [type], fields: [
      { name: 'wikidata_id', label: 'Wikidata id', type: 'text' },
      { name: 'website', label: 'Website', type: 'url' },
    ],
  });
  made.group = fg.field_group.id;
  const term = await ok(request, 'save_term', { taxonomy: 'category', name: `Report ${rid}`, slug: `report-${rid}`, description: `<p>Everything about report ${rid}.</p>` });
  made.term = term.term ?? term;
  made.terms.push(made.term.id);
  made.posts = [];
  for (let i = 1; i <= 3; i++) {
    made.posts.push(await createItem(request, { type: 'post', title: `Report post ${i} ${rid}`, content: `<p>Post ${i}.</p>`, terms: { category: [made.term.id] } }));
  }
  made.items = [];
  const people = [
    { wikidata_id: 'Q42', website: 'https://example.org/adams' },
    { wikidata_id: '', website: 'https://example.org/no-id' },
    { wikidata_id: '', website: '' },
  ];
  for (const [i, fields] of people.entries()) {
    made.items.push(await createItem(request, { type, title: `Report person ${i + 1} ${rid}`, content: `<p>Person ${i + 1}.</p>`, fields }));
  }
});

// ---------------------------------------------------------------- 1, 5: listing pages and their descriptions

test('listings: page numbers past the last page are a 404; a single item has no page 2; page 2 has its own description', async ({ request }) => {
  const before = await settings(request, ['front_page', 'front_page_id', 'posts_page_id', 'posts_per_page']);
  let home = null;
  const postsPage = await createItem(request, { type: 'page', title: `Report news ${rid}`, content: '<p>News.</p>', seo: { description: `All the news of report ${rid}.` } });
  try {
    if (!(before.front_page === 'page' && Number(before.front_page_id) > 0)) {
      home = await createItem(request, { type: 'page', title: `Report home ${rid}`, content: '<p>Home.</p>' });
    }
    const saved = await ok(request, 'update_settings', { values: {
      front_page: 'page', front_page_id: home ? home.id : Number(before.front_page_id), posts_page_id: postsPage.id, posts_per_page: 2,
    } });
    expect(saved.saved, JSON.stringify(saved.errors)).toBe(true);
    const news = path((await ok(request, 'get_content', { id: postsPage.id, parts: ['content'] })).url);

    // The posts page (at least the 4 posts made here, 2 a page): page 2 is there, page 99 is not.
    expect((await visit(request, news)).status).toBe(200);
    const p2 = await visit(request, `${news}page/2/`);
    expect(p2.status).toBe(200);
    expect(metaDescription(p2.html)).toBe(`Page 2: All the news of report ${rid}.`);
    expect(metaDescription((await visit(request, news)).html)).toBe(`All the news of report ${rid}.`);
    expect((await visit(request, `${news}page/99/`)).status).toBe(404);

    // A category archive with 3 posts, 2 a page.
    const cat = path(made.term.url ?? (await ok(request, 'list_terms', { taxonomy: 'category', search: `Report ${rid}` })).terms[0].url);
    const c1 = await visit(request, cat);
    expect(c1.status).toBe(200);
    expect(metaDescription(c1.html)).toBe(`Everything about report ${rid}.`);
    const c2 = await visit(request, `${cat}page/2/`);
    expect(c2.status).toBe(200);
    expect(metaDescription(c2.html)).toBe(`Page 2: Everything about report ${rid}.`);
    expect((await visit(request, `${cat}page/3/`)).status).toBe(404);
    expect((await visit(request, `${cat}page/99/`)).status).toBe(404);

    // The archive of a custom type.
    expect((await visit(request, `/report-${rid}/`)).status).toBe(200);
    expect((await visit(request, `/report-${rid}/page/2/`)).status).toBe(200);
    expect((await visit(request, `/report-${rid}/page/3/`)).status).toBe(404);

    // One item with /page/2/ after its address: not a second copy of it.
    const single = path(made.posts[0].url);
    expect((await visit(request, single)).status).toBe(200);
    const s2 = await visit(request, `${single}page/2/`);
    expect(s2.status).toBe(404);
    expect(s2.html).not.toContain(`Report post 1 ${rid}</h1>`);
    expect((await visit(request, `${path(made.items[0].url)}page/2/`)).status).toBe(404);
  } finally {
    await call(request, 'update_settings', { values: {
      front_page: before.front_page ?? 'posts', front_page_id: Number(before.front_page_id) || 0, posts_page_id: Number(before.posts_page_id) || 0,
      posts_per_page: Number(before.posts_per_page) || 10,
    } });
  }
});

// ---------------------------------------------------------------- 4: breadcrumbs

test('breadcrumbs: a post shows the posts page between Home and the post', async ({ request }) => {
  const before = await settings(request, ['front_page', 'front_page_id', 'posts_page_id']);
  const postsPage = await createItem(request, { type: 'page', title: `Report blog ${rid}`, content: '<p>Blog.</p>' });
  let home = null;
  try {
    if (!(before.front_page === 'page' && Number(before.front_page_id) > 0)) {
      home = await createItem(request, { type: 'page', title: `Report front ${rid}`, content: '<p>Front.</p>' });
    }
    await ok(request, 'update_settings', { values: { front_page: 'page', front_page_id: home ? home.id : Number(before.front_page_id), posts_page_id: postsPage.id } });
    const blogUrl = (await ok(request, 'get_content', { id: postsPage.id, parts: ['content'] })).url;
    const { html } = await visit(request, made.posts[0].url);
    const list = graph(html).find((n) => n['@type'] === 'BreadcrumbList');
    expect(list, 'BreadcrumbList').toBeTruthy();
    const names = list.itemListElement.map((e) => e.name);
    expect(names).toEqual(['Home', `Report blog ${rid}`, `Report post 1 ${rid}`]);
    expect(list.itemListElement[1].item).toBe(blogUrl);
    expect(list.itemListElement.map((e) => e.position)).toEqual([1, 2, 3]);

    // With the latest posts on the homepage there is no posts page in between.
    await ok(request, 'update_settings', { values: { front_page: 'posts' } });
    const plain = graph((await visit(request, made.posts[0].url)).html).find((n) => n['@type'] === 'BreadcrumbList');
    expect(plain.itemListElement.map((e) => e.name)).toEqual(['Home', `Report post 1 ${rid}`]);
  } finally {
    await call(request, 'update_settings', { values: {
      front_page: before.front_page ?? 'posts', front_page_id: Number(before.front_page_id) || 0, posts_page_id: Number(before.posts_page_id) || 0,
    } });
  }
});

// ---------------------------------------------------------------- 3: picture sizes

test('srcset: real widths of the copies of a portrait picture; {{image:800|sizes:…}} and {{image_url:800}}', async ({ request }) => {
  const portrait = await upload(request, png(960, 1440), `report-portrait-${rid}.png`, { alt: `Portrait ${rid}` });
  expect([portrait.width, portrait.height]).toEqual([960, 1440]);
  const post = await createItem(request, { type: 'post', title: `Report picture ${rid}`, slug: `report-picture-${rid}`, content: '<p>Picture.</p>', featured_media_id: portrait.id });
  const tpl = await ok(request, 'save_template', { name: `Report picture ${rid}`, kind: 'single', target: `post__report-picture-${rid}`, enabled: true,
    html: '<main class="container"><h1>{{title}}</h1><div class="e2e-full">{{image}}</div><div class="e2e-800">{{image:800|sizes:50vw}}</div>'
      + '<p class="e2e-url">{{image_url:800}}</p><p class="e2e-url-big">{{image_url:5000}}</p><div class="e2e-thumb">{{image:thumb}}</div>{{{content}}}</main>' });
  made.templates.push(tpl.id ?? tpl.template?.id);

  const { status, html } = await visit(request, post.url);
  expect(status).toBe(200);
  const img = (cls) => {
    const m = html.match(new RegExp(`<div class="${cls}">\\s*(<img[^>]*>)`));
    expect(m, `${cls} image`).toBeTruthy();
    return Object.fromEntries([...m[1].matchAll(/([a-z-]+)="([^"]*)"/g)].map((a) => [a[1], a[2].replace(/&amp;/g, '&')]));
  };
  const full = img('e2e-full');
  const set = full.srcset.split(/,\s*/).map((s) => s.trim().split(/\s+/));
  const widths = set.map(([, w]) => w);
  // Longest side 400, 800 and 1200 of a 960 × 1440 picture: 267, 533 and 800 wide, then the picture itself.
  expect(widths).toEqual(['267w', '533w', '800w', '960w']);
  expect(full.srcset).not.toContain('400w');
  expect(full.sizes).toBe('(max-width: 800px) 100vw, 800px');
  expect(full.src).toBe(set[3][0]); // the picture itself
  expect(full.width).toBe('960');
  expect(full.height).toBe('1440');
  expect(full.alt).toBe(`Portrait ${rid}`);
  const copy800 = set.find(([, w]) => w === '800w')[0];
  expect(copy800).toMatch(/-1200\.(webp|jpg)$/);
  expect(set.find(([, w]) => w === '533w')[0]).toMatch(/-800\.(webp|jpg)$/);
  expect(set.find(([, w]) => w === '267w')[0]).toMatch(/-thumb\.(webp|jpg)$/);
  // Each copy is a real file, narrower than the picture.
  for (const [u] of set.slice(0, 3)) expect((await request.get(new URL(u, BASE).href)).status(), u).toBe(200);

  // A width picks the smallest copy at least that wide; |sizes sets how wide it shows.
  const w800 = img('e2e-800');
  expect(w800.src).toBe(copy800);
  expect(w800.sizes).toBe('50vw');
  expect(w800.srcset).toBe(full.srcset);
  const url800 = html.match(/<p class="e2e-url">([^<]*)<\/p>/)[1].trim();
  expect(url800).toBe(copy800);
  // Wider than every copy: the picture itself.
  const urlBig = html.match(/<p class="e2e-url-big">([^<]*)<\/p>/)[1].trim();
  expect(urlBig).toBe(set[3][0]);
  // The thumbnail has no srcset.
  const thumb = img('e2e-thumb');
  expect(thumb.src).toMatch(/-thumb\.(webp|jpg)$/);
  expect(thumb.srcset).toBeUndefined();
  made.portrait = portrait;
  made.picturePost = post;
});

// ---------------------------------------------------------------- 10: small WebP

test('a small WebP upload keeps its file', async ({ request }) => {
  const bytes = Buffer.from(SMALL_WEBP, 'base64');
  const up = await upload(request, bytes, `report-small-${rid}.webp`);
  expect(up.mime).toBe('image/webp');
  expect(up.filename).toMatch(/\.webp$/);
  expect([up.width, up.height]).toEqual([64, 64]);
  expect(up.size).toBeLessThanOrEqual(bytes.length);
  const file = await request.get(up.url);
  expect(file.status()).toBe(200);
  expect((await file.body()).length).toBeLessThanOrEqual(bytes.length);
});

// ---------------------------------------------------------------- 9: copyright record

test('media rights: update_media, bulk_media and list_media; never in the REST API or pages', async ({ page, request }) => {
  const m = made.portrait;
  expect(m, 'portrait from the srcset test').toBeTruthy();
  const rights = { source: `https://photos.example.com/${rid}`, author: `Ansel ${rid}`, license: 'CC BY 4.0', checked: '2027-01-02', notes: `Private note ${rid}` };
  const upd = await ok(request, 'update_media', { id: m.id, caption: `Caption ${rid}`, rights });
  expect(upd.updated).toBe(true);
  expect(upd.caption).toBe(`Caption ${rid}`);
  expect(upd.rights).toEqual(rights);

  const listed = (await ok(request, 'list_media', { search: `report-portrait-${rid}` })).items.find((i) => i.id === m.id);
  expect(listed, 'listed').toBeTruthy();
  expect(listed.caption).toBe(`Caption ${rid}`);
  expect(listed.rights).toEqual(rights);

  // Keys not sent keep their value; "" clears one.
  const part = await ok(request, 'update_media', { id: m.id, rights: { license: 'Own photo', notes: '' } });
  expect(part.rights).toEqual({ ...rights, license: 'Own photo', notes: '' });

  // A date that is not YYYY-MM-DD is refused.
  const bad = await call(request, 'update_media', { id: m.id, rights: { checked: '02/01/2027' } });
  expect(bad.isError).toBe(true);
  expect(bad.content[0].text).toContain('YYYY-MM-DD');
  expect((await ok(request, 'list_media', { search: `report-portrait-${rid}` })).items.find((i) => i.id === m.id).rights.checked).toBe('2027-01-02');

  // bulk_media: several items, each saved on its own, errors listed.
  const second = await upload(request, png(120, 80, 40), `report-bulk-${rid}.png`);
  const bulk = await ok(request, 'bulk_media', { items: [
    { id: m.id, alt: `Portrait alt ${rid}`, rights: { license: 'CC0' } },
    { id: second.id, caption: `Bulk caption ${rid}`, rights: { author: `Bulk author ${rid}`, checked: '2026-12-31' } },
    { id: 999999999, alt: 'Nobody' },
    { id: second.id, rights: { checked: 'yesterday' } },
  ] });
  expect(bulk.updated).toEqual([m.id, second.id]);
  expect(bulk.count).toBe(2);
  expect(bulk.errors.map((e) => [e.index, e.id])).toEqual([[2, 999999999], [3, second.id]]);
  expect(bulk.errors[0].error).toContain('999999999');
  expect(bulk.errors[1].error).toContain('YYYY-MM-DD');
  const items = (await ok(request, 'list_media', { search: `report-` })).items;
  const a = items.find((i) => i.id === m.id);
  const b = items.find((i) => i.id === second.id);
  expect(a.alt).toBe(`Portrait alt ${rid}`);
  expect(a.rights.license).toBe('CC0');
  expect(a.rights.author).toBe(`Ansel ${rid}`);
  expect(b.caption).toBe(`Bulk caption ${rid}`);
  expect(b.rights).toMatchObject({ author: `Bulk author ${rid}`, checked: '2026-12-31', source: '', license: '' });

  // Pages never show the record.
  const { html } = await visit(request, made.picturePost.url);
  expect(html).toContain(`Portrait alt ${rid}`);
  for (const secret of [`Ansel ${rid}`, `photos.example.com/${rid}`, 'CC0', `Private note ${rid}`]) expect(html).not.toContain(secret);

  // Nor the REST API (switched on for the check when it is off).
  await login(page);
  await page.goto(`${BASE}/admin/settings/integrations/api`);
  const box = page.locator('input[type=checkbox][name="s[api_enabled]"]');
  const wasOn = await box.isChecked();
  try {
    if (!wasOn) {
      await box.setChecked(true, { force: true });
      await page.click('.save-bar button[type=submit]');
      await expect(page.locator('input[type=checkbox][name="s[api_enabled]"]')).toBeChecked();
    }
    const media = await request.get(`${BASE}/api/v1/media/${m.id}`, { headers: { Authorization: `Bearer ${key}`, Cookie: '' } });
    expect(media.status()).toBe(200);
    const json = await media.json();
    expect(json.id).toBe(m.id);
    expect(json.caption).toBe(`Caption ${rid}`);
    expect(json.rights).toBeUndefined();
    const text = JSON.stringify(json);
    for (const secret of [`Ansel ${rid}`, `photos.example.com/${rid}`, 'CC0']) expect(text).not.toContain(secret);
    const item = await request.get(`${BASE}/api/v1/content/post/${made.picturePost.id}`, { headers: { Authorization: `Bearer ${key}`, Cookie: '' } });
    expect(item.status()).toBe(200);
    const itemJson = await item.json();
    expect(itemJson.featured_media.id).toBe(m.id);
    expect(JSON.stringify(itemJson)).not.toContain(`Ansel ${rid}`);
    expect(itemJson.featured_media.rights).toBeUndefined();
  } finally {
    if (!wasOn) {
      await page.goto(`${BASE}/admin/settings/integrations/api`);
      await page.locator('input[type=checkbox][name="s[api_enabled]"]').setChecked(false, { force: true });
      await page.click('.save-bar button[type=submit]');
      await expect(page.locator('input[type=checkbox][name="s[api_enabled]"]')).not.toBeChecked();
    }
  }
});

// ---------------------------------------------------------------- 6, 7: favicon and repeated slashes

test('/favicon.ico: the site icon as a 48 × 48 icon, a 404 without one', async ({ request }) => {
  const before = (await settings(request, ['site_icon'])).site_icon;
  const icon = await upload(request, png(96, 64, 90), `report-icon-${rid}.png`);
  try {
    const saved = await ok(request, 'update_settings', { values: { site_icon: icon.id } });
    expect(saved.saved, JSON.stringify(saved.errors)).toBe(true);
    const r = await visit(request, '/favicon.ico');
    expect(r.status).toBe(200);
    // A real favicon.ico (written to the site folder, or answered by Slate): an ICO holding one 48 × 48 PNG.
    expect(r.headers['content-type']).toMatch(/^image\/(x-icon|vnd\.microsoft\.icon)/);
    expect([r.body.readUInt16LE(0), r.body.readUInt16LE(2), r.body.readUInt16LE(4)]).toEqual([0, 1, 1]);
    expect([r.body[6], r.body[7]]).toEqual([48, 48]);
    const img = r.body.subarray(r.body.readUInt32LE(18));
    expect(img.subarray(1, 4).toString('ascii')).toBe('PNG');
    expect(img.readUInt32BE(16)).toBe(48); // the middle square of the icon
    expect(img.readUInt32BE(20)).toBe(48);
    await ok(request, 'update_settings', { values: { site_icon: '' } });
    expect((await visit(request, '/favicon.ico')).status).toBe(404);
  } finally {
    await call(request, 'update_settings', { values: { site_icon: before ? Number(before) : '' } });
  }
});

test('repeated slashes: one address, a permanent redirect', async ({ request }) => {
  const p = path(made.posts[1].url);
  const r = await visit(request, `/${p}`);
  expect(r.status).toBe(301);
  expect(new URL(r.headers.location, BASE).pathname).toBe(p);
  // Inside the address too, and the query string stays.
  const inner = p.replace(/\/([^/]+)\/$/, '//$1//');
  const q = await visit(request, `${inner}?utm=${rid}`);
  expect(q.status).toBe(301);
  const to = new URL(q.headers.location, BASE);
  expect(to.pathname).toBe(p);
  expect(to.search).toBe(`?utm=${rid}`);
  expect((await visit(request, p)).status).toBe(200);
});

// ---------------------------------------------------------------- 8: robots.txt and the dashboard address

test('robots.txt: no line naming a custom dashboard address; /admin/ stays with the default', async ({ page, request }) => {
  const def = (await visit(request, '/robots.txt')).html;
  expect(def).toMatch(/^Disallow: \/admin\/$/m);

  await login(page);
  const slug = `desk-${rid}`;
  let current = 'admin';
  try {
    await page.goto(`${BASE}/admin/settings/security/access`);
    await page.fill('form[data-settings-form] input[name="s[security_admin_slug]"]', slug);
    await page.click('.save-bar button[type=submit]');
    current = slug;
    await page.waitForLoadState();
    const txt = (await visit(request, '/robots.txt')).html;
    expect(txt).not.toContain('/admin');
    expect(txt).not.toContain(slug);
    expect(txt).toContain('Disallow: /?s=');
    expect(txt).toMatch(/Sitemap: https?:\/\//);
  } finally {
    if (current !== 'admin') {
      await page.goto(`${BASE}/${slug}/settings/security/access`);
      await page.fill('form[data-settings-form] input[name="s[security_admin_slug]"]', 'admin');
      await page.click('.save-bar button[type=submit]');
      await page.waitForLoadState();
    }
    const back = await page.request.get(`${BASE}/admin/login`, { maxRedirects: 0 });
    expect([200, 302]).toContain(back.status());
  }
  expect((await visit(request, '/robots.txt')).html).toMatch(/^Disallow: \/admin\/$/m);
});

// ---------------------------------------------------------------- 11: fonts marked "Load early"

test('fonts: a face marked preload gets its own preload link', async ({ request }) => {
  const woff2 = (n) => Buffer.concat([Buffer.from('wOF2'), Buffer.alloc(60, n)]);
  const regular = await upload(request, woff2(1), `report-font-regular-${rid}.woff2`);
  const italic = await upload(request, woff2(2), `report-font-italic-${rid}.woff2`);
  const bold = await upload(request, woff2(3), `report-font-bold-${rid}.woff2`);
  const before = await ok(request, 'get_design_system');
  const name = `E2E Report Font ${rid}`;
  try {
    const saved = await ok(request, 'save_font_family', { name, use_as: ['heading'], faces: [
      { media_id: regular.id, weight: '400' },
      { media_id: italic.id, weight: '400', style: 'italic', preload: true },
      { media_id: bold.id, weight: '700' },
    ] });
    expect(saved.fonts.heading).toBe(name);
    const { html } = await visit(request, made.posts[0].url);
    const head = html.slice(0, html.indexOf('</head>'));
    const preloads = [...head.matchAll(/<link rel="preload" href="([^"]+)" as="font" type="font\/woff2" crossorigin>/g)].map((m) => m[1]);
    const file = (u) => u.split('/').pop();
    expect(preloads.map(file)).toContain(file(regular.url)); // the main upright file, always
    expect(preloads.map(file)).toContain(file(italic.url)); // marked "Load early"
    expect(preloads.map(file)).not.toContain(file(bold.url));
    expect(head).toContain(`font-family:"${name}"`);
    expect(head).toContain('font-style:italic');
  } finally {
    await call(request, 'delete_font_family', { name, confirm: true });
    await call(request, 'update_design_system', { fonts: { heading: before.fonts.heading, body: before.fonts.body } });
  }
});

// ---------------------------------------------------------------- 12: module scanner

test('module scanner: JavaScript .exec( in a PHP string is not a shell command; exec( is', async ({ page, request }) => {
  const guide = await ok(request, 'get_module_guide');
  test.skip(guide.mode !== 'review', `create_module ${guide.mode === 'off' ? 'is off' : 'installs straight away'} on this site; the check needs review mode`);
  const manifest = (s) => JSON.stringify({ name: s, version: '1.0.0', description: 'Scanner check' });
  const js = `<?php\nSlate\\Hooks::add('wp_footer', static function (): void {\n    echo '<script>var m = /a(b)/.exec(location.hash); if (m) { console.log(m[1]); }</script>';\n    echo "<script>new RegExp('x').exec(document.title)</script>";\n});\n?>\n<script>/y/.exec('y')</script>\n`;
  const shell = `<?php\nfunction e2e_report_${rid}(): string {\n    return (string)exec('ls');\n}\n`;
  const drafts = [];
  // code_check: findings by capability (an object), [] when there are none.
  try {
    const clean = await ok(request, 'create_module', { slug: `e2e-js-${rid}`, name: `E2E JS ${rid}`, files: { 'module.json': manifest(`E2E JS ${rid}`), 'module.php': js } });
    expect(clean.status).toBe('waiting_for_review');
    drafts.push(clean.review_url);
    expect(Object.values(clean.code_check).map((f) => f.what)).not.toContain('Runs shell commands on the server');
    const risky = await ok(request, 'create_module', { slug: `e2e-sh-${rid}`, name: `E2E shell ${rid}`, files: { 'module.json': manifest(`E2E shell ${rid}`), 'module.php': shell } });
    drafts.push(risky.review_url);
    const hit = Object.values(risky.code_check).find((f) => f.what === 'Runs shell commands on the server');
    expect(hit, JSON.stringify(risky.code_check)).toBeTruthy();
    expect(hit.risk).toBe('high');
    expect(hit.where).toContain('module.php:3');
  } finally {
    await login(page);
    for (const url of drafts) {
      await page.goto(url);
      await page.click('form[action$="/discard"] button');
    }
  }
});

// ---------------------------------------------------------------- schema patterns

test('schema pattern: sameAs from several fields, an empty field drops its value', async ({ request }) => {
  const res = await ok(request, 'set_schema_mapping', { type, schema: 'Person', map: {
    name: '@title', sameAs: '=https://www.wikidata.org/wiki/{field:wikidata_id} | {field:website}',
  } });
  expect(JSON.stringify(res.warnings ?? [])).not.toContain('sameAs');
  const person = async (item) => graph((await visit(request, item.url)).html).find((n) => n['@type'] === 'Person' && n.name === item.title);
  const [full, noId, none] = made.items;
  expect((await person(full)).sameAs).toEqual(['https://www.wikidata.org/wiki/Q42', 'https://example.org/adams']);
  expect((await person(noId)).sameAs).toBe('https://example.org/no-id');
  const empty = await person(none);
  expect(empty, 'Person node without fields').toBeTruthy();
  expect(empty.sameAs).toBeUndefined();
  expect(JSON.stringify(empty)).not.toContain('wikidata.org/wiki/');
});

// ---------------------------------------------------------------- 2: sitemaps 

test('sitemaps: lastmod is the later of edit and publish time; term sitemaps and their index entry have lastmod', async ({ request }) => {
  const sch = await ok(request, 'get_content', { id: made.ahead, parts: ['content'] });
  expect(Date.parse(sch.published_at)).toBeGreaterThan(Date.parse(sch.updated_at));

  const index = (await visit(request, '/sitemap.xml')).html;
  const postMap = index.match(/<sitemap><loc>([^<]*sitemap-post-1\.xml)<\/loc><lastmod>([^<]+)<\/lastmod><\/sitemap>/);
  expect(postMap, 'post sitemap in the index').toBeTruthy();
  const posts = (await visit(request, postMap[1])).html;
  const entry = posts.match(new RegExp(`<url><loc>${sch.url.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}</loc><lastmod>([^<]+)</lastmod>`));
  expect(entry, 'the post in the sitemap').toBeTruthy();
  expect(Date.parse(entry[1])).toBe(Date.parse(sch.published_at)); // not its (earlier) last edit
  expect(Date.parse(postMap[2])).toBeGreaterThanOrEqual(Date.parse(sch.published_at));

  // Term sitemaps: each term with its newest item's change, the index entry with the newest of all.
  const taxEntry = index.match(/<sitemap><loc>([^<]*sitemap-tax-category\.xml)<\/loc>(<lastmod>([^<]+)<\/lastmod>)?<\/sitemap>/);
  expect(taxEntry, 'category sitemap in the index').toBeTruthy();
  expect(taxEntry[3], 'lastmod of the category sitemap').toMatch(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/);
  const tax = (await visit(request, taxEntry[1])).html;
  const urls = [...tax.matchAll(/<url><loc>([^<]+)<\/loc>(?:<lastmod>([^<]+)<\/lastmod>)?<\/url>/g)];
  expect(urls.length).toBeGreaterThan(0);
  for (const u of urls) expect(u[2], `lastmod of ${u[1]}`).toBeTruthy();
  const ours = urls.find((u) => path(u[1]) === path(made.term.url));
  expect(ours, 'our category').toBeTruthy();
  const newest = Math.max(...(await ok(request, 'get_content', { ids: made.posts.map((p) => p.id), parts: ['content'] })).items
    .map((p) => Math.max(Date.parse(p.updated_at), Date.parse(p.published_at))));
  expect(Date.parse(ours[2])).toBe(newest);
  expect(Date.parse(taxEntry[3])).toBe(Math.max(...urls.map((u) => Date.parse(u[2]))));
});

// ---------------------------------------------------------------- clean up (also after a failed test)

test.afterAll(async ({ browser, playwright }) => {
  if (!key) return;
  const request = await playwright.request.newContext();
  const quiet = async (fn) => { try { await fn(); } catch { /* already gone */ } };
  for (const id of made.templates.filter(Boolean)) await quiet(() => call(request, 'delete_template', { id, confirm: true }));
  for (const id of made.content) await quiet(() => call(request, 'trash_content', { id, any_status: true }));
  if (made.group) await quiet(() => call(request, 'delete_field_group', { id: made.group, confirm: true }));
  await quiet(() => call(request, 'delete_post_type', { slug: type, delete_content: true, confirm: true }));
  for (const id of made.terms) await quiet(() => call(request, 'delete_term', { id, confirm: true }));
  await request.dispose();
  if (made.media.length) {
    const page = await browser.newPage();
    await login(page);
    const csrf = (await (await page.request.get(`${BASE}/admin/`)).text()).match(/"csrf":"([a-f0-9]+)"/)[1];
    for (const id of made.media) {
      await page.request.post(`${BASE}/admin/api/media/${id}/delete`, { headers: { 'X-CSRF-Token': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, data: {} });
    }
    await page.close();
  }
});
