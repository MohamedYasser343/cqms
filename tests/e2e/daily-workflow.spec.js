import {openLoggedSale} from './helpers.js';
import {test,expect} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {login,form,save,db,post,reset} from './helpers.js';
const keyed=data=>({...data,request_key:randomUUID()});
test.beforeEach(()=>reset());

test('daily navigation has five destinations and a cashier records service, payment and completion with one save',async({page,browser})=>{
 await login(page);await expect(page.locator('.fi-sidebar-item-btn')).toHaveCount(5);
 await expect(page.getByRole('link',{name:/^New service order/})).toBeVisible();
 const context=await browser.newContext();const cashier=await context.newPage();await login(cashier,'cashier');
 await cashier.getByRole('link',{name:/^New service order/}).click();const f=form(cashier,'service-order');
 await f.getByLabel('Service',{exact:true}).selectOption('1');await expect(f.getByLabel('Assign employee')).toHaveValue('3');
 await expect(f.locator('[data-wizard-status]')).toBeHidden();await expect(f.locator('[data-review-confirm]')).toHaveCount(0);
 await expect(cashier.locator('form[data-operation="open-session"]')).toHaveCount(0);
 await f.getByLabel('Cash drawer',{exact:true}).selectOption('1');
 await f.getByLabel('Opening float',{exact:true}).fill('100');
 expect(db('select count(*) n from cash_sessions')[0].n).toBe(0);
 await expect(f.getByLabel('Service',{exact:true})).toHaveValue('1');
 await f.getByLabel('These services are already finished').check();await save(f,'Save order');await openLoggedSale(cashier,'service');await expect(cashier).toHaveURL(/order=\d+/);
 expect(db('select count(*) n from orders')[0].n).toBe(1);expect(db('select count(*) n from payments')[0].n).toBe(1);
 expect(db('select state,employee_id from order_lines')[0]).toEqual({state:'completed',employee_id:3});
 expect(db('select delivery_state from payment_allocations')[0].delivery_state).toBe('completed');
 expect(db('select count(*) n from cash_sessions')[0].n).toBe(1);expect(db('select opening_float from cash_sessions')[0].opening_float).toBe(10000);expect(db('select count(*) n from cash_movements')[0].n).toBe(1);
 await expect(cashier.locator('[data-metric="due"]')).toContainText('0.00');await cashier.screenshot({path:'test-results/simple-service-saved-en.png',fullPage:true,animations:'disabled'});await context.close();
});

test('partial payment adds the customer inline and leaves a finish action on Today',async({page})=>{
 await login(page,'cashier');await page.goto('/admin/orders');const f=form(page,'service-order');
 await f.getByLabel('Service',{exact:true}).selectOption('1');await f.getByLabel('Assign employee').selectOption('');await f.getByLabel('Payment',{exact:true}).selectOption('2');
 await f.getByLabel('Customer name',{exact:true}).fill('Counter customer');await f.getByLabel('Phone or email',{exact:true}).fill('01012345678');
 await f.getByLabel('Amount paid',{exact:true}).fill('100');await f.getByLabel('Payment method',{exact:true}).selectOption('2');await f.getByLabel('External reference',{exact:true}).fill('COUNTER-100');
 await save(f,'Save order');await openLoggedSale(page,'service');await expect(page).toHaveURL(/order=\d+/);expect(db('select amount from payments')[0].amount).toBe(10000);
 const line=db('select id from order_lines')[0].id;expect(db('select employee_id from order_lines')[0].employee_id).toBeNull();
 await form(page,'assign',line).getByLabel('Assigned employee').selectOption('3');await save(form(page,'assign',line),'Assign work');await expect(page.locator('.cq-notice')).toBeVisible();
 await page.goto('/admin/dashboard');await save(form(page,'finish-service',db('select id from order_lines')[0].id),'Finish service');
 await expect(page.locator('.cq-notice')).toBeVisible();expect(db('select state from order_lines')[0].state).toBe('completed');
 expect(db('select count(*) n from customers where name="Counter customer"')[0].n).toBe(1);
});

test('purchase, full receipt and supplier payment are saved together without leaving the form',async({page})=>{
 await login(page);const item=(await post(page,'stock-item',null,keyed({name:'Quick product',kind:'retail',unit:'piece',price:500,active:1}))).body.id;
 const supplier=(await post(page,'supplier',null,keyed({name:'Quick supplier',contact:'010'}))).body.id;
 await page.goto('/admin/purchasing');const f=form(page,'quick-purchase');await f.getByLabel('Supplier',{exact:true}).selectOption(String(supplier));
 await f.getByLabel('Stock item',{exact:true}).selectOption(String(item));await f.getByLabel('Quantity',{exact:true}).fill('3');await f.getByLabel('Purchase unit price',{exact:true}).fill('2');
 await f.getByLabel('Cash drawer',{exact:true}).selectOption('1');await f.getByLabel('Opening float',{exact:true}).fill('100');
 expect(db('select count(*) n from cash_sessions')[0].n).toBe(0);await expect(f.getByLabel('Quantity',{exact:true})).toHaveValue('3');
 await save(f,'Save purchase');await expect(page).toHaveURL(/purchase=\d+/);
 expect(db('select quantity,stock_value from stock_items where id='+item)[0]).toEqual({quantity:3000,stock_value:600});
 expect(db('select amount from commerce_settlements')[0].amount).toBe(600);expect(db('select count(*) n from purchase_receipts')[0].n).toBe(1);
 await page.screenshot({path:'test-results/simple-purchase-saved-en.png',fullPage:true,animations:'disabled'});
});

test('stock shows quantities and opens only the item selected; selling is a single save',async({page})=>{
 await login(page);const item=(await post(page,'stock-item',null,keyed({name:'Simple retail',kind:'retail',unit:'piece',price:500,active:1}))).body.id;
 await post(page,'stock-adjust',item,keyed({direction:'in',quantity:'5',unit_cost:200,reason:'Opening stock'}));
 await page.goto('/admin/inventory');await expect(page.locator('form[data-operation="stock-item"]')).toHaveCount(1);
 await page.locator(`[data-stock-row="${item}"]`).getByRole('link',{name:'Simple retail',exact:true}).click();await expect(page.locator('form[data-operation="stock-item"]')).toHaveCount(2);
 await page.getByRole('link',{name:'Sell products',exact:true}).click();const f=form(page,'product-sale');await f.getByLabel('Stock item',{exact:true}).selectOption(String(item));
 await f.getByLabel('Quantity',{exact:true}).fill('2');await f.getByLabel('Payment method',{exact:true}).selectOption('2');await f.getByLabel('External reference',{exact:true}).fill('SALE-10');
 await expect(f.locator('[data-review-confirm]')).toHaveCount(0);await save(f,'Create product sale');await openLoggedSale(page,'product');await expect(page).toHaveURL(/sale=\d+/);
 expect(db('select quantity from stock_items where id='+item)[0].quantity).toBe(3000);expect(db('select amount from commerce_settlements')[0].amount).toBe(1000);
});

test('Arabic daily work, service, stock, sale and purchase screens fit mobile and desktop',async({page})=>{
 test.setTimeout(120000);await login(page,'admin','ar');
 for(const [name,url] of [['today','/admin/dashboard'],['service','/admin/orders'],['stock','/admin/inventory'],['sale','/admin/product-sales'],['purchase','/admin/purchasing']]){
  await page.setViewportSize({width:390,height:844});await page.goto(url);await expect(page.locator('html')).toHaveAttribute('dir','rtl');expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),name).toBe(true);
  await page.screenshot({path:`test-results/simple-${name}-ar-mobile.png`,fullPage:true,animations:'disabled'});
  await page.setViewportSize({width:1440,height:1000});await page.goto(url);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),name).toBe(true);
  await page.screenshot({path:`test-results/simple-${name}-ar-desktop.png`,fullPage:true,animations:'disabled'});
 }
});

test('employee picks services from cards, sees the total and removes the last selection safely',async({page})=>{
 await login(page,'cashier');await page.goto('/admin/orders');const f=form(page,'service-order');
 await expect(f.locator('[data-catalog-grid]')).toBeVisible();await expect(f.locator('[data-entry-empty]')).toBeVisible();
 await expect(f.getByRole('button',{name:'Save order',exact:true})).toBeDisabled();
 await f.locator('[data-catalog-item="1"]').click();await expect(f.locator('[data-entry-count]')).toHaveText('1');
 await expect(f.locator('[data-service-total]')).toContainText('600.00');
 await f.getByRole('button',{name:'Part paid now',exact:true}).click();await expect(f.getByLabel('Customer name',{exact:true})).toBeVisible();
 await expect(f.getByLabel('Amount paid',{exact:true})).toBeVisible();
 await f.getByRole('button',{name:'Paid in full now',exact:true}).click();await f.locator('[data-remove-service-line]').click();
 await expect(f.locator('[data-entry-empty]')).toBeVisible();await expect(f.getByRole('button',{name:'Save order',exact:true})).toBeDisabled();
 await f.locator('[data-catalog-search]').fill('no matching service');await expect(f.locator('[data-catalog-empty]')).toBeVisible();
 await f.locator('[data-catalog-search]').fill('');await expect(f.locator('[data-catalog-item="1"]')).toBeVisible();
 await f.locator('[data-catalog-item="1"]').click();await f.locator('[data-catalog-item="2"]').click();
 await f.getByLabel('Service',{exact:true}).first().selectOption('');await expect(f.getByLabel('Service',{exact:true}).first()).toBeVisible();
 await f.getByRole('button',{name:'Save order',exact:true}).click();await expect(f.getByLabel('Service',{exact:true}).first()).toHaveAttribute('aria-invalid','true');expect(db('select count(*) n from orders')[0].n).toBe(0);
});


test('stock shortcuts preselect items and a cleared selected row stays visible for correction',async({page})=>{
 await login(page);const item=(await post(page,'stock-item',null,keyed({name:'Shortcut product',kind:'retail',unit:'piece',price:500,active:1}))).body.id;
 await post(page,'stock-adjust',item,keyed({direction:'in',quantity:'5',unit_cost:200,reason:'Opening stock'}));
 await page.goto('/admin/inventory');const row=page.locator(`[data-stock-row="${item}"]`);
 await row.getByRole('link',{name:'Sell this item',exact:true}).click();const f=form(page,'product-sale');
 await expect(f.getByLabel('Stock item',{exact:true})).toHaveValue(String(item));await expect(f.locator('[data-entry-total]')).toContainText('5.00');
 await f.locator(`[data-catalog-item="${item}"]`).click();await expect(f.getByLabel('Quantity',{exact:true})).toHaveValue('2');
 await f.getByLabel('Stock item',{exact:true}).selectOption('');await expect(f.getByLabel('Stock item',{exact:true})).toBeVisible();
 await expect(f.getByRole('button',{name:'Create product sale',exact:true})).toBeDisabled();
 await page.goto('/admin/inventory');await page.locator(`[data-stock-row="${item}"]`).getByRole('link',{name:'Buy stock',exact:true}).click();
 await expect(form(page,'quick-purchase').getByLabel('Stock item',{exact:true})).toHaveValue(String(item));
});

test('selected services and payment choices remain usable in English and Arabic at employee screen sizes',async({page})=>{
 test.setTimeout(120000);await login(page);
 const selections=[];for(const [code,name,price] of [['DISPLAY-CUT','قص وتصفيف الشعر',15000],['DISPLAY-FACIAL','تنظيف البشرة',35000]]){const result=await post(page,'service',null,{code,name,price,policy:'flexible',active:1});expect(result.status).toBe(200);selections.push(result.body.id);}
 for(const locale of ['en','ar']){
  await page.goto('/language/'+locale);await page.setViewportSize({width:1440,height:1000});await page.goto('/admin/orders');const f=form(page,'service-order');
  for(const id of selections)await f.locator(`[data-catalog-item="${id}"]`).click();
  await expect(f.locator('[data-entry-count]')).toHaveText('2');
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
  await page.screenshot({path:`test-results/employee-service-${locale}-desktop.png`,fullPage:true,animations:'disabled'});
  await page.setViewportSize({width:390,height:844});await page.evaluate(()=>scrollTo(0,0));
  await expect(f.locator('.cq-mobile-summary')).toBeVisible();expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
  await f.locator('.cq-mobile-summary button').click();await expect(f.locator('.cq-checkout h2')).toBeInViewport();await expect(f.getByRole('button',{name:locale==='ar'?'حفظ الطلب':'Save order',exact:true})).toBeVisible();await page.evaluate(()=>scrollTo(0,0));
  await page.screenshot({path:`test-results/employee-service-${locale}-mobile.png`,fullPage:true,animations:'disabled'});
 }
});

test('native sale controls can record an exact payment when enhanced controls are unavailable',async({page,browser})=>{
 await login(page);const item=(await post(page,'stock-item',null,keyed({name:'Fallback product',kind:'retail',unit:'piece',price:500,active:1}))).body.id;
 await post(page,'stock-adjust',item,keyed({direction:'in',quantity:'3',unit_cost:200,reason:'Opening stock'}));
 const context=await browser.newContext({javaScriptEnabled:false,storageState:await page.context().storageState()});const fallback=await context.newPage();await fallback.goto('/admin/product-sales');
 const f=fallback.locator('form[data-operation="product-sale"]');await f.getByLabel('Stock item',{exact:true}).selectOption(String(item));await f.getByLabel('Quantity',{exact:true}).fill('2');await f.getByLabel('Checkout amount',{exact:true}).fill('10');await f.getByLabel('Payment method',{exact:true}).selectOption('2');await f.getByLabel('External reference',{exact:true}).fill('FALLBACK-10');
 await f.getByRole('button',{name:'Create product sale',exact:true}).click();await openLoggedSale(fallback,'product');await expect(fallback).toHaveURL(/sale=\d+/);expect(db('select amount from commerce_settlements')[0].amount).toBe(1000);await context.close();
});

test('Manage shows review requests only while pending and each request opens its order',async({page})=>{
 await login(page);await page.goto('/admin/manage');await expect(page.locator('[data-pending-reviews]')).toHaveCount(0);
 const order=(await post(page,'service-order',null,keyed({lines:[{service_id:1,employee_id:1}],collect_now:'1',checkout:{method_id:2,external_reference:'REVIEW-ORDER'}}))).body.id;
 expect(order).toBeTruthy();const line=db('select id from order_lines where order_id='+order)[0].id;
 const request=await post(page,'financial-request',line,{kind:'credit',amount:100,reason:'Review this service charge'});expect(request.status).toBe(200);
 const payment=db('select id from payments where order_id='+order)[0].id;
 const note=await post(page,'correction-note',payment,{reason:'Review receipt discrepancy'});expect(note.status).toBe(200);
 for(const locale of ['en','ar']){
  await page.goto('/language/'+locale);await page.goto('/admin/manage');await expect(page.locator('[data-pending-reviews="2"]')).toBeVisible();await page.locator('[data-pending-reviews]').click();
  await expect(page).toHaveURL(/admin\/approvals/);await expect(page.locator(`a[href$="/admin/orders?order=${order}"]`)).toHaveCount(2);
  await page.screenshot({path:`test-results/review-requests-${locale}.png`,fullPage:true,animations:'disabled'});
 }
 await page.locator(`a[href$="/admin/orders?order=${order}"]`).first().click();await expect(page).toHaveURL(new RegExp('order='+order));
 expect((await post(page,'financial-reject',request.body.id,{reason:'Reviewed service request'})).status).toBe(200);
 expect((await post(page,'note-approve',note.body.id,{reason:'Reviewed discrepancy note'})).status).toBe(200);
 await page.goto('/admin/manage');await expect(page.locator('[data-pending-reviews]')).toHaveCount(0);
 await page.goto('/admin/approvals');await expect(page.getByText('مفيش طلبات محتاجة مراجعة.',{exact:true})).toBeVisible();
});

test('compact selected rows expose changes on demand and keep payment choices together',async({page})=>{
 test.setTimeout(120000);await login(page);
 for(const locale of ['en','ar']){
  await page.goto('/language/'+locale);await page.setViewportSize({width:1440,height:1000});await page.goto('/admin/orders');const f=form(page,'service-order');
  await expect(f.locator('[data-save-hint]')).toHaveText(locale==='ar'?'اختار خدمة عشان تبدأ.':'Choose a service to begin.');
  await f.locator('[data-catalog-item="1"]').click();await f.locator('[data-catalog-item="2"]').click();
  const row=f.locator('[data-line]').first();await expect(row.locator('[data-row-name]')).toHaveText('Service A');await expect(row.locator('.cq-row-selector')).not.toHaveAttribute('open','');
  await expect(row.getByLabel(locale==='ar'?'الخدمة':'Service',{exact:true})).toBeHidden();await expect(row.locator('[data-service-row-price]')).toContainText('600.00');
  expect((await row.boundingBox()).height).toBeLessThanOrEqual(170);
  await row.locator('.cq-row-selector > summary').click();await expect(row.getByLabel(locale==='ar'?'الخدمة':'Service',{exact:true})).toBeVisible();
  await row.getByLabel(locale==='ar'?'الخدمة':'Service',{exact:true}).selectOption('2');await expect(row.locator('[data-row-name]')).toHaveText('Service B');await expect(f.locator('[data-service-total]')).toContainText('800.00');
  await page.screenshot({path:`test-results/polished-services-${locale}-desktop.png`,fullPage:true,animations:'disabled'});
  for(const width of [360,768]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);await page.screenshot({path:`test-results/polished-services-${locale}-${width}.png`,fullPage:true,animations:'disabled'});}
 }
});

test('compact sales purchases and daily work show their task and next action in Arabic and English',async({page})=>{
 test.setTimeout(120000);await login(page);
 const item=(await post(page,'stock-item',null,keyed({name:'منتج العناية بالشعر',kind:'retail',unit:'piece',price:7500,active:1}))).body.id;
 expect((await post(page,'stock-adjust',item,keyed({direction:'in',quantity:'20',unit_cost:2000,reason:'Opening stock'}))).status).toBe(200);
 const supplier=(await post(page,'supplier',null,keyed({name:'مورد مستحضرات العناية',contact:'010'}))).body.id;
 expect((await post(page,'service-order',null,keyed({lines:[{service_id:1,employee_id:1}],collect_now:'0',customer_id:1}))).status).toBe(200);
 for(const locale of ['en','ar']){
  await page.goto('/language/'+locale);
  for(const [name,path,operation] of [['sale','/admin/product-sales','product-sale'],['purchase','/admin/purchasing','quick-purchase'],['today','/admin/dashboard',null]]){
   await page.setViewportSize({width:1440,height:1000});await page.goto(path);
   if(operation){const f=form(page,operation);await f.locator(`[data-catalog-item="${item}"]`).click();await f.getByLabel(locale==='ar'?'الكمية':'Quantity',{exact:true}).fill('2');if(name==='purchase'){await f.getByLabel(locale==='ar'?'المورد':'Supplier',{exact:true}).selectOption(String(supplier));await f.getByLabel(locale==='ar'?'سعر شراء الوحدة':'Purchase unit price',{exact:true}).fill('20');}await expect(f.locator('[data-row-name]')).toHaveText('منتج العناية بالشعر');}
   else {await expect(page.locator('[data-work-state="pending"]')).toHaveCount(1);await expect(page.locator('.cq-work-identity')).toContainText('Test Customer');}
   for(const width of [1440,390]){await page.setViewportSize({width,height:1000});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),name+locale).toBe(true);await page.screenshot({path:`test-results/polished-${name}-${locale}-${width}.png`,fullPage:true,animations:'disabled'});}
  }
 }
});

test('service and product saves return home and the shared log finds the original sale for returns',async({page})=>{
 test.setTimeout(120000);await login(page);await page.goto('/admin/orders');let f=form(page,'service-order');
 await f.locator('[data-catalog-item="1"]').click();await f.getByLabel('Payment method',{exact:true}).selectOption('2');await f.getByLabel('External reference',{exact:true}).fill('LOG-SERVICE');await f.getByLabel('These services are already finished').check();await save(f,'Save order');
 await expect(page).toHaveURL(/admin\/dashboard$/);let row=page.locator('.cq-saved-sale[data-sale-kind="service"]');await expect(row).toBeVisible();const order=await row.getAttribute('data-sale-id');
 expect((await post(page,'close-order',order)).status).toBe(200);
 const item=(await post(page,'stock-item',null,keyed({name:'منتج مميز للبحث',kind:'retail',unit:'piece',price:5000,active:1}))).body.id;
 expect((await post(page,'stock-adjust',item,keyed({direction:'in',quantity:'8',unit_cost:2000,reason:'Opening stock'}))).status).toBe(200);
 await page.goto('/admin/product-sales');f=form(page,'product-sale');await f.locator(`[data-catalog-item="${item}"]`).click();await f.getByLabel('Quantity',{exact:true}).fill('2');await f.getByLabel('Customer',{exact:true}).selectOption('1');await f.getByLabel('Payment method',{exact:true}).selectOption('2');await f.getByLabel('External reference',{exact:true}).fill('LOG-PRODUCT');await save(f,'Create product sale');
 await expect(page).toHaveURL(/admin\/dashboard$/);row=page.locator('.cq-saved-sale[data-sale-kind="product"]');await expect(row).toContainText('100.00');const sale=await row.getAttribute('data-sale-id');const reference=await row.locator('td').first().locator('strong').innerText();
 await expect(page.locator('[data-sale-kind="service"]')).toHaveCount(1);await expect(page.locator('[data-sale-kind="product"]')).toHaveCount(1);
 await page.getByLabel('Find a sale',{exact:true}).fill(reference);await page.locator('.cq-sales-search').getByRole('button',{name:'Search',exact:true}).click();await expect(page.locator('[data-sale-kind="product"]')).toHaveCount(1);await expect(page.locator('[data-sale-kind="service"]')).toHaveCount(0);
 await page.locator('[data-sale-kind="product"]').getByRole('link',{name:'Open sale',exact:true}).click();await expect(page).toHaveURL(new RegExp('sale='+sale));
 f=form(page,'product-return',sale);await f.getByLabel(/^Quantity returned/).fill('1');await f.getByLabel(/^Return handling/).selectOption('restock');await f.getByLabel('Return reason',{exact:true}).fill('Returned from original sales log');await save(f,'Approve product return');
 await page.goto('/admin/dashboard?sales_search='+encodeURIComponent(reference));row=page.locator('[data-sale-kind="product"]');await expect(row).toContainText('100.00');await expect(row).toContainText('After returns/corrections: EGP 50.00');await expect(row).toContainText('Refund due');
 expect(db('select quantity from stock_items where id='+item)[0].quantity).toBe(7000);expect(db('select count(*) n from product_sales')[0].n).toBe(1);
 await page.getByLabel('Find a sale',{exact:true}).fill('منتج مميز');await page.locator('.cq-sales-search').getByRole('button',{name:'Search',exact:true}).click();await expect(page.locator('[data-sale-kind="product"]')).toHaveCount(1);
 await page.getByLabel('Find a sale',{exact:true}).fill('01000000000');await page.locator('.cq-sales-search').getByRole('button',{name:'Search',exact:true}).click();await expect(page.locator('[data-sale-kind="product"]')).toHaveCount(1);
 for(const locale of ['en','ar']){await page.goto('/language/'+locale);await page.goto('/admin/dashboard');for(const width of [1440,390]){await page.setViewportSize({width,height:1000});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);await page.screenshot({path:`test-results/shared-sales-log-${locale}-${width}.png`,fullPage:true,animations:'disabled'});}}
});


test('cash opening is part of purchase save and disappears for noncash or deferred payment',async({page})=>{
 await login(page,'admin','ar');
 const item=(await post(page,'stock-item',null,keyed({name:'منتج اختبار النقدية',kind:'retail',unit:'piece',price:500,active:1}))).body.id;
 const supplier=(await post(page,'supplier',null,keyed({name:'مورد اختبار النقدية',contact:'010'}))).body.id;
 await page.goto('/admin/purchasing');const f=form(page,'quick-purchase');
 await f.locator(`[data-catalog-item="${item}"]`).click();await f.locator('[name="supplier_id"]').selectOption(String(supplier));
 await f.locator('[name="lines[0][quantity]"]').fill('2');await f.locator('[name="lines[0][money__unit_price]"]').fill('20');
 await expect(page.locator('form[data-operation="open-session"]')).toHaveCount(0);
 await expect(f.locator('[data-checkout-cash]')).toBeVisible();
 await f.locator('[name="checkout[drawer_id]"]').selectOption('1');
 await f.locator('[name="checkout[money__opening_float]"]').fill('100');
 await f.locator('[name="checkout[method_id]"]').selectOption('2');await expect(f.locator('[data-checkout-cash]')).toBeHidden();
 await f.locator('[name="checkout[method_id]"]').selectOption('1');
 await f.locator('[name="pay_now"]').selectOption('0');await expect(f.locator('[data-checkout-cash]')).toBeHidden();
 await f.locator('[name="pay_now"]').selectOption('1');await expect(f.locator('[data-checkout-cash]')).toBeVisible();
 await f.locator('[name="checkout[money__opening_float]"]').fill('10');await save(f,'حفظ المشتريات');
 await expect(page.locator('.cq-errors').first()).toBeVisible();expect(db('select count(*) n from cash_sessions')[0].n).toBe(0);expect(db('select count(*) n from purchases')[0].n).toBe(0);
 await expect(f.locator('[name="supplier_id"]')).toHaveValue(String(supplier));await expect(f.locator('[name="checkout[money__opening_float]"]')).toHaveValue('10');
 await expect(f.locator('[data-catalog-search]')).toHaveValue('');
 await f.locator('[name="checkout[money__opening_float]"]').fill('100');
 for(const width of [390,1440]){await page.setViewportSize({width,height:1000});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);await page.screenshot({path:`test-results/integrated-cash-purchase-ar-${width}.png`,fullPage:true});}
 expect(db('select count(*) n from cash_sessions')[0].n).toBe(0);
 await save(f,'حفظ المشتريات');await expect(page.locator('.cq-notice').first()).toBeVisible();
 expect(db('select count(*) n from cash_sessions')[0].n).toBe(1);expect(db('select opening_float from cash_sessions')[0].opening_float).toBe(10000);
 expect(db('select sum(direction*amount) n from cash_movements')[0].n).toBe(-4000);
 expect(db('select quantity from stock_items where id='+item)[0].quantity).toBe(2000);
 await page.goto('/admin/orders');await expect(form(page,'service-order').locator('[data-checkout-cash]')).toHaveCount(0);
});
