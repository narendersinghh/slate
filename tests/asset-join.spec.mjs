// End-to-end: Settings › Performance › HTML output › Join style and script files (core/Slate/AssetJoin.php), on an
// imported page with three stylesheets and five scripts. Off by default. On, a visitor gets one stylesheet and two
// scripts for the runs that can be joined (the served files have the right type and rewritten image addresses), a
// script that looks for its own tag keeps it, and the page looks and works exactly the same. Signed-in team members
// still get the original files.
// Needs a running Slate site (SLATE_URL, SLATE_USER, SLATE_PASS).
import { test, expect } from '@playwright/test';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const BASE = process.env.SLATE_URL || 'http://127.0.0.1:8000';
const USER = process.env.SLATE_USER || 'citest';
const PASS = process.env.SLATE_PASS || 'ci-password-123';
const SHOTS = process.env.SLATE_SHOTS || 'test-results/screens';
const here = path.dirname(fileURLToPath(import.meta.url));
const FILES = ['page.html', 'base.css', 'layout.css', 'theme.css', 'dot.svg', 'lib.js', 'plugin.js', 'own.js', 'late-a.js', 'late-b.js']
  .map((f) => path.join(here, 'fixtures/join-page', f));

test.describe.configure({ mode: 'serial' });
test.setTimeout(180_000);

async function login(page) {
  await page.goto(`${BASE}/admin/login`);
  await page.fill('input[name=login]', USER);
  await page.fill('input[name=password]', PASS);
  await page.click('button[type=submit]');
  await expect(page).toHaveURL(/\/admin\/?$/);
}

async function setJoin(page, on) {
  await page.goto(`${BASE}/admin/settings/performance/output`);
  const box = page.locator('#s_perf_join_assets');
  await box.setChecked(on, { force: true });
  await page.click('.save-bar button[type=submit]');
  await expect(page.locator('#s_perf_join_assets')).toBeChecked({ checked: on });
}

const styles = (html) => [...html.matchAll(/<link rel="?stylesheet"?[^>]*href="([^"]+)"/g)].map((m) => m[1]).filter((h) => !/^https?:/.test(h));
const scripts = (html) => [...html.matchAll(/<script[^>]*\ssrc="([^"]+)"/g)].map((m) => m[1]);

/** The page in a signed-out browser: what it shows and does, and a screenshot. */
async function visit(browser, url) {
  const ctx = await browser.newContext({ viewport: { width: 1000, height: 700 } });
  const page = await ctx.newPage();
  const failed = [];
  page.on('response', (r) => { if (r.status() >= 400) failed.push(`${r.status()} ${r.url()}`); });
  page.on('pageerror', (e) => failed.push(`error: ${e.message}`));
  const res = await page.goto(url);
  expect(res.status()).toBe(200);
  await expect(page.locator('#out')).toHaveText('lib plugin own late-a late-b');
  const seen = await page.evaluate(() => {
    const css = (sel, prop) => getComputedStyle(document.querySelector(sel))[prop];
    return {
      h1: css('h1', 'color'), spacing: css('h1', 'letterSpacing'), grid: css('.cards', 'display'),
      p: css('.intro p', 'color'), dot: css('.dot', 'backgroundImage'),
    };
  });
  const dot = seen.dot.match(/url\("?([^")]+)"?\)/)[1];
  expect((await page.request.get(dot)).status(), dot).toBe(200);
  const shot = await page.screenshot({ fullPage: true });
  const html = await (await page.request.get(url, { headers: { Cookie: '' } })).text();
  await ctx.close();
  expect(failed).toEqual([]);
  return { seen, shot, html };
}

test('join style and script files: off by default, same page with fewer files when on', async ({ page, browser }) => {
  await login(page);
  await page.goto(`${BASE}/admin/settings/performance/output`);
  await expect(page.locator('#set-perf_join_assets')).toContainText('Join style and script files');
  await setJoin(page, false);

  // An imported page that keeps its own design: its stylesheets and scripts stay separate files.
  await page.goto(`${BASE}/admin/import`);
  await page.setInputFiles('[data-import-files]', FILES);
  await page.click('[data-import-go]');
  await page.waitForURL(/\/admin\/import\/[0-9a-f-]+$/);
  await page.check('input[name=design][value=keep]');
  await page.check('input[name=home][value=""]');
  await page.selectOption('select[name=status]', 'publish');
  await page.click('button[type=submit]:has-text("Import pages")');
  await expect(page.getByText(/Imported \d+ page/)).toBeVisible();
  const href = await page.locator('[data-import-result]').first().locator('a:has-text("Open and edit")').getAttribute('href');
  const url = new URL(href.replace(/\?preview=\d+$/, ''), BASE).toString();

  const off = await visit(browser, url);
  expect(styles(off.html).filter((h) => h.includes('/sites/'))).toHaveLength(3);
  expect(scripts(off.html).filter((s) => s.includes('/sites/'))).toHaveLength(5);
  expect(off.html).not.toContain('/content/joined/');
  expect(off.seen).toMatchObject({ h1: 'rgb(10, 20, 30)', spacing: '2px', grid: 'grid', p: 'rgb(40, 50, 60)' });

  // On: one stylesheet, one file for lib.js + plugin.js, one for the two deferred scripts; own.js keeps its tag.
  await setJoin(page, true);
  const on = await visit(browser, url);
  const css = styles(on.html);
  expect(css.filter((h) => h.includes('/sites/'))).toHaveLength(0);
  const joinedCss = css.filter((h) => h.includes('/content/joined/'));
  expect(joinedCss).toHaveLength(1);
  const js = scripts(on.html);
  expect(js.filter((s) => s.includes('/sites/')).map((s) => s.split('/').pop())).toEqual(['own.js']);
  const joinedJs = js.filter((s) => s.includes('/content/joined/'));
  expect(joinedJs).toHaveLength(2);
  expect(on.html).toMatch(/<script src="\/content\/joined\/[0-9a-f]{20}\.js" defer><\/script>/);

  const cssRes = await page.request.get(new URL(joinedCss[0], BASE).toString());
  expect(cssRes.status()).toBe(200);
  expect(cssRes.headers()['content-type']).toMatch(/^text\/css/);
  const cssText = await cssRes.text();
  expect(cssText.indexOf('rgb(10, 20, 30)')).toBeLessThan(cssText.indexOf('letter-spacing'));   // base.css before theme.css
  expect(cssText).toMatch(/url\("\/content\/uploads\/sites\/[0-9a-f-]+\/dot\.svg"\)/);            // relative address rewritten
  for (const s of joinedJs) {
    const r = await page.request.get(new URL(s, BASE).toString());
    expect(r.status()).toBe(200);
    expect(r.headers()['content-type']).toMatch(/javascript/);
  }

  // Looks and works the same.
  expect(on.seen).toEqual(off.seen);
  expect(Buffer.compare(on.shot, off.shot), 'screenshots with the setting off and on').toBe(0);
  await page.goto(url);
  await page.screenshot({ path: `${SHOTS}/asset-join-page.png`, fullPage: true });

  // Signed in: the original files.
  const mine = await (await page.request.get(url)).text();
  expect(mine).not.toContain('/content/joined/');
  expect(styles(mine).filter((h) => h.includes('/sites/'))).toHaveLength(3);

  // The settings screen counts the joined files.
  await page.goto(`${BASE}/admin/settings/performance/output`);
  await expect(page.locator('.settings-custom')).toContainText(/\d+ joined files?/);

  await setJoin(page, false);
  expect(await (await page.request.get(url, { headers: { Cookie: '' } })).text()).not.toContain('/content/joined/');
});
