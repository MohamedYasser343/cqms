// E2E (Playwright, real browser against the isolated e2e server): Inventory and commerce (AT-59..68): purchase, stock, sale, return and money reconciliation, replay and oversale protection, material consumption.
import {openLoggedSale} from './helpers.js';
import { test, expect } from '@playwright/test';
import { login, reset, form, save, post, db, race } from './helpers.js';
import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';

test.beforeEach(()=>reset());
const keyed=data=>({...data,request_key:randomUUID()});
async function item(page,{code='P1',kind='retail'}={}) {
 await page.goto('/admin/inventory');
 const f=form(page,'stock-item');
 await f.getByLabel('Item code',{exact:true}).fill(code);
 await f.getByLabel('Item name',{exact:true}).fill(kind==='retail'?'منتج تجريبي':'مادة تجريبية');
 await f.getByLabel('Stock unit',{exact:true}).fill(kind==='retail'?'قطعة':'لتر');
 await f.getByLabel('Item type',{exact:true}).selectOption(kind);
 if(kind!=='material')await f.getByLabel('Selling price',{exact:true}).fill('50');
 await save(f,'Add item');
 await expect(page.locator('.cq-notice').first()).toContainText('Saved successfully');
 return db(`select id from stock_items where code='${code}'`)[0].id;
}
async function purchase(page,itemId) {
 await page.goto('/admin/purchasing');
 let f=form(page,'supplier'); await f.getByLabel('Supplier name',{exact:true}).fill('مورد تجريبي');await f.getByLabel('Supplier contact',{exact:true}).fill('01012345678');await save(f,'Add supplier');
 await expect(form(page,'quick-purchase').getByLabel('Supplier',{exact:true})).toContainText('مورد تجريبي');
 const supplierId=db('select id from suppliers order by id desc limit 1')[0].id;
 f=form(page,'quick-purchase');await f.getByLabel('Supplier',{exact:true}).selectOption(String(supplierId));await f.getByLabel('Stock item',{exact:true}).selectOption(String(itemId));await f.getByLabel('Quantity',{exact:true}).fill('10');await f.getByLabel('Purchase unit price',{exact:true}).fill('20');await f.getByLabel('Goods',{exact:true}).selectOption('0');await f.getByLabel('Supplier payment',{exact:true}).selectOption('0');await save(f,'Save purchase');
 await expect(page).toHaveURL(/purchase=\d+/);const id=Number(new URL(page.url()).searchParams.get('purchase'));
 f=form(page,'purchase-receive',id);await f.getByLabel(/^Quantity received/).fill('6');await save(f,'Receive goods');
 expect(db(`select quantity from stock_items where id=${itemId}`)[0].quantity).toBe(6000);
 expect(db('select count(*) n from commerce_settlements')[0].n).toBe(0);
 f=form(page,'purchase-receive',id);await f.getByLabel(/^Quantity received/).fill('4');await save(f,'Receive goods');
 return id;
}

test('AT-59–AT-66 native purchase stock sale return and money reconciliation',async({page})=>{
 test.setTimeout(120000);
 await login(page);const stock=await item(page);const pur=await purchase(page,stock);
 let f=form(page,'supplier-pay',pur);await f.getByLabel('Payment amount',{exact:true}).fill('100');await f.getByLabel('Payment method',{exact:true}).selectOption('2');await f.getByLabel('External reference',{exact:true}).fill('BANK-PUR');await save(f,'Record supplier payment');
 expect(db(`select sum(amount) n from commerce_settlements where document_type='purchase'`)[0].n).toBe(10000);
 expect((await post(page,'open-session',null,{drawer_id:1,opening_float:10000})).status).toBe(200);
 await page.goto('/admin/product-sales');f=form(page,'product-sale');await f.getByLabel('Stock item',{exact:true}).selectOption(String(stock));await f.getByLabel('Quantity',{exact:true}).fill('2');await f.getByLabel('Customer',{exact:true}).selectOption('1');await f.getByLabel('Collect now',{exact:true}).selectOption('0');await save(f,'Create product sale');
 await openLoggedSale(page,'product');await expect(page).toHaveURL(/sale=\d+/);const sale=Number(new URL(page.url()).searchParams.get('sale'));
 expect(db(`select quantity from stock_items where id=${stock}`)[0].quantity).toBe(8000);
 f=form(page,'product-collect',sale);await f.getByLabel('Payment amount',{exact:true}).fill('100');await f.getByLabel('Payment method',{exact:true}).selectOption('1');await f.getByLabel('Cash tender',{exact:true}).fill('120');await save(f,'Collect product payment');
 const payment=db("select * from commerce_settlements where document_type='sale'")[0];expect(payment.change).toBe(2000);
 f=form(page,'product-return',sale);await f.getByLabel(/^Quantity returned/).fill('1');await f.getByLabel(/^Return handling/).selectOption('restock');await f.getByLabel('Return reason',{exact:true}).fill('Unused returned product');await save(f,'Approve product return');
 expect(db(`select quantity from stock_items where id=${stock}`)[0].quantity).toBe(9000);
 f=form(page,'product-refund',sale);await f.getByLabel('Original payment',{exact:true}).selectOption(String(payment.id));await f.getByLabel('Payment amount',{exact:true}).fill('50');await expect(f.getByLabel('Payment method',{exact:true})).toHaveValue('Cash');await f.getByLabel('Return reason',{exact:true}).fill('Return payment');await save(f,'Disburse product refund');
 expect(db('select sum(direction*amount) n from cash_movements')[0].n).toBe(5000);
 await page.goto('/print/session/1');await expect(page.getByRole('cell',{name:/^Product collection/})).toBeVisible();await expect(page.getByRole('cell',{name:/^Product refund paid/})).toBeVisible();
 await page.goto('/commerce/print/settlement/'+payment.id+'?paper=a4');await expect(page.getByText(payment.reference,{exact:false}).first()).toBeVisible();await expect(page.getByText('Change',{exact:false}).first()).toBeVisible();
 await page.goto('/admin/purchasing?purchase='+pur);f=form(page,'purchase-return',pur);await f.getByLabel(/^Quantity returned/).fill('6');await f.getByLabel('Return reason',{exact:true}).fill('Returned supplier goods');await save(f,'Return goods to supplier');
 const supplierPayment=db("select id from commerce_settlements where document_type='purchase' and original_id is null")[0].id;
 f=form(page,'supplier-refund',pur);await f.getByLabel('Original payment',{exact:true}).selectOption(String(supplierPayment));await f.getByLabel('Payment amount',{exact:true}).fill('20');await f.getByLabel('External reference',{exact:true}).fill('SUP-REF');await f.getByLabel('Return reason',{exact:true}).fill('Supplier paid refund');await save(f,'Record supplier refund');
 expect(db(`select quantity,stock_value from stock_items where id=${stock}`)[0]).toEqual({quantity:3000,stock_value:6000});
 expect(db("select sum(direction*amount) n from commerce_settlements where document_type='purchase'")[0].n).toBe(-8000);
});

test('AT-67 stock duplicate replay oversale and reviewer restrictions',async({page,browser})=>{
 await login(page);const stock=await item(page);
 const movement=keyed({quantity:'1',direction:'in',unit_cost:1000,reason:'Opening stock'});
 const first=await post(page,'stock-adjust',stock,movement);expect(first.status).toBe(200);expect((await post(page,'stock-adjust',stock,movement)).body.id).toBe(first.body.id);
 expect((await post(page,'stock-adjust',stock,{...movement,quantity:'2'})).status).toBe(422);
 const sale=keyed({customer_id:1,lines:[{item_id:stock,quantity:'1'}]});
 const results=await Promise.all([post(page,'product-sale',null,sale),post(page,'product-sale',null,keyed({...sale,request_key:randomUUID()}))]);
 expect(results.map(r=>r.status).sort()).toEqual([200,422]);expect(db('select count(*) n from product_sales')[0].n).toBe(1);
 const context=await browser.newContext();const reviewer=await context.newPage();await login(reviewer,'reviewer');await reviewer.goto('/admin/inventory');await expect(reviewer.getByRole('heading',{name:'Stock',exact:true}).first()).toBeVisible();expect(await reviewer.locator('form[data-operation]').count()).toBe(0);
 expect((await post(reviewer,'stock-adjust',stock,keyed({quantity:'1',direction:'in',unit_cost:1000,reason:'Forbidden'}))).status).toBe(403);await context.close();
});

test('AT-68 Arabic guided material consumption and mobile inventory',async({page})=>{
 await login(page);const stock=await item(page,{code:'M1',kind:'material'});expect((await post(page,'stock-adjust',stock,keyed({quantity:'2',direction:'in',unit_cost:1000,reason:'Opening material'}))).status).toBe(200);
 const draft=await post(page,'draft',null,{customer_id:1,lines:[{service_id:1,employee_id:5}]});expect(draft.status).toBe(200);const order=draft.body.id;expect((await post(page,'issue',order,{policy:'flexible'})).status).toBe(200);
 const line=db(`select id from order_lines where order_id=${order}`)[0].id;expect((await post(page,'start',line,{reason:'Start service'})).status).toBe(200);
 await page.goto('/language/ar');await page.goto('/admin/work');const f=form(page,'materials',line);
 await f.getByLabel('الصنف',{exact:true}).selectOption(String(stock));await f.getByLabel('الكمية',{exact:true}).fill('٠٫٥');await f.getByLabel('نوع الاستخدام',{exact:true}).selectOption('consumption');await f.getByLabel('توضيح إضافي',{exact:true}).fill('استخدام أثناء الخدمة');await save(f,'تسجيل مواد الخدمات');
 expect(db(`select quantity from stock_items where id=${stock}`)[0].quantity).toBe(1500);
 await page.goto('/admin/inventory');await page.setViewportSize({width:360,height:800});await expect(page.locator('html')).toHaveAttribute('dir','rtl');expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
 await page.screenshot({path:'test-results/phase6-arabic-mobile.png',fullPage:true});
});

test('AT-69 Arabic immediate multi-product checkout calculates total and saves once',async({page})=>{
 test.setTimeout(120000);
 await login(page);const one=await item(page);const two=await item(page,{code:'P2'});
 for(const id of [one,two])expect((await post(page,'stock-adjust',id,keyed({direction:'in',quantity:'3',unit_cost:1000,reason:'Opening stock'}))).status).toBe(200);
 expect((await post(page,'open-session',null,{drawer_id:1,opening_float:10000})).status).toBe(200);
 await page.goto('/language/ar');await page.goto('/admin/product-sales');
 const f=form(page,'product-sale');
 await f.getByLabel('الصنف',{exact:true}).selectOption(String(one));await f.getByLabel('الكمية',{exact:true}).fill('١٫٥');
 await f.getByRole('button',{name:'إضافة صنف آخر',exact:true}).click();
 await f.getByLabel('الصنف',{exact:true}).nth(1).selectOption(String(two));await f.getByLabel('الكمية',{exact:true}).nth(1).fill('0.5');
 await expect(f.locator('[data-stock-total]')).toContainText('100.00');
 await f.getByLabel('التحصيل الآن',{exact:true}).selectOption('1');
 await expect(f.getByLabel('مبلغ التحصيل الفوري',{exact:true})).toHaveValue('100.00');
 await f.getByLabel('النقد المستلم',{exact:true}).fill('120');
 await expect(f.locator('[data-review-confirm]')).toHaveCount(0);
 expect(db('select count(*) n from product_sales')[0].n).toBe(0);
 await expect(f.getByLabel('مبلغ التحصيل الفوري',{exact:true})).toHaveValue('100.00');
 await save(f,'تسجيل بيع المنتجات');
 await openLoggedSale(page,'product');await expect(page).toHaveURL(/sale=\d+/);expect(db('select count(*) n from product_sales')[0].n).toBe(1);
 expect(db(`select quantity from stock_items where id=${one}`)[0].quantity).toBe(1500);expect(db(`select quantity from stock_items where id=${two}`)[0].quantity).toBe(2500);
 expect(db("select amount,change from commerce_settlements where document_type='sale'")[0]).toEqual({amount:10000,change:2000});
 for(const locale of ['ar','en']){await page.goto('/language/'+locale);for(const width of [360,768,1440]){await page.setViewportSize({width,height:900});await page.goto('/admin/product-sales?sale=1');if(locale==='ar')await expect(page.locator('.cq-shell')).not.toContainText('Anonymous walk-in');expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);await page.screenshot({path:`test-results/phase6-sale-${locale}-${width}.png`,fullPage:true});}}
 await page.goto('/language/ar');await page.goto('/commerce/print/settlement/1');await page.pdf({path:'test-results/phase6-arabic-receipt.pdf',format:'A4'});
 await page.goto('/commerce/print/settlement/1?paper=receipt');await expect(page.locator('body')).toHaveClass(/receipt/);expect((await page.locator('.print-document').boundingBox()).width).toBeLessThanOrEqual(303);expect(await page.locator('.print-document').evaluate(document=>document.scrollWidth<=document.clientWidth+1)).toBe(true);await page.locator('body').screenshot({path:'test-results/phase6-arabic-thermal-receipt.png'});
 await page.goto('/admin/reports');await expect(page.getByRole('heading',{name:'المخزون والمشتريات ومبيعات المنتجات',exact:true})).toBeVisible();
 const downloading=page.waitForEvent('download');await page.getByRole('link',{name:'تصدير المخزون والتجارة CSV',exact:true}).click();const download=await downloading;await download.saveAs('test-results/phase6-commerce.csv');expect(readFileSync('test-results/phase6-commerce.csv','utf8')).toContain('10000');
});

test('AT-70 native oversale recovery retains multiple lines and request key',async({page})=>{
 test.setTimeout(90000);
 await login(page);const stock=await item(page);expect((await post(page,'stock-adjust',stock,keyed({direction:'in',quantity:'1',unit_cost:1000,reason:'Opening stock'}))).status).toBe(200);
 await page.goto('/admin/product-sales');const f=form(page,'product-sale');await f.getByLabel('Stock item',{exact:true}).selectOption(String(stock));await f.getByLabel('Quantity',{exact:true}).fill('0.5');await f.getByRole('button',{name:'Add another item',exact:true}).click();await f.getByLabel('Stock item',{exact:true}).nth(1).selectOption(String(stock));await f.getByLabel('Quantity',{exact:true}).nth(1).fill('1');const key=await f.locator('[name="request_key"]').inputValue();
 await f.getByLabel('Customer',{exact:true}).selectOption('1');await f.getByLabel('Collect now',{exact:true}).selectOption('0');await save(form(page,'product-sale'),'Create product sale');await expect(page.locator('.cq-errors')).toContainText('Not enough stock');
 expect(db('select count(*) n from product_sales')[0].n).toBe(0);expect(await f.locator('[name="request_key"]').inputValue()).toBe(key);
 await expect(f.getByLabel('Quantity',{exact:true}).nth(0)).toHaveValue('0.5');await expect(f.getByLabel('Quantity',{exact:true}).nth(1)).toHaveValue('1');expect(db(`select quantity from stock_items where id=${stock}`)[0].quantity).toBe(1000);await f.getByLabel('Quantity',{exact:true}).nth(1).fill('0.5');await save(form(page,'product-sale'),'Create product sale');await openLoggedSale(page,'product');await expect(page).toHaveURL(/sale=\d+/);
 expect(db('select count(*) n from product_sales')[0].n).toBe(1);expect(db(`select quantity from stock_items where id=${stock}`)[0].quantity).toBe(0);
});


test('AT-67 separate-process stock and receipt races reconcile',async({page})=>{
 await login(page);const stock=await item(page);
 const supplier=await post(page,'supplier',null,keyed({name:'Supplier',contact:'010'}));expect(supplier.status).toBe(200);
 const purchase=await post(page,'purchase',null,keyed({supplier_id:supplier.body.id,lines:[{item_id:stock,quantity:'10',unit_price:1000}]}));expect(purchase.status).toBe(200);
 const line=db(`select id from purchase_lines where purchase_id=${purchase.body.id}`)[0].id;
 const receipts=await race([1,2].map(()=>({user:1,action:'purchase-receive',id:purchase.body.id,data:keyed({line_id:line,quantity:'6'})})));
 expect(receipts.filter(r=>r.ok)).toHaveLength(1);expect(db(`select quantity from stock_items where id=${stock}`)[0].quantity).toBe(6000);
 const sales=await race([1,2].map(()=>({user:1,action:'product-sale',data:keyed({customer_id:1,lines:[{item_id:stock,quantity:'4'}]})})));
 expect(sales.filter(r=>r.ok)).toHaveLength(1);expect(db(`select quantity from stock_items where id=${stock}`)[0].quantity).toBe(2000);
 expect(db('select count(*) n from product_sales')[0].n).toBe(1);expect(db('select sum(quantity) n from stock_movements')[0].n).toBe(2000);
});


test('AT-71 employee native assigned consumption returns and restricted roles',async({page,browser})=>{
 test.setTimeout(90000);
 await login(page);const stock=await item(page,{code:'OWN-M',kind:'material'});
 expect((await post(page,'stock-adjust',stock,keyed({direction:'in',quantity:'2',unit_cost:1000,reason:'Opening materials'}))).status).toBe(200);
 const draft=await post(page,'draft',null,{customer_id:1,lines:[{service_id:1,employee_id:5},{service_id:2,employee_id:6}]});expect(draft.status).toBe(200);expect((await post(page,'issue',draft.body.id,{policy:'flexible'})).status).toBe(200);
 const lines=db(`select id from order_lines where order_id=${draft.body.id} order by id`);
 for(const line of lines)expect((await post(page,'start',line.id,{reason:'Start service'})).status).toBe(200);
 const workerContext=await browser.newContext();const worker=await workerContext.newPage();await login(worker,'employee','ar');await worker.goto('/admin/work');
 const f=form(worker,'materials',lines[0].id);await f.getByLabel('الصنف',{exact:true}).selectOption(String(stock));await f.getByLabel('الكمية',{exact:true}).fill('0.5');await f.getByLabel('توضيح إضافي',{exact:true}).fill('استخدام في خدمتي');await save(f,'تسجيل مواد الخدمات');
 await expect(worker.locator('.cq-notice').first()).toHaveText('اتحفظ بنجاح.');
 const movement=db(`select id from stock_movements where kind='consumption'`)[0].id;const ret=form(worker,'material-return',movement);await ret.getByLabel('الكمية المرتجعة',{exact:true}).fill('0.2');await ret.getByLabel('سبب الإرجاع',{exact:true}).fill('مادة غير مستخدمة');await save(ret,'إرجاع المادة غير المستخدمة');
 expect(db(`select quantity from stock_items where id=${stock}`)[0].quantity).toBe(1700);
 expect((await post(worker,'material-consume',stock,keyed({line_id:lines[1].id,quantity:'0.1',kind:'consumption',reason:'Other service'}))).status).toBe(422);
 expect(await worker.locator('form[data-operation="stock-adjust"]').count()).toBe(0);expect((await post(worker,'purchase',null,keyed({supplier_id:1,lines:[]}))).status).toBe(403);await worker.goto('/admin/product-sales');await expect(worker.getByText('403',{exact:true})).toBeVisible();await workerContext.close();
 const cashierContext=await browser.newContext();const cashier=await cashierContext.newPage();await login(cashier,'cashier');await cashier.goto('/admin/inventory');expect(await cashier.locator('form[data-operation="stock-adjust"],form[data-operation="stock-count"],form[data-operation="stock-item"]').count()).toBe(0);await cashier.goto('/admin/work');await expect(cashier.getByRole('heading',{name:'My work',exact:true}).first()).toBeVisible();await cashier.goto('/admin/purchasing');await expect(form(cashier,'quick-purchase').getByLabel('Supplier',{exact:true})).toBeVisible();expect((await post(cashier,'product-return',1,keyed({quantity:'1',disposition:'restock',reason:'Forbidden'}))).status).toBe(403);expect((await cashier.request.get('/commerce/export')).status()).toBe(403);await cashierContext.close();
});
