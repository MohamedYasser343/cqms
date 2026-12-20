// E2E (Playwright, real browser against the isolated e2e server): Visual management: calendar overlap recovery, one-save payment, charts reconcile receipts/refunds/cash variance, empty and failed-read states.
import { test, expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { login, form, save, db, post, reset, newOrder, execute } from './helpers.js';

test.beforeEach(() => reset());

const noOverflow = async page => expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);

test('Arabic one-save calendar, overlap recovery, editing and overnight continuity', async ({ page, browser }) => {
    await login(page, 'manager', 'ar');
    await page.goto('/admin/schedule?week=2026-10-05&employee_filter=5');
    await page.locator('[data-add-shift][data-employee="5"][data-date="2026-10-05"]').click();
    let assignment = form(page, 'schedule');
    await expect(assignment.getByLabel('الموظف', { exact: true })).toHaveValue('5');
    await expect(assignment.getByLabel('بداية الوردية', { exact: true })).toHaveValue('2026-10-05T09:00');
    await save(assignment, 'إضافة الوردية');await expect(page.locator('.cq-notice')).toBeVisible();
    const shift = db('SELECT * FROM schedule_entries')[0];expect(shift.status).toBe('published');
    const context = await browser.newContext();const employee = await context.newPage();await login(employee,'employee','ar');
    await employee.goto('/admin/schedule?week=2026-10-05&employee_filter=6');await expect(employee.locator('[data-shift]')).toHaveCount(1);
    await page.locator('[data-add-shift][data-date="2026-10-05"]').click();
    assignment=form(page,'schedule');const key=await assignment.locator('[name="request_key"]').inputValue();
    await save(assignment,'إضافة الوردية');await expect(page.locator('.cq-errors')).toContainText('متداخلة');
    await expect(form(page,'schedule').getByLabel('بداية الوردية',{exact:true})).toHaveValue('2026-10-05T09:00');
    await expect(form(page,'schedule').locator('[name="request_key"]')).toHaveValue(key);
    assignment=form(page,'schedule');await assignment.getByLabel('بداية الوردية',{exact:true}).fill('2026-10-05T17:00');await assignment.getByLabel('نهاية الوردية',{exact:true}).fill('2026-10-05T19:00');
    await save(assignment,'إضافة الوردية');await expect(page.locator('.cq-notice')).toBeVisible();
    const overnight=await post(page,'schedule',null,{employee_id:5,starts_at:'2026-10-09T22:00',ends_at:'2026-10-10T06:00'});expect(overnight.status).toBe(200);
    await page.goto('/admin/schedule?week=2026-10-05&employee_filter=5');await expect(page.locator(`[data-shift="${overnight.body.id}"]`)).toContainText('22:00–24:00');
    await page.locator(`[data-shift="${shift.id}"]`).click();const edit=form(page,'schedule',shift.id);
    await edit.getByLabel('نهاية الوردية',{exact:true}).fill('2026-10-05T16:00');await save(edit,'حفظ الوردية');await expect(page.locator('.cq-notice')).toBeVisible();
    expect(db(`SELECT COUNT(*) n FROM audit_events WHERE action='schedule.saved' AND entity_id=${shift.id}`)[0].n).toBe(2);
    await page.locator('#weekly-planner').screenshot({path:'test-results/arabic-shift-calendar.png'});
    await page.getByRole('link',{name:'الأسبوع التالي',exact:true}).click();await expect(page.locator(`[data-shift="${overnight.body.id}"]`)).toContainText('00:00–06:00');
    await employee.goto('/admin/schedule?week=2026-10-12');await employee.setViewportSize({width:390,height:844});await noOverflow(employee);
    await expect(employee.locator('[data-calendar]')).toContainText('00:00–06:00');await employee.locator('#weekly-planner').screenshot({path:'test-results/arabic-mobile-calendar.png'});
    await page.setViewportSize({width:390,height:844});await noOverflow(page);await page.screenshot({path:'test-results/arabic-mobile-schedule-manager.png',fullPage:true});
    await context.close();
});



test('AT-54 AT-55 one-save payment validates, retains retry fields and records once', async ({ page }) => {
    await login(page);
    const id=await newOrder(page,{policy:'flexible',services:['1']});
    await page.goto('/admin/orders?order='+id);
    const payment=form(page,'payment',id);
    await payment.getByLabel('Payment method',{exact:true}).selectOption('2');
    await expect(payment.getByLabel('Cash tender',{exact:true})).toBeHidden();
    await expect(payment.locator('.cq-confirm-panel')).toHaveCount(0);
    await expect(payment.locator('[data-wizard-status]')).toBeHidden();
    const requestKey=await payment.locator('[name="request_key"]').inputValue();
    await payment.getByLabel('Payment amount',{exact:true}).fill('600.01');
    await payment.getByLabel('External payment reference').fill('CONFIRMED-NONCASH');
    await save(payment,'Receive payment');
    await expect(page.locator('.cq-errors')).toBeVisible();
    expect(db('SELECT COUNT(*) n FROM payments')[0].n).toBe(0);
    await expect(payment.getByLabel('Payment amount',{exact:true})).toHaveValue('600.01');
    await expect(payment.getByLabel('Payment method',{exact:true})).toHaveValue('2');
    await expect(payment.getByLabel('External payment reference')).toHaveValue('CONFIRMED-NONCASH');
    await expect(payment.locator('[name="request_key"]')).toHaveValue(requestKey);
    await payment.getByLabel('Payment amount',{exact:true}).fill('100.50');
    await save(payment,'Receive payment');
    await expect(page.locator('.cq-notice')).toContainText('Saved successfully');
    await expect(page.locator('.cq-notice-next')).toContainText('Print the receipt');
    expect(db('SELECT COUNT(*) n FROM payments')[0].n).toBe(1);
    expect(db('SELECT amount FROM payments')[0].amount).toBe(10050);
    expect(db('SELECT COUNT(*) n FROM cash_movements')[0].n).toBe(0);
    for(let index=0;index<9;index++)expect((await post(page,'customer',null,{name:`Choice ${index}`,contact:'010'+index})).status).toBe(200);
    await page.goto('/admin/orders');
    const draft=form(page,'service-order');await expect(draft.locator('[name="notes"]')).toHaveCount(0);
    await draft.getByLabel('Search choices for Customer').fill('Choice 8');
    await draft.getByLabel('Customer',{exact:true}).selectOption({label:'Choice 8 · 0108'});
    await expect(draft.getByLabel('Customer',{exact:true})).not.toHaveValue('');
});

test('AT-57 AT-58 charts reconcile receipts, refunds, service value and cash variance with drill-through', async ({ page, browser }) => {
    test.setTimeout(120000);await login(page);
    const order=await newOrder(page,{policy:'flexible'});
    await page.goto('/admin/cash');let f=form(page,'open-session');await f.getByLabel('Opening float',{exact:true}).fill('100');await save(f,'Open cash session');
    await page.goto('/admin/orders?order='+order);f=form(page,'payment',order);await f.getByLabel('Payment amount',{exact:true}).fill('100');await f.getByLabel('Cash tender',{exact:true}).fill('100');await save(f,'Receive payment');
    f=form(page,'payment',order);await f.getByLabel('Payment method').selectOption('2');await f.getByLabel('Payment amount',{exact:true}).fill('900');await f.getByLabel('External payment reference').fill('CARD-900');await save(f,'Receive payment');
    for(const line of db(`SELECT id FROM order_lines WHERE order_id=${order}`)){expect((await post(page,'start',line.id,{reason:'Manager execution'})).status).toBe(200);expect((await post(page,'complete',line.id,{reason:'Manager completion'})).status).toBe(200);}
    const line=db(`SELECT id FROM order_lines WHERE order_id=${order} ORDER BY id`)[0].id;expect((await post(page,'credit',line,{amount:10000,reason:'Approved partial service credit'})).status).toBe(200);
    const allocation=db('SELECT a.id FROM payment_allocations a JOIN payments p ON p.id=a.payment_id WHERE p.method_id=2 ORDER BY a.id')[0].id;
    const request=await post(page,'refund-request',order,{amount:10000,method_id:2,reason:'Return approved credit',allocations:{[allocation]:10000}});expect(request.status).toBe(200);
    await page.goto('/admin/orders?order='+order);f=form(page,'refund-approve',request.body.id);await f.getByLabel('Refund review reason').fill('Verified service credit');await save(f,'Approve refund');
    f=form(page,'disburse',request.body.id);await f.getByLabel('External refund evidence').fill('CARD-RETURN-100');await save(f,'Disburse refund');
    await page.goto('/admin/cash');const session=db('SELECT id FROM cash_sessions')[0].id;f=form(page,'close-session',session);await f.getByLabel('Counted cash',{exact:true}).fill('190');await f.getByLabel('Explain the difference').fill('Actual short count verified');await save(f,'Close drawer');
    const localDate=utc=>new Date(utc+'Z').toLocaleDateString('en-CA',{timeZone:'Africa/Cairo'});
    const from=localDate(db('SELECT opened_at FROM cash_sessions')[0].opened_at);
    const to=localDate(db('SELECT posted_at FROM refunds')[0].posted_at);
    await page.goto('/language/ar');await page.goto(`/admin/reports?from=${from}&to=${to}`);
    await expect(page.locator('[data-chart]')).toHaveCount(6);
    await page.locator('#collection-trend .cq-chart-data > summary').click();
    for(const [metric,value] of [['gross',100000],['refunds',10000],['net',90000]])expect(await page.locator(`[data-series="${metric}"]`).evaluateAll(nodes=>nodes.reduce((sum,node)=>sum+Number(node.dataset.value),0))).toBe(value);
    expect(await page.locator('[data-chart="delivery-value"] [data-value]').evaluateAll(nodes=>nodes.reduce((sum,node)=>sum+Number(node.dataset.value),0))).toBe(90000);
    await expect(page.locator('[data-chart="cash-variance"] [data-value]')).toHaveAttribute('data-value','-1000');
    await expect(page.locator('[data-chart-balance="due"]')).toHaveAttribute('data-value','0');await expect(page.locator('[data-chart-balance="refund_due"]')).toHaveAttribute('data-value','0');
    await page.locator('[data-chart="delivery-states"] a[href*="delivery_state=completed"]').click();
    await expect(page).toHaveURL(/delivery_state=completed/);await expect(page.locator('#report-orders')).toContainText('Test Customer');
    await page.screenshot({path:'test-results/arabic-report-charts.png',fullPage:true});
    const downloadPromise=page.waitForEvent('download');await page.getByRole('link',{name:'تصدير التحصيلات CSV'}).click();const download=await downloadPromise;await download.saveAs('test-results/visual-collections.csv');
    const text=(await import('node:fs')).readFileSync('test-results/visual-collections.csv','utf8');expect(text).toContain('90000');
    await page.emulateMedia({media:'print'});await expect(page.locator('.fi-sidebar-close-overlay')).toBeHidden();await expect(page.locator('[data-chart="collection-trend"]')).toBeVisible();await expect(page.locator('#collection-trend .cq-chart-data table')).toBeVisible();await page.pdf({path:'test-results/arabic-report-charts.pdf',format:'A4',printBackground:true});await page.emulateMedia({media:'screen'});
    await page.setViewportSize({width:390,height:844});await noOverflow(page);await page.locator('[data-chart="collection-trend"]').screenshot({path:'test-results/arabic-mobile-chart.png'});
    const context=await browser.newContext();const employee=await context.newPage();await login(employee,'employee','ar');expect((await employee.goto('/admin/reports')).status()).toBe(403);expect((await employee.request.get('/reports/export')).status()).toBe(403);await context.close();
});

test('AT-56 AT-58 empty charts, local assets and real report read failure recover without invented zeroes', async ({ page, baseURL }) => {
    await login(page,'manager','ar');
    const applicationOrigin=new URL(baseURL).origin;
    const external=[];page.on('request', request=>{if(new URL(request.url()).origin!==applicationOrigin)external.push(request.url());});
    await page.goto('/admin/reports?from=2025-01-01&to=2025-01-31');
    await expect(page.locator('[data-chart="collection-trend"]')).toContainText('مافيش تحصيلات أو مبالغ اتردّت في الفترة دي.');await expect(page.locator('[data-chart="cash-variance"]')).toContainText('مافيش سجلات في الفترة دي.');
    await page.locator('[data-chart="delivery-states"] .cq-help > summary').focus();await page.keyboard.press('Enter');await expect(page.locator('[data-chart="delivery-states"] .cq-help')).toHaveAttribute('open','');
    expect(external).toEqual([]);
    execute('ALTER TABLE payments RENAME TO payments_unavailable');
    try {
        expect((await page.reload()).status()).toBe(200);
        await expect(page.getByRole('alert')).toContainText('التقارير مش متاحة مؤقتًا.');
        await expect(page.locator('[data-chart]')).toHaveCount(0);
    } finally { execute('ALTER TABLE payments_unavailable RENAME TO payments'); }
    await page.getByRole('link',{name:'حاول تاني',exact:true}).click();await expect(page.locator('[data-chart]')).toHaveCount(6);
    await page.goto('/language/en');await page.goto('/admin/reports?from=2025-01-01&to=2025-01-31');await expect(page.locator('html')).toHaveAttribute('dir','ltr');await expect(page.locator('[data-chart="collection-trend"]')).toContainText('No collections or refunds');
});
