// E2E (Playwright, real browser against the isolated e2e server): Phase 7: complete-scope reports, exports and immutable receipt layouts in Arabic and English; printer settings do not create payments.
import {test,expect} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {readFileSync} from 'node:fs';
import {login,reset,post,db} from './helpers.js';

test.beforeEach(()=>reset());
const keyed=data=>({...data,request_key:randomUUID()});

test('Phase 7 complete-scope reports exports and immutable receipt layouts in Arabic and English',async({page})=>{
 test.setTimeout(240000);
 await login(page);
 const item=await post(page,'stock-item',null,keyed({code:'PH7',name:'منتج مرحلة التسليم',kind:'retail',unit:'قطعة',price:1000,active:1}));expect(item.status).toBe(200);
 const supplier=await post(page,'supplier',null,keyed({name:'مورد التسليم',contact:'01012345678'}));expect(supplier.status).toBe(200);
 const purchase=await post(page,'purchase',null,keyed({supplier_id:supplier.body.id,lines:[{item_id:item.body.id,quantity:'2',unit_price:200}]}));expect(purchase.status).toBe(200);
 const line=db('select id from purchase_lines')[0].id;
 expect((await post(page,'purchase-receive',purchase.body.id,keyed({line_id:line,quantity:'2'}))).status).toBe(200);
 expect((await post(page,'supplier-pay',purchase.body.id,keyed({amount:200,method_id:2,external_reference:'=SUPPLIER'}))).status).toBe(200);
 const sale=await post(page,'product-sale',null,keyed({collect_now:'2',customer_id:1,lines:[{item_id:item.body.id,quantity:'1'}],checkout:{amount:500,method_id:2,external_reference:'=PRODUCT'}}));expect(sale.status).toBe(200);
 const receipts=db("select * from commerce_settlements where document_type='sale'");expect(receipts).toHaveLength(1);
 for(const locale of ['ar','en']){
  await page.goto('/language/'+locale);
  await page.goto('/admin/reports');
  await expect(page.locator('.cq-report-print-header')).toBeHidden();
  await expect(page.getByText(locale==='ar'?'الأرصدة المستحقة للموردين':'Supplier balances owed',{exact:true})).toBeVisible();
  for(const width of [360,768,1440]){
   await page.setViewportSize({width,height:1000});await page.goto('/admin/reports');
   await expect(page.locator('#commerce-money')).toContainText('2.00');
   await expect(page.locator('#commerce-records')).toContainText(receipts[0].reference);
   expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
   await page.locator('#commerce-money-chart').screenshot({path:`test-results/phase7-money-${locale}-${width}.png`});
  }
 }
 const download=page.waitForEvent('download');await page.getByRole('link',{name:'Export product and supplier payments CSV',exact:true}).click();const csv=readFileSync(await (await download).path(),'utf8');expect(csv).toContain("'=PRODUCT");expect(csv).toContain("'=SUPPLIER");
 await page.goto('/language/ar');await page.goto('/admin/reports');await page.emulateMedia({media:'print'});await expect(page.locator('#commerce-report details').nth(1).locator('table')).toBeVisible();await page.pdf({path:'test-results/phase7-reports-ar.pdf',format:'A4',printBackground:true});await page.emulateMedia({media:'screen'});
 await page.goto('/commerce/print/settlement/'+receipts[0].id+'?paper=receipt');await expect(page.locator('body')).toHaveClass('receipt');await expect(page.locator('[data-reference]')).toHaveText(receipts[0].reference);
 await page.locator('body').screenshot({path:'test-results/phase7-receipt-ar.png'});
 await page.locator('[name=width]').fill('58');await page.locator('[name=margin]').fill('1');await page.getByRole('button',{name:'تطبيق تنسيق الطباعة',exact:true}).click();await expect(page.locator('body')).toHaveAttribute('data-receipt-width','58');await expect(page.locator('[data-reference]')).toHaveText(receipts[0].reference);await page.locator('body').screenshot({path:'test-results/phase7-receipt-ar-58.png'});
 await page.getByRole('button',{name:'تبديل A5 / A4',exact:true}).click();await expect(page.locator('body')).not.toHaveClass('receipt');
 await page.locator('[name=margin]').fill('12');await page.getByRole('button',{name:'تطبيق تنسيق الطباعة',exact:true}).click();await expect(page.locator('body')).toHaveAttribute('data-print-margin','12');
 await page.emulateMedia({media:'print'});await expect(page.locator('.controls')).toBeHidden();await page.pdf({path:'test-results/phase7-receipt-a4-ar.pdf',format:'A4'});
 expect(db('select count(*) n from commerce_settlements')[0].n).toBe(2);expect(db('select quantity,stock_value from stock_items')[0]).toEqual({quantity:1000,stock_value:200});
});


test('Dynamic printer settings apply to service receipts without creating another payment',async({page})=>{
 test.setTimeout(120000);
 await login(page);
 const draft=await post(page,'draft',null,{customer_id:1,lines:[{service_id:1,quoted:1000,reason:'Printer layout fixture'}]});expect(draft.status).toBe(200);
 expect((await post(page,'issue',draft.body.id,{policy:'flexible'})).status).toBe(200);
 const payment=await post(page,'payment',draft.body.id,keyed({amount:500,method_id:2,external_reference:'PRINT-LAYOUT'}));expect(payment.status).toBe(200);
 const reference=db('select reference from payments')[0].reference;
 await page.goto('/language/ar');await page.goto('/print/payment/'+payment.body.id+'?paper=receipt&width=58&margin=1');
 await expect(page.locator('body')).toHaveClass('receipt');await expect(page.locator('body')).toHaveAttribute('data-receipt-width','58');
 expect((await page.locator('.print-document').boundingBox()).width).toBeLessThanOrEqual(220);
 expect(await page.locator('.print-document').evaluate(document=>document.scrollWidth<=document.clientWidth+1)).toBe(true);
 await page.locator('body').screenshot({path:'test-results/phase7-service-receipt-ar-58.png'});
 await page.emulateMedia({media:'print'});expect((await page.locator('.print-document').boundingBox()).width).toBeLessThanOrEqual(212);await page.pdf({path:'test-results/phase7-service-receipt-ar-58.pdf',width:'58mm',height:'200mm',printBackground:true});await page.emulateMedia({media:'screen'});
 await page.locator('[name=width]').fill('100');await page.getByRole('button',{name:'تطبيق تنسيق الطباعة',exact:true}).click();
 await expect(page.locator('body')).toHaveAttribute('data-receipt-width','100');await expect(page.locator('[data-reference]')).toHaveText(reference);
 expect(db('select count(*) n from payments')[0].n).toBe(1);expect(db("select value from settings where key='receipt_width'")[0].value).toBe('80');
});
