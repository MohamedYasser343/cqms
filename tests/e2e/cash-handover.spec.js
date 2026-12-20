// E2E (Playwright, real browser against the isolated e2e server): Cash handover: counting and closing a drawer once, required explanation for differences, server recheck of late cash, manager forced close.
import {test, expect} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {login, post, reset, db, form, save} from './helpers.js';

test.beforeEach(() => reset());

test('cash handover counts the open drawer and closes once without opening transaction details', async ({page}) => {
  await login(page);
  const opened = await post(page, 'open-session', null, {drawer_id: 1, opening_float: 10000});
  expect(opened.status).toBe(200);
  for (const [kind, amount] of [['paid_in', 2000], ['safe_drop', 500]]) {
    expect((await post(page, 'movement', opened.body.id, {kind, amount, category: 'Handover', reason: 'Recorded physical cash movement', request_key: randomUUID()})).status).toBe(200);
  }
  await page.goto('/admin/cash');
  const closing = form(page, 'close-session', opened.body.id);
  await expect(closing.getByLabel('Counted cash', {exact: true})).toBeVisible();
  await expect(closing.getByLabel('Counted cash', {exact: true})).toHaveValue('');
  await expect(page.locator('[data-current-cash-expected]')).toContainText('115.00');
  await expect(page.locator('[data-cash-difference]')).toContainText('Enter your count');
  await closing.getByLabel('Counted cash', {exact: true}).fill('115');
  await expect(page.locator('[data-cash-difference]')).toContainText('Cash matches');
  await expect(closing.getByLabel('Explain the difference')).toBeHidden();
  await save(closing, 'Close drawer');
  await expect(page.locator('[data-closed-cash-print]')).toBeVisible();
  expect(db('select counted,expected,variance from cash_sessions')[0]).toEqual({counted: 11500, expected: 11500, variance: 0});
  expect(db('select count(*) n from cash_movements')[0].n).toBe(2);
});

test('a cash difference requires an explanation while preserving the count', async ({page}) => {
  await login(page);
  const opened = await post(page, 'open-session', null, {drawer_id: 1, opening_float: 10000});
  await page.goto('/admin/cash');
  const closing = form(page, 'close-session', opened.body.id);
  await closing.getByLabel('Counted cash', {exact: true}).fill('95');
  await expect(page.locator('[data-cash-difference]')).toContainText('Cash is short by');
  await expect(page.locator('[data-cash-difference]')).toContainText('5.00');
  await save(closing, 'Close drawer');
  expect(db('select closed_at from cash_sessions')[0].closed_at).toBeNull();
  await expect(closing.getByLabel('Counted cash', {exact: true})).toHaveValue('95');
  await closing.getByLabel('Explain the difference').fill('Physical count is short by five');
  await save(closing, 'Close drawer');
  expect(db('select variance from cash_sessions')[0].variance).toBe(-500);
});

test('the server rechecks cash received while the count form was open', async ({page}) => {
  await login(page);
  const opened = await post(page, 'open-session', null, {drawer_id: 1, opening_float: 10000});
  await page.goto('/admin/cash');
  const closing = form(page, 'close-session', opened.body.id);
  await closing.getByLabel('Counted cash', {exact: true}).fill('100');
  await expect(page.locator('[data-cash-difference]')).toContainText('Cash matches');
  expect((await post(page, 'movement', opened.body.id, {kind: 'paid_in', amount: 2000, category: 'Count race', reason: 'Cash added while count was open', request_key: randomUUID()})).status).toBe(200);
  await save(closing, 'Close drawer');
  await expect(page.locator('.cq-errors')).toBeVisible();
  await expect(closing.getByLabel('Counted cash', {exact: true})).toHaveValue('100');
  await expect(closing.getByLabel('Explain the difference')).toBeVisible();
  expect(db('select closed_at from cash_sessions')[0].closed_at).toBeNull();
  await closing.getByLabel('Explain the difference').fill('Count was taken before the new cash arrived');
  await save(closing, 'Close drawer');
  expect(db('select counted,expected,variance from cash_sessions')[0]).toEqual({counted: 10000, expected: 12000, variance: -2000});
});

test('managers can close another drawer with a reason and staff only see their own history', async ({page, browser}) => {
  await login(page, 'cashier');
  const opened = await post(page, 'open-session', null, {drawer_id: 1, opening_float: 10000});
  const managerContext = await browser.newContext();
  const manager = await managerContext.newPage();
  await login(manager, 'manager');
  await manager.goto('/admin/cash');
  const closing = form(manager, 'close-session', opened.body.id);
  await closing.getByLabel('Counted cash', {exact: true}).fill('100');
  await expect(closing.getByLabel('Reason for closing this employee’s drawer')).toBeVisible();
  await save(closing, 'Close drawer');
  expect(db('select closed_at from cash_sessions')[0].closed_at).toBeNull();
  await closing.getByLabel('Reason for closing this employee’s drawer').fill('Employee left and manager verified the count');
  await save(closing, 'Close drawer');
  expect(db('select forced from cash_sessions')[0].forced).toBe(1);
  const otherContext = await browser.newContext();
  const otherCashier = await otherContext.newPage();
  await login(otherCashier, 'cashier2');
  await otherCashier.goto('/admin/cash');
  await expect(otherCashier.locator('.cq-cash-history .cq-detail')).toHaveCount(0);
  expect((await otherCashier.request.get('/print/session/' + opened.body.id)).status()).toBe(403);
  await managerContext.close();
  await otherContext.close();
});

for (const locale of ['ar', 'en']) {
  test(`${locale} count and difference stay readable on mobile and desktop`, async ({page}) => {
    await login(page, 'cashier', locale);
    expect((await post(page, 'open-session', null, {drawer_id: 1, opening_float: 10000})).status).toBe(200);
    for (const width of [1440, 360]) {
      await page.setViewportSize({width, height: 900});
      await page.goto('/admin/cash');
      const count = page.locator('[data-cash-close] [name="money__counted"]');
      await expect(count).toBeVisible();
      await count.fill(locale === 'ar' ? '١٠٥' : '105');
      await expect(page.locator('[data-cash-difference]')).toContainText('5.00');
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
      await page.screenshot({path: `test-results/cash-handover-${locale}-${width}.png`, fullPage: true, animations: 'disabled'});
    }
    expect(db('select closed_at from cash_sessions')[0].closed_at).toBeNull();
  });
}
