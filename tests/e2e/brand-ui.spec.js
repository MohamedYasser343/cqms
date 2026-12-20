// E2E (Playwright, real browser against the isolated e2e server): Branding and UI: login identity and favicon, mobile menu and keyboard use, dark-mode readability, daily/entry layouts at desktop and mobile sizes.
import {test, expect} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {login, post, reset} from './helpers.js';

test.beforeEach(() => reset());

test('login shows the Queen Library identity and a working favicon', async ({page}) => {
  await page.goto('/admin/login');
  const logo = page.locator('.cq-brand img:visible');
  await expect(logo).toBeVisible();
  expect(await logo.evaluate(image => image.complete && image.naturalWidth > 0)).toBe(true);
  const favicon = page.locator('link[rel="icon"]');
  expect(await favicon.getAttribute('href')).toContain('favicon');
  const response = await page.request.get(await favicon.getAttribute('href'));
  expect(response.ok()).toBe(true);
  await expect(page.locator('input[type="email"]')).toBeVisible();
  await expect(page.locator('input[type="password"]')).toBeVisible();
  await page.getByRole('link', {name: 'English', exact: true}).click();
  await expect(page.locator('html')).toHaveAttribute('dir', 'ltr');
  await expect(page.getByRole('button', {name: 'Sign in', exact: true})).toBeVisible();
});

test('the mobile transaction menu and history work with the keyboard', async ({page}) => {
  await page.setViewportSize({width: 320, height: 844});
  await login(page, 'cashier');
  await page.goto('/admin/customers');
  const trigger = page.getByRole('button', {name: 'New transaction', exact: true});
  await expect(trigger).toBeInViewport();
  await trigger.focus();
  await page.keyboard.press('Enter');
  const order = page.getByRole('menuitem', {name: 'New service order', exact: true});
  await expect(order).toBeInViewport();
  await page.keyboard.press('Escape');
  await expect(trigger).toBeFocused();
  await page.keyboard.press('Enter');
  await order.press('Enter');
  await expect(page).toHaveURL(/\/admin\/orders$/);
  await page.getByRole('link', {name: 'Order history', exact: true}).press('Enter');
  await expect(page.locator('#order-history')).toBeFocused();
  await expect(page.getByLabel('Find order or customer')).toBeInViewport();
});

test('dark entry screens keep selected fields and cash change readable', async ({page}) => {
  await login(page);
  const item = await post(page, 'stock-item', null, {name: 'Dark layout product', kind: 'retail', unit: 'piece', price: 500, active: 1, request_key: randomUUID()});
  expect(item.status).toBe(200);
  const stock = await post(page, 'stock-adjust', item.body.id, {direction: 'in', quantity: '10', unit_cost: 200, reason: 'Layout fixture', request_key: randomUUID()});
  expect(stock.status).toBe(200);
  await page.getByRole('button', {name: 'User menu', exact: true}).click();
  await page.getByRole('menuitemradio', {name: 'Enable dark theme', exact: true}).click();
  await expect(page.locator('html')).toHaveClass(/dark/);
  for (const path of ['/admin/orders', '/admin/product-sales', '/admin/purchasing', '/admin/schedule']) {
    await page.goto(path);
    await expect(page.locator('html')).toHaveClass(/dark/);
    if (path !== '/admin/schedule') {
      await page.locator('[data-catalog-item]').first().click();
      const cashChange = page.locator('[data-cash-change] > summary');
      if (await cashChange.isVisible()) {
        await cashChange.click();
      }
    }
    const contrasts = await page.locator('.cq-selection .cq-field input, .cq-selection .cq-field select, .cq-change-result, .cq-change-result output, .cq-today').evaluateAll(elements => {
      const rgb = value => (value.match(/[\d.]+/g) || []).map(Number);
      const luminance = color => color.slice(0, 3).map(value => {
        const channel = value / 255;
        return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
      }).reduce((sum, value, index) => sum + value * [0.2126, 0.7152, 0.0722][index], 0);
      return elements.filter(element => element.checkVisibility()).map(element => {
        let surface = element;
        while (surface.parentElement && rgb(getComputedStyle(surface).backgroundColor)[3] === 0) {
          surface = surface.parentElement;
        }
        const text = luminance(rgb(getComputedStyle(element).color));
        const background = luminance(rgb(getComputedStyle(surface).backgroundColor));
        return (Math.max(text, background) + 0.05) / (Math.min(text, background) + 0.05);
      });
    });
    expect(contrasts.length).toBeGreaterThan(0);
    for (const contrast of contrasts) {
      expect(contrast).toBeGreaterThanOrEqual(4.5);
    }
    await page.screenshot({path: `test-results/brand-dark-${path.split('/').pop()}.png`, fullPage: true, animations: 'disabled'});
  }
});

for (const locale of ['ar', 'en']) {
  test(`${locale} daily and entry layouts keep key actions visible at desktop and mobile sizes`, async ({page}) => {
    await login(page);
    const item = await post(page, 'stock-item', null, {name: 'Layout product', kind: 'retail', unit: 'piece', price: 500, active: 1, request_key: randomUUID()});
    expect(item.status).toBe(200);
    const stock = await post(page, 'stock-adjust', item.body.id, {direction: 'in', quantity: '10', unit_cost: 200, reason: 'Layout fixture', request_key: randomUUID()});
    expect(stock.status).toBe(200);
    await page.context().clearCookies();
    await login(page, 'cashier', locale);
    for (const width of [1440, 390]) {
      await page.setViewportSize({width, height: 900});
      for (const path of ['/admin/dashboard', '/admin/orders', '/admin/product-sales', '/admin/purchasing']) {
        await page.goto(path);
        await expect(page.locator('.cq-shell')).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
        if (path === '/admin/dashboard') {
          await expect(page.locator('.cq-daily-shortcuts a')).toHaveCount(3);
          for (const link of await page.locator('.cq-daily-shortcuts a').all()) {
            await expect(link).toBeVisible();
          }
        } else {
          await expect(page.locator('[data-catalog-search]')).toBeVisible();
          await expect(page.locator('.cq-checkout')).toBeVisible();
          await expect(page.locator('[data-entry-submit] [type="submit"]')).toBeVisible();
        }
        await page.screenshot({path: `test-results/brand-${locale}-${width}-${path.split('/').pop()}.png`, fullPage: true, animations: 'disabled'});
      }
    }
  });
}
