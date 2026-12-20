// E2E (Playwright, real browser against the isolated e2e server): Audit history: service reassignment is explained and pagination stays compact on mobile, in both locales.
import {test, expect} from '@playwright/test';
import {db, execute, login, post, reset} from './helpers.js';

test.beforeEach(() => reset());

for (const locale of ['ar', 'en']) {
  test(`${locale} audit explains service reassignment and keeps pagination compact on mobile`, async ({page}) => {
    await login(page, 'admin', locale);
    const employees = db('select id,name from employees where active=1 order by id limit 2');
    const service = db('select id,name from services where active=1 order by id limit 1')[0];
    const draft = await post(page, 'draft', null, {customer_id: 1, lines: [{service_id:service.id, employee_id:employees[0].id}]});
    expect(draft.status).toBe(200);
    expect((await post(page, 'issue', draft.body.id, {policy:'flexible'})).status).toBe(200);
    const line = db(`select id from order_lines where order_id=${draft.body.id}`)[0].id;
    expect((await post(page, 'assign', line, {employee_id:employees[1].id, reason:'Customer requested a different employee'})).status).toBe(200);
    for (let i=0;i<21;i++) {
      execute("insert into audit_events(actor_id,action,entity_type,entity_id,reason,before_json,after_json,posted_at) select actor_id,action,entity_type,entity_id,reason,before_json,after_json,posted_at from audit_events where action='work.assigned' order by id desc limit 1;");
    }
    await page.goto('/admin/audit?activity=assignments');
    const first = page.locator('[data-audit-event]').first();
    await expect(first).toContainText(locale==='ar'?'اتغيّر الموظف المسؤول عن الخدمة':'Service employee changed');
    await expect(first).toContainText(service.name);
    await expect(first).toContainText(employees[0].name);
    await expect(first).toContainText(employees[1].name);
    await expect(first).toContainText('Customer requested a different employee');
    await expect(first).not.toContainText('employee_id');
    for (const width of [1068,360]) {
      await page.setViewportSize({width,height:900});
      expect(await page.evaluate(() => document.documentElement.scrollWidth<=innerWidth)).toBe(true);
      await expect(first.locator('.cq-audit-assignment').getByText(employees[0].name,{exact:true})).toBeVisible();
      await expect(first.locator('.cq-audit-assignment').getByText(employees[1].name,{exact:true})).toBeVisible();
      await page.screenshot({path:`test-results/audit-${locale}-${width}.png`,fullPage:false});
    }
    const pages = page.locator('.cq-audit-pagination');
    expect(await pages.locator('svg').count()).toBe(0);
    expect((await pages.boundingBox()).height).toBeLessThan(180);
    await pages.getByRole('link',{name:locale==='ar'?'الصفحة الجاية':'Next page'}).click();
    await expect(page).toHaveURL(/activity=assignments.*page=2/);
    await expect(page.locator('[data-audit-event]')).toHaveCount(2);
    await page.getByLabel(locale==='ar'?'دور في السجل':'Search activity',{exact:true}).fill('NO-SUCH-ACTIVITY');
    await page.getByRole('button',{name:locale==='ar'?'بحث':'Search',exact:true}).click();
    await expect(page.locator('[data-audit-event]')).toHaveCount(0);
    await expect(page.locator('.cq-empty')).toBeVisible();
  });
}
