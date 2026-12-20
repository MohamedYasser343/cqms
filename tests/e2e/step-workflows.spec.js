// E2E (Playwright, real browser against the isolated e2e server): Step workflows (AT-55): one-screen order, payment validation and single posting, account and shift forms save once.
import {openLoggedSale} from './helpers.js';
import {test,expect} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {login,reset,db,newOrder,form,save,post} from './helpers.js';
const raw=(page,action)=>page.locator(`form[data-operation="${action}"]`).first();
async function expectSingleSave(f) {
 await expect(f.locator('[data-wizard-go]')).toHaveCount(0);
 await expect(f.locator('[data-review-confirm]')).toHaveCount(0);
 await expect(f.locator('[data-wizard-next]')).toBeHidden();
}
test.beforeEach(()=>reset());

test('AT-55 one-screen order keeps multiple services through server rejection in mobile Arabic',async({page})=>{
 await login(page,'admin','ar');await page.setViewportSize({width:390,height:844});await page.goto('/admin/orders');
 let f=form(page,'service-order');await expectSingleSave(f);
 await expect(f.locator('[data-catalog-grid]')).toBeVisible();
 await expect(f.getByRole('button',{name:'حفظ الطلب',exact:true})).toBeDisabled();expect(db('SELECT COUNT(*) n FROM orders')[0].n).toBe(0);
 expect(await f.getByLabel('الخدمة',{exact:true}).evaluate(input=>input.validity.valueMissing)).toBe(true);
 await f.getByLabel('العميل',{exact:true}).selectOption('1');await f.getByLabel('الدفع',{exact:true}).selectOption('0');
 await f.getByLabel('الخدمة',{exact:true}).selectOption('1');await f.getByLabel('تعيين الموظف').selectOption('5');
 await f.getByRole('button',{name:'إضافة خدمة كمان'}).click();await f.getByLabel('الخدمة',{exact:true}).nth(1).selectOption('2');
 await f.locator('[name="lines[0][money__quoted]"]').fill('450');
 const key=await f.locator('[name="request_key"]').inputValue();await save(f,'حفظ الطلب');
 await expect(page.locator('.cq-errors')).toBeVisible();f=form(page,'service-order');await expectSingleSave(f);
 await expect(f.locator('[data-line]')).toHaveCount(2);await expect(f.getByLabel('الخدمة',{exact:true}).nth(1)).toHaveValue('2');
 await expect(f.getByLabel('العميل',{exact:true})).toHaveValue('1');await expect(f.locator('[name="request_key"]')).toHaveValue(key);
 await expect(f.locator('[name="lines[0][money__quoted]"]')).toHaveValue('450');expect(db('SELECT COUNT(*) n FROM orders')[0].n).toBe(0);
 await f.locator('[name="lines[0][reason]"]').fill('تعديل سعر معتمد');
 await f.screenshot({path:'test-results/arabic-order-single-screen-mobile.png'});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
 await save(f,'حفظ الطلب');await openLoggedSale(page,'service');await expect(page).toHaveURL(/order=\d+/);expect(db('SELECT COUNT(*) n FROM orders')[0].n).toBe(1);expect(db('SELECT COUNT(*) n FROM order_lines')[0].n).toBe(2);
});

test('AT-55 payment validates the current task and preserves evidence before one posting',async({page})=>{
 await login(page);const order=await newOrder(page,{policy:'flexible'});let f=form(page,'payment',order);await expectSingleSave(f);
 await f.getByLabel('Payment amount',{exact:true}).fill('100');await f.getByLabel('Payment method').selectOption('2');
 await expect(f.getByLabel('Cash tender',{exact:true})).toBeHidden();await f.getByLabel('External payment reference').fill('x');await save(f,'Receive payment');
 await expect(page.locator('.cq-errors')).toBeVisible();expect(db('SELECT COUNT(*) n FROM payments')[0].n).toBe(0);
 f=form(page,'payment',order);await expect(f.getByLabel('Payment amount',{exact:true})).toHaveValue('100');await expect(f.getByLabel('Payment method')).toHaveValue('2');await expect(f.getByLabel('External payment reference')).toHaveValue('x');
 await f.getByLabel('External payment reference').fill('STEP-CARD-100');await expect(f.getByLabel('External payment reference')).toHaveValue('STEP-CARD-100');
 expect(db('SELECT COUNT(*) n FROM payments')[0].n).toBe(0);await save(f,'Receive payment');await expect(page.locator('.cq-notice')).toBeVisible();
 expect(db(`SELECT amount,external_reference FROM payments WHERE order_id=${order}`)).toEqual([{amount:10000,external_reference:'STEP-CARD-100'}]);
});

test('AT-55 normal account and shift forms save once while stock adjustment retains compact confirmation',async({page})=>{
 await login(page);
 for(const route of ['orders','catalog','cash','schedule','administration']){
  await page.goto('/admin/'+route);
  expect(await page.locator('form[data-operation]:not([data-guided])').evaluateAll(forms=>forms.every(f=>!f.querySelector('[data-wizard-go]')&&!f.querySelector('[data-review-confirm]')))).toBe(true);
 }
 let f=form(page,'user');await expectSingleSave(f);await f.getByLabel('Account name').fill('Step Staff');await f.getByLabel('Account email').fill('steps@cqms.test');await f.getByLabel('Employee code').fill('STEP-STAFF');
 await f.getByLabel('Account password').fill('Step-workflow-password!');await f.getByLabel('Employee',{exact:true}).check();expect(db("SELECT COUNT(*) n FROM users WHERE email='steps@cqms.test'")[0].n).toBe(0);
 await save(f,'Create account');await expect(page.locator('.cq-notice')).toBeVisible();expect(db("SELECT COUNT(*) n FROM users WHERE email='steps@cqms.test'")[0].n).toBe(1);
 expect(JSON.parse(db("SELECT roles FROM users WHERE email='steps@cqms.test'")[0].roles)).toContain('employee');
 await page.goto('/admin/schedule');f=form(page,'schedule');await expectSingleSave(f);await f.getByLabel('Employee',{exact:true}).selectOption('5');
 await save(f,'Add assignment');expect(await f.getByLabel('Schedule start').evaluate(input=>input.validity.valueMissing)).toBe(true);
 await f.getByLabel('Schedule start').fill('2030-01-07T09:00');await f.getByLabel('Schedule end').fill('2030-01-07T17:00');await save(f,'Add assignment');await expect(page.locator('.cq-notice')).toBeVisible();
 expect(db("SELECT COUNT(*) n FROM schedule_entries WHERE employee_id=5 AND starts_at LIKE '2030-01-07%' ")[0].n).toBe(1);
 const item=await post(page,'stock-item',null,{code:'COMPACT',name:'Compact confirmation item',kind:'retail',unit:'piece',price:1000,active:1,request_key:randomUUID()});expect(item.status).toBe(200);
 await page.goto(`/admin/inventory?item=${item.body.id}#item-${item.body.id}`);f=form(page,'stock-adjust',item.body.id);
 await f.getByLabel('Quantity',{exact:true}).fill('1');await f.getByLabel('Incoming unit cost',{exact:true}).fill('10');await f.getByLabel('Adjustment reason',{exact:true}).fill('Counted opening stock');
 await expect(f.locator('[data-wizard-next]')).toBeHidden();await expect(f.locator('.cq-wizard-step')).toHaveCount(1);await expect(f.locator('[data-wizard-go]')).toHaveCount(2);
 await f.getByRole('button',{name:'Record opening stock',exact:true}).click();await expect(f.locator('.cq-confirm-panel')).toBeVisible();expect(db('SELECT COUNT(*) n FROM stock_movements')[0].n).toBe(0);
 await f.locator('[data-review-back]').click();await expect(f.getByLabel('Quantity',{exact:true})).toHaveValue('1');await save(f,'Record opening stock');
 expect(db('SELECT quantity FROM stock_movements')).toEqual([{quantity:1000}]);
 await page.goto('/admin/orders');await raw(page,'service-order').screenshot({path:'test-results/english-order-single-screen-desktop.png'});
});

for(const locale of ['ar','en'])test(`optional customer and removable service rows preserve order and legacy draft values through validation ${locale}`,async({page})=>{
 test.setTimeout(120000);await login(page,'admin',locale);await page.goto('/admin/orders');
 const labels=locale==='ar'?{customer:'العميل',service:'الخدمة',employee:'تعيين الموظف',add:'إضافة خدمة كمان',remove:'إزالة الخدمة',placeholder:'عميل مش مسجل أو عميل جديد'}:{customer:'Customer',service:'Service',employee:'Assign employee',add:'Add another service',remove:'Remove service',placeholder:'Walk-in or new customer'};
 let f=form(page,'service-order');await expect(f.getByLabel(labels.customer,{exact:true})).toHaveValue('');await expect(f.getByLabel(labels.customer,{exact:true}).locator('option:checked')).toHaveText(labels.placeholder);
 await f.getByLabel(labels.customer,{exact:true}).selectOption('1');await f.getByLabel(locale==='ar'?'الدفع':'Payment',{exact:true}).selectOption('0');
 await expect(f.getByRole('button',{name:labels.remove,exact:true})).toBeDisabled();
 await f.getByLabel(labels.service,{exact:true}).selectOption('1');await f.getByLabel(labels.employee,{exact:true}).selectOption('5');
 await f.locator('[name="lines[0][money__quoted]"]').fill('450');
 await f.getByRole('button',{name:labels.add,exact:true}).click();await f.getByRole('button',{name:labels.add,exact:true}).click();
 await f.getByLabel(labels.service,{exact:true}).nth(2).selectOption('2');await f.getByLabel(labels.employee,{exact:true}).nth(2).selectOption('6');
 await f.getByRole('button',{name:labels.remove,exact:true}).nth(1).click();
 await expect(f.locator('[data-line]')).toHaveCount(2);await expect(f.locator('[name="lines[1][service_id]"]')).toHaveValue('2');await expect(f.locator('[name="lines[1][employee_id]"]')).toHaveValue('6');
 await expectSingleSave(f);await save(f,locale==='ar'?'حفظ الطلب':'Save order');
 await expect(page.locator('.cq-errors')).toBeVisible();f=form(page,'service-order');await expect(f.getByLabel(labels.customer,{exact:true})).toHaveValue('1');
 await expect(f.locator('[data-line]')).toHaveCount(2);await expect(f.locator('[name="lines[0][money__quoted]"]')).toHaveValue('450');await expect(f.locator('[name="lines[1][service_id]"]')).toHaveValue('2');
 await f.locator('[name="lines[0][reason]"]').fill('Approved quoted price');await save(f,locale==='ar'?'حفظ الطلب':'Save order');await openLoggedSale(page,'service');await expect(page).toHaveURL(/order=\d+/);
 const order=Number(new URL(page.url()).searchParams.get('order'));expect(db(`select service_id,employee_id,quoted from order_lines where order_id=${order} order by sequence`)).toEqual([{service_id:1,employee_id:5,quoted:45000},{service_id:2,employee_id:6,quoted:40000}]);
 const draft=await post(page,'draft',null,{customer_id:1,lines:[{service_id:1,employee_id:5,quoted:45000,reason:'Approved quoted price'},{service_id:2,employee_id:6}]});expect(draft.status).toBe(200);
 await page.goto('/admin/orders?order='+draft.body.id);const edit=form(page,'edit-draft',draft.body.id);await edit.getByLabel(locale==='ar'?'خدمة المسودة':'Draft service',{exact:true}).first().selectOption('1');
 await edit.getByRole('button',{name:labels.remove,exact:true}).first().click();await expect(edit.locator('[data-line]')).toHaveCount(1);await expect(edit.getByRole('button',{name:labels.remove,exact:true})).toBeDisabled();
 await edit.locator('[name="lines[0][money__quoted]"]').fill('450');await save(edit,locale==='ar'?'حفظ المسودة':'Save draft');await expect(page.locator('.cq-errors')).toBeVisible();
 const retry=form(page,'edit-draft',draft.body.id);await retry.locator('[name="lines[0][money__quoted]"]').fill('450');await expect(retry.locator('[data-line]')).toHaveCount(1);await expect(retry.locator('[name="lines[0][service_id]"]')).toHaveValue('2');
 await retry.locator('[name="lines[0][reason]"]').fill('Approved draft price change');await save(retry,locale==='ar'?'حفظ المسودة':'Save draft');expect(db(`select service_id,employee_id,quoted from order_lines where order_id=${draft.body.id}`)).toEqual([{service_id:2,employee_id:6,quoted:45000}]);
});
