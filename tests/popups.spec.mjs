// End-to-end: Popups. Build a popup in Marketing › Popups (designed HTML, preview of unsaved changes, duplicate, switch,
// delete), manage popups through MCP (list/get/save/delete, read-only key, confirm), then check the site as a visitor:
// a button and a #popup- link open a modal (dialog semantics, focus trap, Esc, focus back), an automatic bar on its
// addresses only, frequency once per session, no popup code on pages that do not use one, the page cache follows changes.
// Needs a running Slate site: SLATE_URL, SLATE_USER, SLATE_PASS. The form part runs only when the Forms module is active.
import { test, expect } from '@playwright/test';

const BASE = process.env.SLATE_URL || 'http://127.0.0.1:8000';
const USER = process.env.SLATE_USER || 'citest';
const PASS = process.env.SLATE_PASS || 'ci-password-123';

test.setTimeout(120_000);
test.describe.configure({ mode: 'serial' });

const rid = Date.now().toString(36).slice(-6);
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
async function rpc(request, key, method, params = {}) {
  const res = await request.post(`${BASE}/api/mcp`, {
    headers: { Authorization: `Bearer ${key}`, 'Content-Type': 'application/json', Cookie: '' },
    data: { jsonrpc: '2.0', id: ++seq, method, params },
  });
  expect(res.status(), `${method} HTTP status`).toBe(200);
  return res.json();
}

async function tool(request, name, args = {}, key = keys.write) {
  const r = await rpc(request, key, 'tools/call', { name, arguments: args });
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

/** A page as a visitor gets it (no session cookie). */
async function visit(request, url) {
  const res = await request.get(url, { headers: { Cookie: '' } });
  expect(res.status(), url).toBe(200);
  return res.text();
}

test('setup: MCP on, a read & write and a read-only key', async ({ page }) => {
  await login(page);
  await page.goto(`${BASE}/admin/connect-ai`);
  const turnOn = page.locator('button[type=submit][name=enabled][value="1"]');
  if (await turnOn.count()) await turnOn.click();
  await expect(page.locator('button[type=submit][name=enabled][value="0"]')).toHaveCount(1);
  keys.write = await createKey(page, `E2E popups write ${rid}`, 'write');
  keys.read = await createKey(page, `E2E popups read ${rid}`, 'read');
});

test('dashboard: create, preview unsaved changes, duplicate, switch off, delete', async ({ page, context }) => {
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('dialog', (d) => d.accept());
  await login(page);
  await page.goto(`${BASE}/admin/popups`);
  await expect(page.locator('.nav-link.active', { hasText: 'Popups' })).toBeVisible();
  await page.goto(`${BASE}/admin/popups/new`);

  made.modal = `offer-${rid}`;
  await page.fill('input[name=name]', `Offer ${rid}`);
  await page.fill('input[name=slug]', made.modal);
  await page.fill('textarea[name=content_html]', `<h2>Spring offer ${rid}</h2><p>From {{site.name}}.</p>`
    + `<p><a class="btn" href="/">Shop now</a> <button type="button" class="btn-outline" data-popup-close>No thanks</button></p>`);
  await page.fill('textarea[name=css]', `.slate-popup-${made.modal} h2 { color: rgb(200, 30, 30); }`);
  await page.selectOption('select[name=layout]', 'modal');
  await expect(page.locator('select[name=size]')).toBeVisible();
  await expect(page.locator('select[name=position]')).toBeHidden(); // only for slide-ins
  await page.selectOption('select[name=layout]', 'slide-in');
  await expect(page.locator('select[name=position]')).toBeVisible();
  await page.selectOption('select[name=layout]', 'modal');
  await page.locator('input[name=active]').check();

  // Preview before saving: the site opens with the popup shown.
  const [pv] = await Promise.all([context.waitForEvent('page'), page.click('[data-preview]')]);
  await pv.waitForURL(/slate_popup_preview=draft/);
  const pvDialog = pv.locator(`#popup-${made.modal} [role=dialog]`);
  await expect(pvDialog).toBeVisible();
  await expect(pvDialog).toContainText(`Spring offer ${rid}`);
  await expect(pvDialog).not.toContainText('{{site.name}}'); // template tags are rendered
  await pv.close();

  await page.click('form[data-popup-form] button[type=submit]:has-text("Save")');
  await expect(page).toHaveURL(/\/admin\/popups\/pp[0-9a-f]+$/);
  made.modalId = page.url().split('/').pop();

  // The list: status, then duplicate, switch the copy off and on, delete it.
  await page.goto(`${BASE}/admin/popups`);
  const row = page.locator(`[data-popup-row="${made.modal}"]`);
  await expect(row).toContainText(`Offer ${rid}`);
  await expect(row.locator('.pill')).toHaveText('On');
  await row.locator('button', { hasText: 'Duplicate' }).click({ force: true });
  await expect(page).toHaveURL(/\/admin\/popups\/pp[0-9a-f]+$/);
  await expect(page.locator('input[name=slug]')).toHaveValue(`${made.modal}-2`);
  await expect(page.locator('input[name=active]')).not.toBeChecked();
  await page.goto(`${BASE}/admin/popups`);
  const copy = page.locator(`[data-popup-row="${made.modal}-2"]`);
  await expect(copy.locator('.pill')).toHaveText('Off');
  await copy.locator('button', { hasText: 'Switch on' }).click({ force: true });
  await expect(page.locator(`[data-popup-row="${made.modal}-2"] .pill`)).toHaveText('On');
  await page.locator(`[data-popup-row="${made.modal}-2"] button`, { hasText: 'Delete' }).click({ force: true });
  await expect(page.locator(`[data-popup-row="${made.modal}-2"]`)).toHaveCount(0);
  await expect(page.locator(`[data-popup-row="${made.modal}"]`)).toHaveCount(1);

  // A taken slug is refused with a message, and what was typed stays.
  await page.goto(`${BASE}/admin/popups/new`);
  await page.fill('input[name=name]', `Clash ${rid}`);
  await page.fill('input[name=slug]', made.modal);
  await page.click('form[data-popup-form] button[type=submit]:has-text("Save")');
  await expect(page.locator('.alert-error')).toContainText('already uses the slug');
  await expect(page.locator('input[name=name]')).toHaveValue(`Clash ${rid}`);
  expect(errors).toEqual([]);
});

test('mcp: tools, read-only key, save, get, confirm for deletions', async ({ request }) => {
  const names = (await rpc(request, keys.write, 'tools/list')).result.tools.map((t) => t.name);
  for (const n of ['list_popups', 'get_popup', 'save_popup', 'delete_popup']) expect(names, n).toContain(n);
  const guide = (await rpc(request, keys.write, 'prompts/get', { name: 'build_site' })).result.messages[0].content.text;
  expect(guide).toContain('save_popup');

  const list = await ok(request, 'list_popups');
  expect(list.popups.map((p) => p.slug)).toContain(made.modal);
  const got = await ok(request, 'get_popup', { slug: made.modal });
  expect(got.id).toBe(made.modalId);
  expect(got.content).toContain(`Spring offer ${rid}`);
  expect(got.open_with[0]).toContain(`data-popup="${made.modal}"`);

  // Read-only keys can read but not write.
  const ro = await tool(request, 'save_popup', { name: 'Nope' }, keys.read);
  expect(ro.isError).toBe(true);
  expect(ro.text).toMatch(/read-only/);
  expect((await tool(request, 'list_popups', {}, keys.read)).isError).toBeFalsy();

  // An automatic bar on one address only, once per session; scripts never survive.
  made.bar = `bar-${rid}`;
  made.pagePath = `/popups-page-${rid}/`;
  const bar = await ok(request, 'save_popup', {
    name: `Bar ${rid}`, slug: made.bar, active: true, layout: 'bar-bottom', content: `<p>Free shipping ${rid}</p><script>window.__bad = 1</script><style>.x{color:red}</style>`,
    on_load: true, delay: 0, frequency: 'session', show_on: 'paths', paths: [made.pagePath],
  });
  expect(bar.created).toBe(true);
  expect(bar.popup.status).toBe('active');
  expect(bar.warnings.join(' ')).toMatch(/style/);
  const barFull = await ok(request, 'get_popup', { id: bar.popup.id });
  expect(barFull.content).not.toMatch(/<script/i);
  expect(barFull.css).toContain('.x{color:red}');
  made.barId = bar.popup.id;

  const bad = await tool(request, 'save_popup', { id: 'ppnothere', name: 'x' });
  expect(bad.isError).toBe(true);
  const del = await tool(request, 'delete_popup', { id: made.barId });
  expect(del.isError).toBe(true);
  expect(del.text).toMatch(/confirm/);

  // A designed page that opens the modal from a button and a link.
  const page = await ok(request, 'write_page', {
    title: `Popups ${rid}`, slug: `popups-page-${rid}`, publish: true,
    html: `<!doctype html><html><head><style>.wrap{max-width:720px;margin:40px auto;min-height:150vh}</style></head><body><main class="wrap">`
      + `<h1>Popups page ${rid}</h1><p><button type="button" class="btn" data-popup="${made.modal}">Open offer</button></p>`
      + `<p><a href="#popup-${made.modal}" id="offer-link">See the offer</a></p></main></body></html>`,
  });
  made.pageUrl = page.url;
  const html = await visit(request, page.url);
  expect(html).toContain(`id="popup-${made.modal}"`);
  expect(html).toContain(`id="popup-${made.bar}"`);
  expect(html).toContain('core/assets/popups.js');
  // The home page uses neither: no popup markup and no script there.
  const home = await visit(request, `${BASE}/`);
  expect(home).not.toContain('data-slate-popup');
  expect(home).not.toContain('popups.js');

  // The older "paths" setting is stored as display conditions.
  expect(bar.popup.show_on).toBe('conditions');
  expect(bar.popup.conditions).toEqual({ show: [`url:${made.pagePath}`], hide: [] });
  // Display conditions: this page and everything under /popups-sub-…/, never on search results; not on the home page.
  const cond = await ok(request, 'save_popup', {
    name: `Cond ${rid}`, slug: `cond-${rid}`, active: true, layout: 'slide-in', content: `<p>Cond ${rid}</p>`, on_load: true, delay: 30,
    show_on: 'conditions', conditions: { show: [`item:${page.id}`, `url:/popups-sub-${rid}/*`, 'nonsense'], hide: ['search'] },
  });
  expect(cond.popup.conditions).toEqual({ show: [`item:${page.id}`, `url:/popups-sub-${rid}/*`], hide: ['search'] });
  expect(cond.popup.shows_on).toContain(`Popups ${rid}`);
  expect(await visit(request, page.url)).toContain(`id="popup-cond-${rid}"`);
  const sub = await ok(request, 'create_content', { type: 'page', title: `Sub ${rid}`, slug: `popups-sub-${rid}`, content: '<p>Sub</p>', publish: true });
  expect(await visit(request, sub.url)).toContain(`id="popup-cond-${rid}"`); // "/popups-sub-…/*" covers the address itself
  expect(await visit(request, `${BASE}/?s=popups-sub-${rid}`)).not.toContain(`id="popup-cond-${rid}"`);
  expect(await visit(request, `${BASE}/`)).not.toContain(`id="popup-cond-${rid}"`);
  await ok(request, 'delete_popup', { id: cond.popup.id, confirm: true });
  await ok(request, 'trash_content', { id: sub.id, any_status: true });
});

test('visitor: dialog semantics, focus trap, Esc, focus back, automatic bar once per session', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await page.goto(made.pageUrl);

  // The bar opens by itself, is not modal and does not take the focus.
  const bar = page.locator(`#popup-${made.bar}`);
  await expect(bar.locator('[role=dialog]')).toBeVisible();
  await expect(bar.locator('[role=dialog]')).not.toHaveAttribute('aria-modal', 'true');
  expect(await page.evaluate(() => window.__bad)).toBeUndefined();
  await bar.locator('.slate-popup__close').click();
  await expect(bar).toBeHidden();

  // The button opens the modal: dialog, labelled by its heading, focus inside, the page behind is inert.
  const modal = page.locator(`#popup-${made.modal}`);
  const dialog = modal.locator('[role=dialog]');
  const h1Before = await page.locator('h1').boundingBox();
  await page.click(`button[data-popup="${made.modal}"]`);
  await expect(dialog).toBeVisible();
  await expect(dialog).toHaveAttribute('aria-modal', 'true');
  await expect(dialog).toHaveAccessibleName(`Spring offer ${rid}`);
  await expect(modal.locator('h2')).toHaveCSS('color', 'rgb(200, 30, 30)');
  expect(await page.evaluate((id) => document.getElementById(id).contains(document.activeElement), `popup-${made.modal}`)).toBe(true);
  expect(await page.locator('main').getAttribute('inert')).not.toBeNull();
  const h1After = await page.locator('h1').boundingBox();
  expect(Math.round(h1After.x)).toBe(Math.round(h1Before.x)); // no layout shift when scrolling is locked
  for (let i = 0; i < 6; i++) {
    await page.keyboard.press('Tab');
    expect(await page.evaluate((id) => document.getElementById(id).contains(document.activeElement), `popup-${made.modal}`)).toBe(true);
  }
  await page.keyboard.press('Shift+Tab');
  expect(await page.evaluate((id) => document.getElementById(id).contains(document.activeElement), `popup-${made.modal}`)).toBe(true);
  await page.keyboard.press('Escape');
  await expect(modal).toBeHidden();
  await expect(page.locator(`button[data-popup="${made.modal}"]`)).toBeFocused();
  expect(await page.locator('main').getAttribute('inert')).toBeNull();

  // The #popup- link opens it; the overlay and data-popup-close close it.
  await page.click('#offer-link');
  await expect(dialog).toBeVisible();
  await page.mouse.click(10, 10); // outside the dialog: the overlay
  await expect(modal).toBeHidden();
  await page.click('#offer-link');
  await expect(dialog).toBeVisible();
  await modal.locator('[data-popup-close]', { hasText: 'No thanks' }).click();
  await expect(modal).toBeHidden();
  await expect(page.locator('#offer-link')).toBeFocused();

  // Once per session: a reload does not open the bar again; a new visitor gets it.
  await page.reload();
  await expect(page.locator('h1')).toBeVisible();
  await page.waitForTimeout(600);
  await expect(bar).toBeHidden();
  expect(errors).toEqual([]);
  await ctx.close();

  // Reduced motion: no transition.
  const calm = await browser.newContext({ reducedMotion: 'reduce' });
  const p2 = await calm.newPage();
  await p2.goto(made.pageUrl);
  const d2 = p2.locator(`#popup-${made.bar} .slate-popup__dialog`);
  await expect(d2).toBeVisible();
  expect(await d2.evaluate((el) => getComputedStyle(el).transitionDuration)).toMatch(/^0s/);
  await calm.close();
});

test('forms inside a popup (Forms module)', async ({ request }) => {
  const site = await ok(request, 'get_site');
  test.skip(!site.modules.some((m) => m.slug === 'slate-forms'), 'The Forms module is not active on this site.');
  const form = await ok(request, 'save_form', { title: `Popup form ${rid}`, fields: [{ type: 'email', label: 'Email', required: true }],
    settings: { submit_label: `Subscribe ${rid}` } });
  await ok(request, 'save_popup', { id: made.modalId, content: `<h2>Join us ${rid}</h2>${form.embed.template_tag}` });
  const html = await visit(request, made.pageUrl);
  const popup = html.slice(html.indexOf(`id="popup-${made.modal}"`));
  expect(popup).toMatch(new RegExp(`data-slate-form="${form.id}"`));
  expect(popup).toContain(`Subscribe ${rid}`);
});

test('the page cache follows changes; delete with confirm', async ({ request }) => {
  await visit(request, made.pageUrl); // cached for visitors now
  expect(await visit(request, made.pageUrl)).toContain(`id="popup-${made.bar}"`);
  await ok(request, 'save_popup', { id: made.barId, active: false });
  expect(await visit(request, made.pageUrl)).not.toContain(`id="popup-${made.bar}"`);
  const del = await ok(request, 'delete_popup', { id: made.barId, confirm: true });
  expect(del.deleted).toBe(true);
  await ok(request, 'delete_popup', { slug: made.modal, confirm: true });
  const html = await visit(request, made.pageUrl);
  expect(html).not.toContain('data-slate-popup');
  expect(html).not.toContain('popups.js');
  const list = await ok(request, 'list_popups');
  expect(list.popups.map((p) => p.slug)).not.toContain(made.modal);
});
