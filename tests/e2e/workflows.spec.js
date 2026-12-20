// E2E (Playwright, real browser against the isolated e2e server): End-to-end workflows: deposit across sessions through final collection and closure (AT-18); every role-visible page renders without server errors.
import {test,expect} from '@playwright/test';
import {login,form,save,newOrder,db,post,reset} from './helpers.js';

test.beforeEach(()=>reset());

test('AT-18 real deposit across sessions, completion, final collection and closure',async({page,browser})=>{
  await login(page);
  await page.goto('/admin/cash');let f=form(page,'open-session');await f.getByLabel('Opening float').fill('200.00');await save(f,'Open cash session');
  await expect(page.locator('.cq-notice')).toContainText('Saved successfully');
  const id=await newOrder(page);
  let p=form(page,'payment',id);await p.getByLabel('Payment amount').fill('300.00');await p.getByLabel('Cash tender').fill('400.00');
  await p.getByText('Advanced collection options',{exact:true}).click();await p.getByText('Choose allocations manually',{exact:true}).click();const lines=db(`SELECT id FROM order_lines WHERE order_id=${id} ORDER BY sequence`);
  await p.locator(`[name="allocations[money__${lines[0].id}]"]`).fill('200.00');await p.locator(`[name="allocations[money__${lines[1].id}]"]`).fill('100.00');await save(p,'Receive payment');
  await expect(page.locator('[data-metric="due"]')).toContainText('700.00');
  const receipt=db(`SELECT * FROM payments WHERE order_id=${id}`)[0];expect(receipt.amount).toBe(30000);expect(receipt.change).toBe(10000);expect((await post(page,'payment',id,{amount:30000,method_id:1,tendered:40000,request_key:receipt.request_key})).body.id).toBe(receipt.id);expect(db(`SELECT COUNT(*) n FROM cash_movements WHERE payment_id=${receipt.id}`)[0].n).toBe(1);
  await page.goto('/admin/cash');const session=db('SELECT * FROM cash_sessions WHERE cashier_id=1 AND closed_at IS NULL')[0];const close=form(page,'close-session',session.id);await close.getByLabel('Counted cash').fill('500.00');await save(close,'Close drawer');
  const employeeContext=await browser.newContext();const employeePage=await employeeContext.newPage();await login(employeePage,'employee');await employeePage.goto('/admin/work');
  for(const line of lines){await save(form(employeePage,'start',line.id),'Start work');await expect(employeePage.locator('.cq-notice')).toContainText('Saved successfully');await save(form(employeePage,'complete',line.id),'Complete work');}
  await employeeContext.close();
  await page.goto('/admin/orders?order='+id);expect((await post(page,'close-order',id)).status).toBe(422);
  const context2=await browser.newContext();const cashier=await context2.newPage();await login(cashier,'cashier2');await cashier.goto('/admin/cash');f=form(cashier,'open-session');await f.getByLabel('Opening float').fill('500.00');await save(f,'Open cash session');await cashier.goto('/admin/orders?order='+id);p=form(cashier,'payment',id);await p.getByLabel('Payment amount').fill('700.00');await p.getByLabel('Cash tender').fill('700.00');await save(p,'Receive payment');await save(form(cashier,'close-order',id),'Close order');
  await expect(cashier.locator('.cq-eyebrow')).toContainText('closed');expect(db(`SELECT lifecycle FROM orders WHERE id=${id}`)[0].lifecycle).toBe('closed');expect(db(`SELECT SUM(amount) total FROM payments WHERE order_id=${id}`)[0].total).toBe(100000);
  await cashier.screenshot({path:'test-results/deposit-order-closed.png',fullPage:true});await context2.close();
});

test('all role-visible operational pages render without server errors',async({page})=>{
  await login(page);
  for(const route of ['catalog','orders','cash','schedule','approvals','reports','administration','audit']){const response=await page.goto('/admin/'+route);expect(response.status(),route).toBe(200);await expect(page.locator('.cq-shell')).toBeVisible();}
  await page.screenshot({path:'test-results/audit-workspace.png',fullPage:true});
});
