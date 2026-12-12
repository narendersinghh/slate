// Robots meta output (defaults, the type default, an item's own setting with the site-wide switch off, the site-wide switch on),
// the SEO › Indexing warning with its bulk reset, the reset_robots_overrides tool and search and replace of links (replace_urls).
// Needs a running Slate site: SLATE_URL, SLATE_USER, SLATE_PASS.
import { test, expect } from '@playwright/test';

const BASE = process.env.SLATE_URL || 'http://127.0.0.1:8000';
const USER = process.env.SLATE_USER || 'citest';
const PASS = process.env.SLATE_PASS || 'ci-password-123';

test.setTimeout(180_000);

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

async function createKey(page) {
  // The MCP server is off on a new site: switch it on (AI › Connect AI apps).
  await page.goto(`${BASE}/admin/connect-ai`);
  const turnOn = page.locator('button[type=submit][name=enabled][value="1"]');
  if (await turnOn.count()) {
    await turnOn.click();
  }
  await expect(page.locator('button[type=submit][name=enabled][value="0"]')).toHaveCount(1);
  await page.goto(`${BASE}/admin/profile#api-keys`);
  const form = page.locator('#api-keys form[action$="/profile/api-keys"]');
  await form.locator('input[name=name]').fill(`E2E robots ${rid}`);
  await form.locator('select[name=scope]').selectOption('write');
  await form.locator('button[type=submit]').click();
  return (await page.locator('#api-keys code.secret').innerText()).trim();
}

/** Call an MCP tool and return its structured result (fails the test on any error). */
async function ok(request, name, args = {}) {
  const res = await request.post(`${BASE}/api/mcp`, {
    headers: { Authorization: `Bearer ${key}`, 'Content-Type': 'application/json', Cookie: '' },
    data: { jsonrpc: '2.0', id: ++seq, method: 'tools/call', params: { name, arguments: args } },
  });
  expect(res.status(), `${name} HTTP status`).toBe(200);
  const r = await res.json();
  expect(r.error, `${name}: ${JSON.stringify(r.error)}`).toBeUndefined();
  expect(r.result.isError, `${name}: ${r.result.content?.[0]?.text}`).toBeFalsy();
  return r.result.structuredContent;
}

/** The robots meta tag of a public page, as a visitor sees it. */
async function robots(request, url) {
  const html = await (await request.get(url, { headers: { Cookie: '' } })).text();
  return (html.match(/<meta name="robots" content="([^"]*)"/) || [])[1];
}

const urlOf = (item) => item.url || item.permalink || item.link;

test('robots meta: defaults, item overrides, the site-wide switch; reset to defaults', async ({ page, request }) => {
  await login(page);
  key = await createKey(page);
  await ok(request, 'update_settings', { values: { seo_noindex_site: false } });
  await ok(request, 'set_seo_defaults', { type: 'post', robots: 'index' });

  const plain = await ok(request, 'create_content', { type: 'post', title: `Robots plain ${rid}`, content: '<p>Plain.</p>', publish: true });
  const own = await ok(request, 'create_content', {
    type: 'post', title: `Robots own ${rid}`, content: '<p>Brought over from the old site.</p>', publish: true,
    seo: { robots_index: 'noindex', nofollow: true },
  });
  const pageNoindex = await ok(request, 'create_content', { type: 'page', title: `Robots page ${rid}`, content: '<p>Page.</p>', publish: true, seo: { robots_index: 'noindex' } });
  expect(urlOf(plain)).toBeTruthy();

  // Defaults: indexed, with the snippet directives.
  expect(await robots(request, urlOf(plain))).toMatch(/^index, follow, max-snippet:-1/);
  // Site-wide switch off, item override on: the item's own setting wins.
  expect(await robots(request, urlOf(own))).toBe('noindex, nofollow');
  expect(await robots(request, urlOf(pageNoindex))).toBe('noindex, follow');
  // The type default applies to items without their own setting.
  await ok(request, 'set_seo_defaults', { type: 'post', robots: 'noindex' });
  expect(await robots(request, urlOf(plain))).toBe('noindex, follow');
  await ok(request, 'set_seo_defaults', { type: 'post', robots: 'index' });
  expect(await robots(request, urlOf(plain))).toMatch(/^index, follow/);
  // Site-wide switch on: everything is noindex, nofollow.
  await ok(request, 'update_settings', { values: { seo_noindex_site: true } });
  for (const item of [plain, own, pageNoindex]) {
    expect(await robots(request, urlOf(item))).toBe('noindex, nofollow');
  }
  await ok(request, 'update_settings', { values: { seo_noindex_site: false } });
  expect(await robots(request, urlOf(own))).toBe('noindex, nofollow');

  // The tool lists items whose own setting differs from their type's default; reset only the page.
  const listed = await ok(request, 'reset_robots_overrides');
  const refs = listed.items.map((i) => i.ref);
  expect(refs).toContain(`post:${own.id}`);
  expect(refs).toContain(`post:${pageNoindex.id}`);
  expect(refs).not.toContain(`post:${plain.id}`);
  const one = await ok(request, 'reset_robots_overrides', { apply: true, items: [`post:${pageNoindex.id}`] });
  expect(one.reset).toBe(1);
  expect(await robots(request, urlOf(pageNoindex))).toMatch(/^index, follow/);
  expect(await robots(request, urlOf(own))).toBe('noindex, nofollow');

  // SEO › Indexing warns about the rest; "Reset all" puts them back to the default.
  await page.goto(`${BASE}/admin/seo/indexing`);
  const box = page.locator('[data-robots-overrides]');
  await expect(box).toContainText(`Robots own ${rid}`);
  await expect(box).not.toContainText(`Robots page ${rid}`);
  page.once('dialog', (d) => d.accept());
  await box.locator('button[name=robots_all]').click();
  await expect(page.locator('.toast')).toContainText('robots setting of');
  await expect(page.locator('[data-robots-overrides]')).toHaveCount(0);
  expect(await robots(request, urlOf(own))).toMatch(/^index, follow/);
  expect((await ok(request, 'reset_robots_overrides')).total).toBe(0);
});

test('search and replace links in content, fields and SEO', async ({ page, request }) => {
  await login(page);
  key ||= await createKey(page);
  const old = `https://old-${rid}.example.com`;
  const item = await ok(request, 'create_content', {
    type: 'post', title: `Links ${rid}`, publish: true,
    content: `<p><a href="${old}/about/">About</a> <a href="http://www.old-${rid}.example.com/x">x</a> <a href="${old}.au/keep">keep</a></p>`,
    seo: { canonical: `${old}/canonical/` },
  });

  const dry = await ok(request, 'replace_urls', { from: old, to: 'https://new.example.org' });
  expect(dry.applied).toBe(false);
  expect(dry.total).toBe(1);
  expect(dry.items[0].ref).toBe(`post:${item.id}`);
  expect((await ok(request, 'get_content', { id: item.id })).content).toContain(`${old}/about/`); // a dry run changes nothing

  const done = await ok(request, 'replace_urls', { from: old, to: 'https://new.example.org', apply: true });
  expect(done.total).toBe(1);
  expect(done.backup).toBeTruthy();
  const after = await ok(request, 'get_content', { id: item.id });
  expect(after.content).toContain('href="https://new.example.org/about/"');
  expect(after.content).toContain('href="https://new.example.org/x"');
  expect(after.content).toContain(`${old}.au/keep`); // another domain that only starts the same way
  expect(after.seo.canonical).toBe('https://new.example.org/canonical/');

  // The dashboard screen: check, then replace.
  await page.goto(`${BASE}/admin/settings/general/links`);
  await page.fill('#ur_from', 'https://new.example.org');
  await page.fill('#ur_to', 'https://newer.example.org');
  await page.click('button:has-text("Check")');
  await expect(page.locator('[data-url-replace-result]')).toHaveAttribute('data-url-replace-result', /^[1-9]/);
  page.once('dialog', (d) => d.accept());
  await page.click('button:has-text("Replace in")');
  await expect(page.locator('.toast')).toContainText(/now links? to https:\/\/newer\.example\.org/);
  expect((await ok(request, 'get_content', { id: item.id })).content).toContain('href="https://newer.example.org/about/"');
});
