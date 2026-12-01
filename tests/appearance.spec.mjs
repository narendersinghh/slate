// End-to-end: SEO and Appearance have their own pages (old Settings addresses redirect), and the styles editor
// (Appearance › Styles) adds colours, variables and classes that reach the website, has roles, a type-scale generator with
// phone/tablet previews, grouped classes, a check tab, and never reverts changes saved elsewhere while it was open.
// Needs a running Slate site: SLATE_URL, SLATE_USER, SLATE_PASS.
import { test, expect } from '@playwright/test';

const BASE = process.env.SLATE_URL || 'http://127.0.0.1:8000';
const USER = process.env.SLATE_USER || 'citest';
const PASS = process.env.SLATE_PASS || 'ci-password-123';

test.setTimeout(90_000);

async function login(page) {
  await page.goto(`${BASE}/admin/login`);
  await page.fill('input[name=login]', USER);
  await page.fill('input[name=password]', PASS);
  await page.click('button[type=submit]');
  await expect(page).toHaveURL(/\/admin\/?$/);
}

test('SEO and Appearance live outside Settings; old addresses redirect; sections save', async ({ page }) => {
  await login(page);
  await page.goto(`${BASE}/admin/settings/seo/sitemap`);
  await expect(page).toHaveURL(/\/admin\/seo\/sitemap$/);
  await expect(page.locator('.mod-tabs a.active')).toHaveText('Sitemap');
  await expect(page.locator('.settings-nav')).toHaveCount(0);
  await page.goto(`${BASE}/admin/settings/appearance/design`);
  await expect(page).toHaveURL(/\/admin\/design\/styles$/);
  // Settings no longer lists them.
  await page.goto(`${BASE}/admin/settings`);
  await expect(page.locator('.settings-nav-group summary', { hasText: 'SEO' })).toHaveCount(0);
  await expect(page.locator('.settings-nav-group summary', { hasText: 'Appearance' })).toHaveCount(0);
  // A section saves and comes back to its own address.
  await page.goto(`${BASE}/admin/seo/sitemap`);
  const per = page.locator('input[name="s[seo_sitemap_per_page]"]');
  const before = await per.inputValue();
  await per.fill('1234');
  await page.click('.save-bar button[type=submit]');
  await expect(page).toHaveURL(/\/admin\/seo\/sitemap$/);
  await expect(per).toHaveValue('1234');
  await per.fill(before);
  await page.click('.save-bar button[type=submit]');
  await expect(per).toHaveValue(before);
});

test('styles editor: colour, variable and class with hover reach the website', async ({ page }) => {
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await login(page);
  await page.goto(`${BASE}/admin/design/styles`);
  await expect(page.locator('.dse-tabs')).toBeVisible();
  await expect(page.locator('[data-dirty]')).toBeHidden();

  await page.click('[data-add-color]');
  await page.keyboard.type('E2E Mint');
  await page.locator('.dse-color').last().locator('[data-c="value"]').fill('#3eb489');
  await expect(page.locator('.dse-color').last().locator('.dse-chip')).toContainText('--color-e2e-mint');

  await page.click('[data-tab="variables"]');
  await page.click('[data-preset="5"]');
  await page.locator('.dse-var').last().locator('[data-v="name"]').fill('e2e-gap');
  await page.locator('.dse-var').last().locator('[data-v="value"]').fill('18px');

  await page.click('[data-tab="classes"]');
  await page.click('[data-new-cls]');
  await page.keyboard.type('e2e card');
  await expect(page.locator('[data-k="name"]')).toHaveValue('e2e-card');
  await page.locator('textarea[data-k="css"]').click();
  await page.click('[data-snip="1"]');
  await page.locator('textarea[data-k="hover"]').fill('opacity: .9;');
  await page.locator('textarea[data-k="mobile"]').fill('padding: 8px;');
  // The live preview applies the class; the dashboard's own buttons keep their look.
  await expect(page.locator('[data-stage] .e2e-card')).toHaveCSS('border-top-left-radius', /px/);
  await expect(page.locator('[data-dirty]')).toBeVisible();

  await page.click('.save-bar button[type=submit]');
  await expect(page.locator('.dse-tabs')).toBeVisible();
  const html = await (await page.request.get(`${BASE}/no-such-page-e2e/`)).text();
  expect(html).toContain('--color-e2e-mint:#3eb489');
  expect(html).toContain('--e2e-gap:18px');
  expect(html).toContain('.e2e-card:hover{opacity: .9;}');
  expect(html).toMatch(/@media \(max-width:\d+px\)\{[^@]*\.e2e-card\{padding: 8px;\}/); // mobile styles in the mobile breakpoint
  expect(html).toContain('--gutter:');

  // Clean up.
  await page.click('[data-tab="classes"]');
  await page.locator('[data-cls]', { hasText: 'e2e-card' }).click();
  page.once('dialog', (d) => d.accept());
  await page.click('[data-del-cls]');
  await page.click('[data-tab="variables"]');
  await page.locator('.dse-var', { has: page.locator('[value="e2e-gap"]') }).locator('[data-v="del"]').click();
  await page.click('[data-tab="colours"]');
  page.once('dialog', (d) => d.accept());
  await page.locator('.dse-color', { has: page.locator('[value="E2E Mint"]') }).locator('[data-c="del"]').click();
  await page.click('.save-bar button[type=submit]');
  await expect(page.locator('.dse-tabs')).toBeVisible();
  const after = await (await page.request.get(`${BASE}/no-such-page-e2e/`)).text();
  expect(after).not.toContain('--color-e2e-mint');
  expect(after).not.toContain('.e2e-card');
  expect(errors).toEqual([]);
});

test('styles editor: roles, type scale with phone preview, class groups and library, check tab', async ({ page }) => {
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await login(page);
  await page.goto(`${BASE}/admin/design/styles`);
  // Colours: every colour has a role picker and the live preview follows the palette.
  await expect(page.locator('.dse-color').first().locator('[data-c="role"]')).toBeVisible();
  await expect(page.locator('[data-demo]')).toBeVisible();
  // View-only controls do not mark the form as changed.
  await page.click('[data-tab="typography"]');
  await page.fill('[data-gen="base"]', '18');
  await page.selectOption('[data-gen="ratio"]', '1.333');
  await expect(page.locator('[data-gen-out]')).toContainText('h1 76');
  const h1 = page.locator('.dse-type[data-k="h1"] .dse-type-sample > div');
  const desktop = parseFloat(await h1.evaluate((e) => getComputedStyle(e).fontSize));
  await page.click('[data-device="mobile"]');
  const phone = parseFloat(await h1.evaluate((e) => getComputedStyle(e).fontSize));
  expect(phone).toBeLessThan(desktop);
  await page.click('[data-device="desktop"]');
  await page.click('[data-tab="classes"]');
  await page.click('[data-cls-group="buttons"]');
  await expect(page.locator('.dse-cls-items [data-cls]').first()).toContainText('.btn');
  await page.click('[data-cls-group=""]');
  await expect(page.locator('[data-dirty]')).toBeHidden();
  // The scale generator fills h1-h6 (applying is a change).
  await page.click('[data-tab="typography"]');
  await page.fill('[data-gen="base"]', '18');
  await page.selectOption('[data-gen="ratio"]', '1.333');
  await page.click('[data-gen-apply]');
  await expect(page.locator('[data-t="h1"][data-f="size"]')).toHaveValue('76');
  await expect(page.locator('[data-t="h6"][data-f="size"]')).toHaveValue('18');
  await expect(page.locator('[data-dirty]')).toBeVisible();
  // .container shows where its width comes from.
  await page.click('[data-tab="classes"]');
  await page.locator('[data-cls]', { hasText: '.container' }).click();
  await expect(page.locator('[data-container-note]')).toBeVisible();
  // The check tab lists the saved audit (or says there is nothing to fix).
  await page.click('[data-tab="check"]');
  await expect(page.locator('[data-audit]')).toBeVisible();
  // Leave without saving: the type scale stays as it was.
  await page.goto(`${BASE}/admin/design/styles`);
  expect(errors).toEqual([]);
});

test('styles editor: saving never reverts changes made elsewhere meanwhile (stale tab)', async ({ page, context }) => {
  const rid = Date.now().toString(36).slice(-6);
  await login(page);
  // Tab 1 opens the editor first (its copy goes stale)…
  await page.goto(`${BASE}/admin/design/styles#ds-layout`);
  const width = page.locator('input[type=number][data-l="container"]');
  const before = +(await width.inputValue());
  // …tab 2 changes the content width and saves.
  const other = await context.newPage();
  await other.goto(`${BASE}/admin/design/styles#ds-layout`);
  const changed = before >= 2300 ? before - 20 : before + 20;
  await other.locator('input[type=number][data-l="container"]').fill(String(changed));
  await other.click('.save-bar button[type=submit]');
  await expect(other.locator('.dse-tabs')).toBeVisible();
  await other.close();
  // Tab 1 only adds a class (from the library when one is left, otherwise a new one) and a colour role, then saves.
  await page.click('[data-tab="classes"]');
  await page.click('[data-new-cls]');
  await page.keyboard.type(`e2e stale ${rid}`);
  await page.locator('textarea[data-k="css"]').fill('padding: 4px;');
  await page.click('[data-tab="colours"]');
  await page.click('[data-add-color]');
  await page.keyboard.type(`E2E Surface ${rid}`);
  await page.locator('.dse-color').last().locator('[data-c="value"]').fill('#f4f1ec');
  await page.locator('.dse-color').last().locator('[data-c="role"]').selectOption('surface');
  await page.click('.save-bar button[type=submit]');
  await expect(page.locator('.dse-tabs')).toBeVisible();
  // Both changes are there: tab 1 did not write its stale width back.
  const html = await (await page.request.get(`${BASE}/no-such-page-e2e/`)).text();
  expect(html).toContain(`--container:${changed}px`);
  expect(html).toContain(`.e2e-stale-${rid}{padding: 4px;}`);
  expect(html).toContain('max-width:calc(var(--container) + var(--gutter) * 2)');
  await page.goto(`${BASE}/admin/design/styles`);
  await page.click('[data-tab="colours"]');
  await expect(page.locator('.dse-color').last().locator('[data-c="role"]')).toHaveValue('surface');
  // Clean up: width back, class and colour removed.
  page.once('dialog', (d) => d.accept());
  await page.locator('.dse-color').last().locator('[data-c="del"]').click();
  await page.click('[data-tab="classes"]');
  await page.locator('[data-cls]', { hasText: `e2e-stale-${rid}` }).click();
  page.once('dialog', (d) => d.accept());
  await page.click('[data-del-cls]');
  await page.click('[data-tab="layout"]');
  await page.locator('input[type=number][data-l="container"]').fill(String(before));
  await page.click('.save-bar button[type=submit]');
  await expect(page.locator('.dse-tabs')).toBeVisible();
  const after = await (await page.request.get(`${BASE}/no-such-page-e2e/`)).text();
  expect(after).toContain(`--container:${before}px`);
  expect(after).not.toContain(`e2e-stale-${rid}`);
});
