// End-to-end: Logs (Activity logs with filters and TXT download, Error logs from the browser and the server,
// resolve / reopen, error report download, Log settings). Needs a running Slate site (SLATE_URL, SLATE_USER, SLATE_PASS).
import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

const BASE = process.env.SLATE_URL || 'http://127.0.0.1:8000';
const USER = process.env.SLATE_USER || 'citest';
const PASS = process.env.SLATE_PASS || 'ci-password-123';

test.setTimeout(90_000);
test.describe.configure({ mode: 'serial' });

async function login(page) {
  await page.goto(`${BASE}/admin/login`);
  await page.fill('input[name=login]', USER);
  await page.fill('input[name=password]', PASS);
  await page.click('button[type=submit]');
  await expect(page).toHaveURL(/\/admin\/?$/);
}

test('activity logs: who did what, with time ago, filters and TXT download', async ({ page }) => {
  await login(page);
  await page.goto(`${BASE}/admin/settings/security/activity`); // old address
  await expect(page).toHaveURL(/\/admin\/logs\/activity/);
  const row = page.locator('.lt-table tbody tr', { hasText: 'Signed in' }).first();
  await expect(row).toContainText(/just now|min ago/);
  await expect(row.locator('td[data-col=role]')).toHaveText(/Administrator/);
  await page.goto(`${BASE}/admin/logs/activity?f[action]=login`);
  await expect(page.locator('.lt-table tbody tr td[data-col=action]').first()).toHaveText(/Signed in/);
  await page.locator('.lt-table tbody input[name="ids[]"]').first().check();
  const [dl] = await Promise.all([page.waitForEvent('download'), page.click('.bulk-bar button[value=download]')]);
  expect(dl.suggestedFilename()).toMatch(/^activity-log-.*\.txt$/);
  expect(readFileSync(await dl.path(), 'utf8')).toContain('| Signed in |');
});

test('error logs: a browser error is recorded, resolved, reopened and downloaded', async ({ page, browser }) => {
  const msg = 'Logs e2e ' + Date.now();
  const visitor = await (await browser.newContext()).newPage();
  await visitor.goto(`${BASE}/?e2e=${Date.now()}`);
  // Thrown by a script file, like a real site error. Code from page.evaluate() (or an inline script added at runtime) runs as
  // "<anonymous>", which the error log ignores as injected by bots and tools; a same-origin blob script has a real file name.
  await visitor.evaluate((m) => { const s = document.createElement('script'); s.src = URL.createObjectURL(new Blob([`setTimeout(function () { throw new Error(${JSON.stringify(m)}); })`], { type: 'text/javascript' })); document.body.appendChild(s); }, msg);
  await visitor.waitForTimeout(800);

  await login(page);
  await page.goto(`${BASE}/admin/logs/errors?q=${encodeURIComponent(msg)}`);
  const row = page.locator('.lt-table tbody tr', { hasText: msg });
  await expect(row).toHaveCount(1);
  await expect(row.locator('td[data-col=type]')).toHaveText('JavaScript error');
  await expect(row.locator('td[data-col=where]')).toContainText('Browser (JavaScript)');

  await row.locator('input[name="ids[]"]').check();
  const [dl] = await Promise.all([page.waitForEvent('download'), page.click('.bulk-bar button[value=download]')]);
  const txt = readFileSync(await dl.path(), 'utf8');
  expect(txt).toContain('ERROR REPORT');
  expect(txt).toContain(msg);

  await row.locator('input[name="ids[]"]').check();
  await page.click('.bulk-bar button[value=resolve]');
  await expect(page.locator('.lt-table tbody tr', { hasText: msg })).toHaveCount(0); // gone from Open
  await page.goto(`${BASE}/admin/logs/errors?view=resolved&q=${encodeURIComponent(msg)}`);
  await page.locator('.lt-table tbody tr .log-msg').first().click();
  await expect(page.locator('.log-message')).toContainText(msg);
  await page.click('button[value=reopen]');
  await expect(page.locator('.log-detail-head .pill')).toHaveText('Open');
  await page.click('button[value=delete]');
});

test('log settings: retention is saved', async ({ page }) => {
  await login(page);
  await page.goto(`${BASE}/admin/logs/settings`);
  await page.selectOption('select[name="s[error_keep_days]"]', '30');
  await page.click('.save-bar button[type=submit]');
  await expect(page.locator('select[name="s[error_keep_days]"]')).toHaveValue('30');
  await page.selectOption('select[name="s[error_keep_days]"]', '90');
  await page.click('.save-bar button[type=submit]');
});
