// E2E (Playwright, real browser against the isolated e2e server): Discounts: fixed and percent discounts with live cash change, printed gross/discount/net, and 100 percent discounts without payment.
import {test,expect} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {db,login,post,reset} from './helpers.js';

test.beforeEach(()=>reset());

async function productFixture(page){
 const item=await post(page,'stock-item',null,{code:'DISCOUNT',name:'قلم جاف',kind:'retail',unit:'قطعة',price:10000,active:1,request_key:randomUUID()});expect(item.status).toBe(200);
 expect((await post(page,'stock-adjust',item.body.id,{direction:'in',quantity:'10',unit_cost:2000,reason:'Discount fixture',request_key:randomUUID()})).status).toBe(200);return item.body.id;
}

test('cashier applies a fixed service discount with live cash change and no anonymous customer on receipt',async({page})=>{
 await login(page,'cashier');expect((await post(page,'open-session',null,{drawer_id:1,opening_float:10000})).status).toBe(200);
 await page.goto('/admin/orders');const f=page.locator('form[data-operation="service-order"]');await f.locator('[data-catalog-item="1"]').click();
 await f.locator('[data-sale-discount]>summary').click();await f.locator('[name="discount[kind]"]').selectOption('fixed');await f.locator('[name="discount[money__amount]"]').fill('601');
 await expect(f.locator('[data-discount-error]')).toBeVisible();await expect(f.locator('[data-review-start]')).toBeDisabled();
 await f.locator('[name="discount[kind]"]').selectOption('percent');await f.locator('[name="discount[percent]"]').fill('10');await expect(f.locator('[data-service-total]')).toHaveText('EGP 540.00');
 await f.locator('[name="discount[kind]"]').selectOption('');await expect(f.locator('[data-service-total]')).toHaveText('EGP 600.00');
 await f.locator('[name="discount[kind]"]').selectOption('fixed');await f.locator('[name="discount[money__amount]"]').fill('60');
 await f.locator('[data-cash-change]>summary').click();await f.locator('[name="checkout[money__tendered]"]').fill('600');await expect(f.locator('[data-entry-change]')).toHaveText('EGP 60.00');
 await f.locator('[data-review-start]').click();await expect(page).toHaveURL(/\/admin\/dashboard$/);
 const order=db('select * from orders order by id desc limit 1')[0];expect(order.discount_amount).toBe(6000);expect(db(`select quoted from order_lines where order_id=${order.id}`)[0].quoted).toBe(54000);
 const payment=db(`select * from payments where order_id=${order.id}`)[0];expect(payment.amount).toBe(54000);expect(payment.change).toBe(6000);
 await page.goto('/print/payment/'+payment.id);await expect(page.locator('.print-meta')).not.toContainText('Customer');await expect(page.locator('.print-totals')).toContainText('Discount');await expect(page.locator('.print-totals')).toContainText('EGP 540.00');
});

test('Arabic product discount calculates percentages and prints gross discount and net',async({page})=>{
 await login(page,'admin','ar');const item=await productFixture(page);await page.goto('/admin/product-sales');const f=page.locator('form[data-operation="product-sale"]');await f.locator(`[data-catalog-item="${item}"]`).click();await f.locator(`[data-catalog-item="${item}"]`).click();
 await f.locator('[data-sale-discount]>summary').click();await f.locator('[name="discount[kind]"]').selectOption('percent');await f.locator('[name="discount[percent]"]').fill('٢٥');await expect(f.locator('[data-entry-total]')).toHaveText('ج.م 150.00');
 await f.locator('[data-entry-choice-group="checkout[method_id]"] [data-choice-value="2"]').click();await f.locator('[name="checkout[external_reference]"]').fill('DISCOUNT-CARD');
 await page.setViewportSize({width:390,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);await f.locator('[data-sale-discount]').scrollIntoViewIfNeeded();await page.screenshot({path:'test-results/discount-ar-mobile.png',fullPage:false});
 await f.locator('[data-review-start]').click();await expect(page).toHaveURL(/\/admin\/dashboard$/);
 const sale=db('select * from product_sales order by id desc limit 1')[0];expect(sale.discount_amount).toBe(5000);expect(db(`select amount from commerce_settlements where document_id=${sale.id} and document_type='sale'`)[0].amount).toBe(15000);
 await page.goto('/commerce/print/sale/'+sale.id);await expect(page.locator('.print-meta')).not.toContainText('العميل');await expect(page.locator('.print-totals')).toContainText('الإجمالي قبل الخصم');await expect(page.locator('.print-totals')).toContainText('ج.م 200.00');await expect(page.locator('.print-totals')).toContainText('ج.م 50.00');await expect(page.locator('.print-totals')).toContainText('ج.م 150.00');
});

for(const kind of ['service','product']){
 test(`${kind} 100 percent discount saves after partial mode without customer drawer or payment`,async({page})=>{
  await login(page);const item=kind==='product'?await productFixture(page):null;await page.goto(kind==='service'?'/admin/orders':'/admin/product-sales');const f=page.locator(`form[data-operation="${kind==='service'?'service-order':'product-sale'}"]`);await f.locator(`[data-catalog-item="${item||1}"]`).click();
  await f.locator('[data-entry-choice-group="collect_now"] [data-choice-value="2"]').click();await f.locator('[data-sale-discount]>summary').click();await f.locator('[name="discount[kind]"]').selectOption('percent');await f.locator('[name="discount[percent]"]').fill('100');
  await expect(f.locator('[data-discount-free]')).toBeVisible();await expect(f.locator('[data-entry-payment]')).toBeHidden();await expect(f.locator('[data-checkout-cash]')).toBeHidden();
  await f.locator('[data-review-start]').click();await expect(page).toHaveURL(/\/admin\/dashboard$/);expect(db('select count(*) n from payments')[0].n).toBe(0);expect(db('select count(*) n from commerce_settlements')[0].n).toBe(0);expect(db('select count(*) n from cash_sessions')[0].n).toBe(0);
 });
}
