// E2E (Playwright, real browser against the isolated e2e server): Staffing: one-save shifts, staff cannot edit schedules or see peers, attendance restored, legacy scheduling unavailable.
import {test,expect} from '@playwright/test';
import {login,form,save,db,post,reset} from './helpers.js';
test.beforeEach(()=>reset());

test('one save creates a visible shift; staff cannot change schedules or see peers',async({page,browser})=>{
 await login(page,'manager');await page.goto('/admin/schedule?week=2026-10-19');
 await page.locator('[data-add-shift][data-employee="5"][data-date="2026-10-19"]').click();
 const f=form(page,'schedule');await expect(f.getByLabel('Employee',{exact:true})).toHaveValue('5');
 await expect(f.locator('[data-wizard-status]')).toBeHidden();await expect(f.locator('[name="break_minutes"], [name="reason"], [name="status"]')).toHaveCount(0);
 await save(f,'Add assignment');await expect(page.locator('.cq-notice')).toBeVisible();
 const shift=db('SELECT * FROM schedule_entries')[0];expect(shift.status).toBe('published');
 const ctx=await browser.newContext();const employee=await ctx.newPage();await login(employee,'employee');await employee.goto('/admin/schedule?week=2026-10-19&employee_filter=6');
 await expect(employee.locator('[data-shift]')).toHaveCount(1);expect((await employee.request.get('/staff/6/schedule')).status()).toBe(403);
 expect((await post(employee,'schedule',null,{employee_id:5,starts_at:'2026-10-20T09:00',ends_at:'2026-10-20T17:00'})).status).toBe(403);
 const data={employee_id:5,starts_at:'2026-10-19T09:00',ends_at:'2026-10-19T17:00'};expect((await post(page,'schedule',null,data)).status).toBe(422);
 await page.locator(`[data-shift="${shift.id}"]`).click();await save(form(page,'cancel-schedule',shift.id),'Cancel shift');await expect(page.locator('.cq-notice')).toBeVisible();
 await employee.reload();await expect(employee.locator('[data-shift]')).toHaveCount(0);expect(db('SELECT COUNT(*) n FROM cash_sessions')[0].n).toBe(0);await ctx.close();
});

test('attendance is restored while legacy scheduling actions stay unavailable',async({page})=>{
 await login(page);await expect(page.locator('a[href$="/admin/attendance"]')).toHaveCount(1);
 for(const route of ['/admin/review','/staff/5/attendance'])expect((await page.request.get(route)).status()).toBe(404);
 for(const action of ['clock-in','clock-out','correction','correction-approve','correction-reject','template','generate','publish'])expect((await post(page,action,1,{})).status).toBe(404);
 expect(db('SELECT COUNT(*) n FROM attendance_intervals')[0].n).toBe(0);
 await page.goto('/admin/approvals');await expect(page.getByRole('heading',{name:'Requests needing review',exact:true})).toBeVisible();
 await expect(page.locator('.cq-empty[role="status"]')).toHaveText('No requests need review.');
 await expect(page.getByRole('heading',{name:'Service correction requests'})).toHaveCount(0);
});
