import {test,expect} from '@playwright/test';
import {login,reset,db,newOrder,form,save} from './helpers.js';
const raw=(page,action)=>page.locator(`form[data-operation="${action}"]`).first();
const next=async f=>f.locator('[data-wizard-next]').click();
const review=async f=>f.locator('[data-review-start]').click();
const confirm=async f=>f.locator('[data-review-confirm]').click();
test.beforeEach(()=>reset());

test('AT-55 step form keeps multi-service order values through Back and server rejection in mobile Arabic',async({page})=>{
 await login(page,'admin','ar');await page.setViewportSize({width:390,height:844});await page.goto('/admin/orders');
 let f=raw(page,'draft');await expect(f.locator('[aria-current="step"]')).toHaveText('اختر العميل');
 await expect(f.getByLabel('الخدمة',{exact:true})).toBeHidden();await f.getByLabel('العميل',{exact:true}).selectOption('1');await next(f);
 await expect(f.locator('[aria-current="step"]')).toHaveText('اختر الخدمات');await review(f);
 await expect(f.locator('.cq-confirm-panel')).toBeHidden();expect(db('SELECT COUNT(*) n FROM orders')[0].n).toBe(0);
 await f.getByLabel('الخدمة',{exact:true}).selectOption('1');await f.getByLabel('تعيين الموظف').selectOption('5');
 await f.getByRole('button',{name:'إضافة خدمة أخرى'}).click();await f.getByLabel('الخدمة',{exact:true}).nth(1).selectOption('2');
 const advanced=f.locator('[data-line]').first().locator('.cq-advanced');await advanced.locator('summary').click();await advanced.locator('input').first().fill('450');
 await f.locator('[data-wizard-back]').click();await expect(f.getByLabel('العميل',{exact:true})).toHaveValue('1');await next(f);
 await expect(f.getByLabel('الخدمة',{exact:true}).nth(1)).toHaveValue('2');await review(f);
 await expect(f.locator('[data-review-values]')).toContainText('Service A');await expect(f.locator('[data-review-values]')).toContainText('Service B');
 expect(db('SELECT COUNT(*) n FROM orders')[0].n).toBe(0);await confirm(f);
 await expect(page.locator('.cq-errors')).toBeVisible();f=raw(page,'draft');await next(f);
 await expect(f.locator('[data-line]')).toHaveCount(2);await expect(f.getByLabel('الخدمة',{exact:true}).nth(1)).toHaveValue('2');
 await f.locator('[data-line]').first().locator('.cq-advanced input').last().fill('تعديل سعر معتمد');
 await f.screenshot({path:'test-results/arabic-order-steps-mobile.png'});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
 await review(f);await confirm(f);await expect(page).toHaveURL(/order=\d+/);expect(db('SELECT COUNT(*) n FROM orders')[0].n).toBe(1);expect(db('SELECT COUNT(*) n FROM order_lines')[0].n).toBe(2);
});

test('AT-55 payment steps validate the current task and preserve evidence before one posting',async({page})=>{
 await login(page);const order=await newOrder(page,{policy:'flexible'});const f=raw(page,'payment');
 await expect(f.locator('[data-wizard-go]')).toHaveText(['Payment terms','Payment evidence','Choose receipt allocations','Review and confirm']);
 await next(f);await expect(f.locator('[aria-current="step"]')).toHaveText('Payment terms');
 await f.getByLabel('Payment amount',{exact:true}).fill('100');await f.getByLabel('Payment method').selectOption('2');await next(f);
 await expect(f.getByLabel('Cash tender',{exact:true})).toBeHidden();await f.getByLabel('External payment reference').fill('STEP-CARD-100');
 await next(f);await review(f);await expect(f.locator('[data-review-values]')).toContainText('STEP-CARD-100');expect(db('SELECT COUNT(*) n FROM payments')[0].n).toBe(0);
 await f.locator('[data-review-back]').click();await f.locator('[data-wizard-back]').click();await expect(f.getByLabel('External payment reference')).toHaveValue('STEP-CARD-100');
 await next(f);await review(f);await confirm(f);await expect(page.locator('.cq-notice')).toBeVisible();expect(db(`SELECT COUNT(*) n FROM payments WHERE order_id=${order}`)[0].n).toBe(1);
});

test('AT-55 every guided operation renders step controls and native account and shift creation follows them',async({page})=>{
 await login(page);
 for(const route of ['orders','catalog','cash','schedule','administration']){
  await page.goto('/admin/'+route);
  expect(await page.locator('form[data-guided]').evaluateAll(forms=>forms.every(f=>f.dataset.wizardReady==='1'&&f.querySelectorAll('[data-wizard-go]').length===f.querySelectorAll('.cq-wizard-step').length+1&&f.querySelectorAll('[aria-current="step"]').length===1))).toBe(true);
 }
 let f=raw(page,'user');await f.getByLabel('Account name').fill('Step Staff');await f.getByLabel('Account email').fill('steps@cqms.test');await f.getByLabel('Employee code').fill('STEP-STAFF');await next(f);
 await f.getByLabel('Account password').fill('Step-workflow-password!');await f.getByLabel('Employee',{exact:true}).check();await review(f);expect(db("SELECT COUNT(*) n FROM users WHERE email='steps@cqms.test'")[0].n).toBe(0);await confirm(f);await expect(page.locator('.cq-notice')).toBeVisible();expect(db("SELECT COUNT(*) n FROM users WHERE email='steps@cqms.test'")[0].n).toBe(1);
 await page.goto('/admin/schedule');f=raw(page,'template');await f.getByLabel('Template name').fill('Stepped shift');await next(f);await review(f);await expect(f.locator('.cq-confirm-panel')).toBeHidden();
 await f.getByLabel('Template start').fill('09:00');await f.getByLabel('Template end').fill('17:00');await review(f);await confirm(f);await expect(page.locator('.cq-notice')).toBeVisible();expect(db("SELECT COUNT(*) n FROM shift_templates WHERE name='Stepped shift'")[0].n).toBe(1);
 await page.goto('/admin/orders');f=raw(page,'draft');await f.screenshot({path:'test-results/english-order-steps-desktop.png'});
});

for(const locale of ['ar','en'])test(`optional customer and removable service rows preserve draft values and validation ${locale}`,async({page})=>{
 test.setTimeout(120000);await login(page,'admin',locale);await page.goto('/admin/orders');
 const labels=locale==='ar'?{customer:'العميل',service:'الخدمة',employee:'تعيين الموظف',add:'إضافة خدمة أخرى',remove:'إزالة الخدمة',placeholder:'اختر العميل (اختياري)'}:{customer:'Customer',service:'Service',employee:'Assign employee',add:'Add another service',remove:'Remove service',placeholder:'Choose a customer (optional)'};
 let f=raw(page,'draft');await expect(f.getByLabel(labels.customer,{exact:true})).toHaveValue('');await expect(f.getByLabel(labels.customer,{exact:true}).locator('option:checked')).toHaveText(labels.placeholder);
 await f.getByLabel(labels.customer,{exact:true}).selectOption('1');await next(f);
 await expect(f.getByRole('button',{name:labels.remove,exact:true})).toBeDisabled();
 await f.getByLabel(labels.service,{exact:true}).selectOption('1');await f.getByLabel(labels.employee,{exact:true}).selectOption('5');
 const advanced=f.locator('[data-line]').first().locator('.cq-advanced');await advanced.locator('summary').click();await advanced.locator('input').first().fill('450');
 await f.getByRole('button',{name:labels.add,exact:true}).click();await f.getByRole('button',{name:labels.add,exact:true}).click();
 await f.getByLabel(labels.service,{exact:true}).nth(2).selectOption('2');await f.getByLabel(labels.employee,{exact:true}).nth(2).selectOption('6');
 await f.getByRole('button',{name:labels.remove,exact:true}).nth(1).click();
 await expect(f.locator('[data-line]')).toHaveCount(2);await expect(f.locator('[name="lines[1][service_id]"]')).toHaveValue('2');await expect(f.locator('[name="lines[1][employee_id]"]')).toHaveValue('6');
 await review(f);await expect(f.locator('.cq-confirm-panel')).toBeVisible();await confirm(f);
 await expect(page.locator('.cq-errors')).toBeVisible();f=raw(page,'draft');await expect(f.getByLabel(labels.customer,{exact:true})).toHaveValue('1');await next(f);
 await expect(f.locator('[data-line]')).toHaveCount(2);await expect(f.locator('[name="lines[0][money__quoted]"]')).toHaveValue('450');await expect(f.locator('[name="lines[1][service_id]"]')).toHaveValue('2');
 await f.locator('[name="lines[0][reason]"]').fill('Approved quoted price');await review(f);await confirm(f);await expect(page).toHaveURL(/order=\d+/);
 const order=Number(new URL(page.url()).searchParams.get('order'));expect(db(`select service_id,employee_id,quoted from order_lines where order_id=${order} order by sequence`)).toEqual([{service_id:1,employee_id:5,quoted:45000},{service_id:2,employee_id:6,quoted:40000}]);
 const edit=form(page,'edit-draft',order);await edit.getByLabel(locale==='ar'?'خدمة المسودة':'Draft service',{exact:true}).first().selectOption('1');
 await edit.getByRole('button',{name:labels.remove,exact:true}).first().click();await expect(edit.locator('[data-line]')).toHaveCount(1);await expect(edit.getByRole('button',{name:labels.remove,exact:true})).toBeDisabled();
 await edit.locator('[name="lines[0][money__quoted]"]').fill('450');await save(edit,locale==='ar'?'حفظ المسودة':'Save draft');await expect(page.locator('.cq-errors')).toBeVisible();
 const retry=form(page,'edit-draft',order);await retry.locator('[name="lines[0][money__quoted]"]').fill('450');await expect(retry.locator('[data-line]')).toHaveCount(1);await expect(retry.locator('[name="lines[0][service_id]"]')).toHaveValue('2');
 await retry.locator('[name="lines[0][reason]"]').fill('Approved draft price change');await save(retry,locale==='ar'?'حفظ المسودة':'Save draft');expect(db(`select service_id,employee_id,quoted from order_lines where order_id=${order}`)).toEqual([{service_id:2,employee_id:6,quoted:45000}]);
});
