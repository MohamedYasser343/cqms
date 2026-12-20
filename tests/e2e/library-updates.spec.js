// E2E (Playwright, real browser against the isolated e2e server): Library updates: custom service creation, customer history, A5/A4 print, attendance correction by shift leader, Arabic branding on mobile.
import {test,expect} from '@playwright/test';
import {login,form,save,db,reset} from './helpers.js';
test.beforeEach(()=>reset());

test('agent creates a custom service, views customer history, and prints A5 or A4',async({page})=>{
 await login(page,'cashier');
 await page.goto('/admin/orders');
 const f=form(page,'service-order');
 await f.getByRole('button',{name:'Other service',exact:true}).click();
 await f.getByLabel('New service name',{exact:true}).fill('Special binding');
 await f.getByLabel('Custom service price',{exact:true}).fill('12.50');
 await expect(f.locator('[data-service-total]')).toHaveText('EGP 12.50');
 await f.locator('[data-entry-choice-group="collect_now"] button[data-choice-value="0"]').click();
 await f.getByLabel('Customer name',{exact:true}).fill('Mona library customer');
 await f.getByLabel('Phone or email',{exact:true}).fill('010555444');
 await save(f,'Save order');
 await expect(page).toHaveURL(/\/admin\/dashboard$/);
 expect(db('select name,price from services where name="Special binding"')[0]).toEqual({name:'Special binding',price:1250});
 const customer=db('select id from customers where name="Mona library customer"')[0].id;
 await page.getByRole('link',{name:'Customers',exact:true}).click();
 await page.setViewportSize({width:390,height:844});
 await page.getByLabel('Search customers').fill('010555444');
 await page.getByRole('button',{name:'Search',exact:true}).click();
 await page.getByRole('link',{name:'Mona library customer',exact:true}).click();
 await expect(page).toHaveURL(new RegExp(`customer=${customer}.*search=010555444`));
 await expect(page.getByRole('heading',{name:'Mona library customer',exact:true})).toBeVisible();
 await expect(page.getByRole('heading',{name:'Customer history',exact:true})).toBeVisible();
 await expect(page.getByRole('cell',{name:/Special binding/})).toBeVisible();
 await expect(page.locator('.cq-metric').filter({hasText:'Remaining payment'})).toContainText('12.50');
 await expect(page.getByRole('link',{name:'New service order',exact:true})).toHaveAttribute('href',new RegExp(`customer=${customer}$`));
 await expect(page.getByRole('link',{name:'All customers',exact:true})).toHaveAttribute('href',/search=010555444/);
 await page.getByRole('link',{name:'Customer history',exact:true}).press('Enter');
 await expect(page.locator('#customer-history')).toBeFocused();
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=document.documentElement.clientWidth)).toBe(true);
 await page.setViewportSize({width:1440,height:1000});
 await page.screenshot({path:'test-results/library-customer-profile-en.png',fullPage:true});
 const order=db('select id from orders order by id desc limit 1')[0].id;
 await page.goto('/print/order/'+order+'?paper=a5');
 expect(await page.locator('#paper-style').textContent()).toContain('@page{size:A5');
 await page.pdf({path:'test-results/library-receipt-a5.pdf',preferCSSPageSize:true,printBackground:true});
 await page.locator('[data-toggle-paper]').click();
 expect(await page.locator('#paper-style').textContent()).toContain('@page{size:A4');
 await page.locator('[data-toggle-paper]').click();
 expect(await page.locator('#paper-style').textContent()).toContain('@page{size:A5');
});

test('shift leader corrects attendance while agent sees original and effective times',async({page,browser})=>{
 await login(page,'cashier');
 expect(db('select count(*) n from attendance_intervals')[0].n).toBe(0);
 await expect(page.getByText('Record arrival',{exact:true})).toBeVisible();
 await page.screenshot({path:'test-results/dashboard-arrival-before.png',animations:'disabled',clip:{x:300,y:80,width:1140,height:350}});
 await page.getByText('Record arrival',{exact:true}).click();
 await expect(page).toHaveURL(/\/admin\/dashboard$/);
 expect(db('select count(*) n from attendance_intervals')[0].n).toBe(1);
 await expect(page.getByText('Record arrival',{exact:true})).toHaveCount(0);
 await page.screenshot({path:'test-results/dashboard-arrival-after.png',animations:'disabled',clip:{x:300,y:80,width:1140,height:350}});
 await page.getByRole('link',{name:'Attendance',exact:true}).click();
 await expect(page.getByRole('button',{name:'Record departure',exact:true})).toBeVisible();
 await expect(page.locator('form[data-operation="attendance-correct"]')).toHaveCount(0);
 const original=db('select original_in from attendance_intervals')[0].original_in;
 const ctx=await browser.newContext();const leader=await ctx.newPage();await login(leader,'manager');
 await leader.goto('/admin/attendance');
 const interval=db('select id from attendance_intervals where employee_id=3')[0].id;
 const correction=form(leader,'attendance-correct',interval);
 await correction.getByLabel('Arrival',{exact:true}).fill('2026-10-01T09:00');
 await correction.getByLabel('Start UTC offset if ambiguous',{exact:true}).fill('+03:00');
 await correction.getByLabel('Correction reason',{exact:true}).fill('Verified arrival with shift leader');
 await save(correction,'Correct attendance');
 await expect(leader.locator('.cq-notice')).toBeVisible();
 expect(db('select original_in,effective_in from attendance_intervals where id='+interval)[0]).toEqual({original_in:original,effective_in:'2026-10-01 06:00:00'});
 await page.reload();await expect(page.locator('.cq-detail').first()).toContainText('01 Oct 2026');
 await ctx.close();
});

test('Arabic branding and new screens fit mobile',async({page})=>{
 await page.goto('/language/ar');await page.goto('/admin/login');
 await expect(page.locator('.cq-brand-name')).toContainText('مكتبة كوين');
 await login(page,'cashier','ar');await page.setViewportSize({width:390,height:844});
 for(const url of ['/admin/customers','/admin/attendance','/admin/orders']){
  await page.goto(url);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
  await page.screenshot({path:'test-results/library-'+url.split('/').pop()+'-ar-mobile.png',fullPage:true});
 }
 const f=form(page,'service-order');await f.getByRole('button',{name:'خدمة أخرى',exact:true}).click();
 await f.getByLabel('اسم الخدمة الجديدة',{exact:true}).fill('تجليد خاص');
 await f.getByLabel('سعر الخدمة الجديدة',{exact:true}).fill('٢٥.٥٠');
 await expect(f.locator('[data-service-total]')).toContainText('25.50');
 expect((await f.getByLabel('اسم الخدمة الجديدة',{exact:true}).boundingBox()).width).toBeGreaterThan(200);
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 await page.screenshot({path:'test-results/library-custom-service-ar-mobile.png',fullPage:true});
});
