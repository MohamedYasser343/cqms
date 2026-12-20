// E2E (Playwright, real browser against the isolated e2e server): Shared component layout: dropdown spacing, help panels and Arabic field-error messages on desktop and mobile.
import {test,expect} from '@playwright/test';
import {login,reset,db,form as operationForm} from './helpers.js';
test.beforeEach(()=>reset());
for(const locale of ['ar','en']){
 test(`shared dropdown spacing and stable help panels on desktop and mobile ${locale}`,async({page})=>{
  await login(page,'admin',locale);
  for(const viewport of [{width:888,height:710},{width:390,height:844}]){
   await page.setViewportSize(viewport);await page.goto('/admin/orders');
   const select=page.locator('form[data-operation=service-order] select[name="lines[0][service_id]"]');
   const style=await select.evaluate(el=>{const s=getComputedStyle(el);return{appearance:s.appearance,padding:s.paddingInlineEnd,position:s.backgroundPosition,image:s.backgroundImage};});
   expect(style.appearance).toBe('none');expect(parseFloat(style.padding)).toBeGreaterThanOrEqual(40);expect(style.image).toContain('svg');expect(style.position).toContain(locale==='ar'?'14px':'100%');
   await page.goto('/admin/reports');const heading=page.locator('#delivery-states .cq-section-heading');const help=heading.locator('.cq-help');const icon=help.locator('summary');
   await icon.scrollIntoViewIfNeeded();const before=await icon.boundingBox();const title=await heading.locator('h3').boundingBox();
   await icon.focus();await page.keyboard.press('Enter');await expect(help).toHaveAttribute('open','');await expect(help.locator('[role=note]')).toBeVisible();
   const after=await icon.boundingBox();const titleAfter=await heading.locator('h3').boundingBox();const note=await help.locator('[role=note]').boundingBox();
   expect(Math.abs(after.x-before.x)).toBeLessThan(1);expect(Math.abs(titleAfter.width-title.width)).toBeLessThan(1);expect(note.y).toBeGreaterThanOrEqual(titleAfter.y+titleAfter.height);expect(note.x).toBeGreaterThanOrEqual(0);expect(note.x+note.width).toBeLessThanOrEqual(viewport.width);
   await page.screenshot({path:`test-results/components-help-${locale}-${viewport.width}.png`,fullPage:true});await page.keyboard.press('Enter');await expect(help).not.toHaveAttribute('open','');
  }
 });
}

test('Arabic field errors explain required, email, password and numeric inputs before one-save submission',async({page})=>{
 await login(page,'admin','ar');await page.setViewportSize({width:888,height:710});await page.goto('/admin/orders');const form=operationForm(page,'service-order');await form.locator('[name="lines[0][service_id]"]').selectOption('1');await form.locator('[name=collect_now]').selectOption('0');
 let posts=0;page.on('request',r=>{if(r.method()==='POST'&&r.url().includes('/actions/service-order'))posts++;});
 await form.getByRole('button',{name:'حفظ الطلب',exact:true}).click();const name=form.getByLabel('اسم العميل');const contact=form.getByLabel('رقم التليفون أو الإيميل');
 await expect(name).toBeFocused();await expect(name).toHaveAttribute('aria-invalid','true');await expect(form.locator('.cq-field-error')).toHaveText(['اكتب اسم العميل عشان تكمّل.','اكتب رقم التليفون أو الإيميل عشان تكمّل.']);
 const errorId=await name.getAttribute('aria-describedby');await expect(form.locator(`#${errorId}`)).toHaveAttribute('role','alert');expect(await form.evaluate(f=>f.noValidate)).toBe(true);expect(posts).toBe(0);
 await form.screenshot({path:'test-results/components-arabic-validation.png'});await name.fill('عميل واجهة');await contact.fill('01022334455');await expect(form.locator('.cq-field-error')).toHaveCount(0);await expect(name).not.toHaveAttribute('aria-invalid','true');
 await expect(form.locator('.cq-confirm-panel')).toHaveCount(0);await form.getByRole('button',{name:'حفظ الطلب',exact:true}).click();await expect(page.locator('.cq-notice')).toBeVisible();expect(posts).toBe(1);expect(db("SELECT COUNT(*) n FROM customers WHERE name='عميل واجهة'")[0].n).toBe(1);
 await page.goto('/admin/administration');const account=page.locator('form[data-operation=user]').first();await account.getByLabel('اسم صاحب الحساب').fill('اختبار');await account.getByLabel('كلمة مرور الحساب').fill('Component-check-only-2026!');await account.getByLabel('إيميل الحساب').fill('incorrect');await account.locator('[data-review-start]').click();await expect(account.locator('.cq-field-error')).toContainText('إيميل صحيح');await expect(account.getByLabel('إيميل الحساب')).toBeFocused();
 await account.getByLabel('إيميل الحساب').fill('layout@cqms.test');await account.getByLabel('كلمة مرور الحساب').fill('short');await account.locator('[data-review-start]').click();await expect(account.locator('.cq-field-error')).toContainText('12 أحرف على الأقل');
 const settings=page.locator('form[data-operation=settings]');const width=settings.getByLabel('عرض الإيصال بالمليمتر');await width.fill('120');await settings.locator('[data-review-start]').click();await expect(settings.locator('.cq-field-error')).toContainText('100');await width.fill('50');await settings.locator('[data-review-start]').click();await expect(settings.locator('.cq-field-error')).toContainText('58');await width.fill('80');await expect(settings.locator('.cq-field-error')).toHaveCount(0);

});
