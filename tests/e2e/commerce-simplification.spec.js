// E2E (Playwright, real browser against the isolated e2e server): Simplified commerce: walk-in checkout and receipt, purchase and whole-delivery receiving, materials on assigned services, partial refunds.
import { test, expect } from '@playwright/test';
import { login, reset, form, save, post, db } from './helpers.js';
import { randomUUID } from 'node:crypto';

const keyed = data => ({...data, request_key:randomUUID()});
test.beforeEach(() => reset());
async function stock(page, code='SIMPLE',kind='retail') {
 const result=await post(page,'stock-item',null,keyed({code,name:code,kind,unit:'piece',price:5000,active:1}));
 expect(result.status).toBe(200);
 expect((await post(page,'stock-adjust',result.body.id,keyed({direction:'in',quantity:'10',unit_cost:2000,reason:'Opening stock'}))).status).toBe(200);
 return result.body.id;
}

test('walk-in checkout starts with items and full payment, saves once and prints the saved receipt',async({page})=>{
 await login(page);const item=await stock(page);
 expect((await post(page,'open-session',null,{drawer_id:1,opening_float:10000})).status).toBe(200);
 await page.goto('/admin/product-sales');const f=form(page,'product-sale');
 await expect(f.locator('[data-catalog-grid]')).toBeVisible();
 await f.getByLabel('Stock item',{exact:true}).selectOption(String(item));
 await expect(f.locator('[data-review-confirm]')).toHaveCount(0);
 await expect(f.getByLabel('Collect now',{exact:true})).toHaveValue('1');
 await expect(f.getByLabel('Checkout amount',{exact:true})).toHaveValue('50.00');
 await expect(f.getByLabel('Checkout amount',{exact:true})).toHaveAttribute('readonly','');
 await f.getByRole('button',{name:'Pay later',exact:true}).click();await expect(f.getByLabel('Customer',{exact:true})).toHaveAttribute('required','');await f.getByRole('button',{name:'Paid in full now',exact:true}).click();
 await f.getByLabel('Cash tender',{exact:true}).fill('60');
 await save(f,'Create product sale');
 await expect(page.locator('.cq-receipt-link')).toBeVisible();
 expect(db('select amount,change from commerce_settlements')[0]).toEqual({amount:5000,change:1000});
});

test('purchase keeps item rows while adding a supplier and receives a whole delivery once',async({page})=>{
 await login(page);const one=await stock(page,'A');const two=await stock(page,'B');
 await page.goto('/admin/purchasing');const f=form(page,'quick-purchase');
 await f.getByLabel('Stock item',{exact:true}).selectOption(String(one));
 await f.getByLabel('Quantity',{exact:true}).fill('2');await f.getByLabel('Purchase unit price',{exact:true}).fill('12');
 await f.getByRole('button',{name:'Add another item',exact:true}).click();
 await f.getByLabel('Stock item',{exact:true}).nth(1).selectOption(String(two));
 await f.getByLabel('Quantity',{exact:true}).nth(1).fill('3');await f.getByLabel('Purchase unit price',{exact:true}).nth(1).fill('20');
 await page.getByRole('button',{name:'Add supplier here',exact:true}).click();
 const supplierForm=page.locator('[data-inline-supplier]');
 await supplierForm.getByLabel('Supplier name',{exact:true}).fill('Inline supplier');const supplierKey=await supplierForm.locator('[name="request_key"]').inputValue();
 await supplierForm.getByLabel('Supplier contact',{exact:true}).fill('1'.repeat(161));await save(supplierForm,'Add supplier');
 await expect(supplierForm.locator('[data-inline-error]')).toBeVisible();await expect(supplierForm.locator('[name="request_key"]')).toHaveValue(supplierKey);
 await expect(f.getByLabel('Quantity',{exact:true}).nth(1)).toHaveValue('3');
 await supplierForm.getByLabel('Supplier contact',{exact:true}).fill('010');await save(supplierForm,'Add supplier');
 await expect(f.getByLabel('Supplier',{exact:true})).toContainText('Inline supplier');
 await expect(supplierForm.locator('[name="request_key"]')).not.toHaveValue(supplierKey);
 await expect(f.getByLabel('Quantity',{exact:true}).nth(1)).toHaveValue('3');
 await f.getByLabel('Goods',{exact:true}).selectOption('0');
 await f.getByLabel('Supplier payment',{exact:true}).selectOption('0');
 await save(f,'Save purchase');await expect(page).toHaveURL(/purchase=\d+/);
 const id=Number(new URL(page.url()).searchParams.get('purchase'));const delivery=form(page,'purchase-receive',id);
 await delivery.getByRole('button',{name:'Receive all remaining',exact:true}).click();
 await save(delivery,'Receive goods');
 expect(db('select quantity from purchase_receipts order by id')).toEqual([{quantity:2000},{quantity:3000}]);
 expect(db('select count(*) n from commerce_settlements')[0].n).toBe(0);
 await expect(page.getByText('Received in full',{exact:true}).first()).toBeVisible();
 await expect(form(page,'supplier-pay',id).getByLabel('Payment amount',{exact:true})).toHaveValue('84.00');
});

test('assigned service records multiple materials and exposes only unreturned original quantities',async({page})=>{
 test.setTimeout(120000);
 await login(page);const one=await stock(page,'M1','material');const two=await stock(page,'M2','material');
 const draft=await post(page,'draft',null,{customer_id:1,lines:[{service_id:1,employee_id:5}]});
 expect((await post(page,'issue',draft.body.id,{policy:'flexible'})).status).toBe(200);
 const line=db('select id from order_lines')[0].id;
 expect((await post(page,'start',line,{reason:'Start service'})).status).toBe(200);
 await page.goto('/admin/work');const f=form(page,'materials',line);
 await f.getByLabel('Stock item',{exact:true}).selectOption(String(one));await f.getByLabel('Quantity',{exact:true}).fill('0.5');
 await f.getByRole('button',{name:'Add another item',exact:true}).click();await f.getByLabel('Stock item',{exact:true}).nth(1).selectOption(String(two));await f.getByLabel('Quantity',{exact:true}).nth(1).fill('0.2');await expect(f.getByLabel('Usage type',{exact:true}).nth(1)).toHaveValue('consumption');await f.getByLabel('Usage type',{exact:true}).nth(1).selectOption('waste');
 await save(f,'Record service materials');
 expect(db('select kind,quantity from stock_movements where service_line_id is not null order by id')).toEqual([{kind:'consumption',quantity:-500},{kind:'waste',quantity:-200}]);
 for(const locale of ['ar','en']) {await page.goto('/language/'+locale);for(const width of [360,768,1440]) {
  await page.setViewportSize({width,height:900});await page.goto('/admin/work');
  await form(page,'materials',line).getByLabel(locale==='ar'?'الصنف':'Stock item',{exact:true}).selectOption(String(one));
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
  await page.screenshot({path:`test-results/simplified-materials-${locale}-${width}.png`,fullPage:true});
 }}
 const original=db("select id from stock_movements where kind='consumption'")[0].id;
 const unused=form(page,'material-return',original);await page.locator(`form[data-operation="material-return"][action$="/${original}"]`).locator('xpath=ancestor::details[1]/summary').click();await expect(unused.getByLabel('Quantity returned',{exact:true})).toHaveValue('0.5');
 await save(unused,'Return unused material');
 await expect(page.locator(`form[data-operation="material-return"][action$="/${original}"]`)).toHaveCount(0);
});

test('refund chooses eligible original payment and derives its method and remaining amount',async({page})=>{
 await login(page);const item=await stock(page);
 const sale=await post(page,'product-sale',null,keyed({lines:[{item_id:item,quantity:'1'}],checkout:{amount:5000,method_id:2,external_reference:'BANK-SALE'},collect_now:'1'}));expect(sale.status).toBe(200);
 const line=db('select id from product_sale_lines')[0].id;
 expect((await post(page,'product-return',sale.body.id,keyed({line_id:line,quantity:'0.5',disposition:'restock',reason:'Unused product'}))).status).toBe(200);
 await page.goto('/admin/product-sales?sale='+sale.body.id);const f=form(page,'product-refund',sale.body.id);
 await expect(f.getByLabel('Payment amount',{exact:true})).toHaveValue('25.00');
 await expect(f.locator('select[name="method_id"]')).toHaveCount(0);
 await f.getByLabel('External reference',{exact:true}).fill('BANK-REFUND');await f.getByLabel('Return reason',{exact:true}).fill('Actual refund');await save(f,'Disburse product refund');
 expect(db('select method_id,amount from commerce_settlements where original_id is not null')[0]).toEqual({method_id:2,amount:2500});
});

test('failed smaller refund retains the actual amount instead of replacing it with the full credit',async({page})=>{
 await login(page);const item=await stock(page);
 const sale=await post(page,'product-sale',null,keyed({lines:[{item_id:item,quantity:'1'}],checkout:{amount:5000,method_id:2,external_reference:'SALE'},collect_now:'1'}));
 expect(sale.status).toBe(200);const line=db('select id from product_sale_lines')[0].id;
 expect((await post(page,'product-return',sale.body.id,keyed({line_id:line,quantity:'1',disposition:'restock',reason:'Unused product'}))).status).toBe(200);
 await page.goto('/admin/product-sales?sale='+sale.body.id);let f=form(page,'product-refund',sale.body.id);
 await f.getByLabel('Payment amount',{exact:true}).fill('10');await f.getByLabel('External reference',{exact:true}).fill('ACTUAL-REFUND');await f.getByLabel('Return reason',{exact:true}).fill('xx');
 await save(f,'Disburse product refund');await expect(page.locator('.cq-errors').first()).toContainText('at least three characters');
 f=form(page,'product-refund',sale.body.id);await expect(f.getByLabel('Payment amount',{exact:true})).toHaveValue('10');
 await f.getByLabel('Return reason',{exact:true}).fill('Actual partial refund');await save(f,'Disburse product refund');
 expect(db('select amount from commerce_settlements where original_id is not null')).toEqual([{amount:1000}]);
});

test('named partial checkout leaves the exact debt visible in the attention list',async({page})=>{
 await login(page);const item=await stock(page);
 await page.goto('/admin/product-sales');const f=form(page,'product-sale');
 await f.getByLabel('Stock item',{exact:true}).selectOption(String(item));
 await f.getByLabel('Customer',{exact:true}).selectOption('1');await f.getByLabel('Collect now',{exact:true}).selectOption('2');
 await expect(f.getByLabel('Checkout amount',{exact:true})).not.toHaveAttribute('readonly','');
 await f.getByLabel('Checkout amount',{exact:true}).fill('20');await f.getByLabel('Payment method',{exact:true}).selectOption('2');await f.getByLabel('External reference',{exact:true}).fill('PARTIAL');await save(f,'Create product sale');
 expect(db('select amount from commerce_settlements')).toEqual([{amount:2000}]);
 const reference=db('select reference from product_sales')[0].reference;
 await expect(page).toHaveURL(/admin\/dashboard$/);await expect(page.locator(`[data-sale-kind="product"]`).filter({hasText:reference})).toContainText('30.00');await page.goto('/admin/product-sales');await page.getByText('Recent product sales',{exact:true}).click();
 await page.getByLabel('Needs attention',{exact:true}).selectOption('due');await page.getByRole('button',{name:'Search',exact:true}).click();
 await expect(page).toHaveURL(/status=due/);const row=page.getByRole('row').filter({hasText:reference});await expect(row).toContainText('30.00');await expect(row).toContainText('Partially paid');
});

test('counted stock and delivery screens work in Arabic and English at mobile tablet and desktop sizes',async({page})=>{
 test.setTimeout(120000);
 await login(page);const item=await stock(page,'منتج الاختبار');
 const supplier=await post(page,'supplier',null,keyed({name:'مورد الاختبار',contact:'010'}));
 const purchase=await post(page,'purchase',null,keyed({supplier_id:supplier.body.id,lines:[{item_id:item,quantity:'2',unit_price:1000}]}));expect(purchase.status).toBe(200);
 for(const locale of ['ar','en']) {
  await page.goto('/language/'+locale);
  for(const width of [360,768,1440]) {
   await page.setViewportSize({width,height:900});
   await page.goto('/admin/purchasing?purchase='+purchase.body.id);
   expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
   await page.screenshot({path:`test-results/simplified-purchase-${locale}-${width}.png`,fullPage:true});
   await page.goto('/admin/inventory');
   await expect(form(page,'stock-count',item)).toHaveCount(0);
   await page.locator(`[data-stock-row="${item}"]`).getByRole('link',{name:'منتج الاختبار',exact:true}).click();
   await expect(page).toHaveURL(new RegExp(`item=${item}.*#item-${item}$`));const f=form(page,'stock-count',item);
   await f.getByLabel(locale==='ar'?'الكمية المعدودة':'Counted quantity',{exact:true}).fill(locale==='ar'?'٩٫٥':'9.5');
   await expect(f.locator('[data-count-difference]')).toHaveText('−0.500');
   await expect(f.getByLabel(locale==='ar'?'تكلفة الوحدة الواردة':'Incoming unit cost',{exact:true})).toBeHidden();
   expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
   await page.screenshot({path:`test-results/simplified-count-${locale}-${width}.png`,fullPage:true});
  }
 }
 const f=form(page,'stock-count',item);await f.getByLabel('Adjustment reason',{exact:true}).fill('Physical stock count');await save(f,'Save counted stock');
 expect(db('select quantity,stock_value from stock_items')[0]).toEqual({quantity:9500,stock_value:19000});
});
