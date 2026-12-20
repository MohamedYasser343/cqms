// E2E (Playwright, real browser against the isolated e2e server): Acceptance (AT-xx) flows: server authorization, dynamic service catalog, anonymous atomic checkout and price-override rules.
import {test,expect} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {login,form,save,newOrder,db,post,reset} from './helpers.js';
test.beforeEach(()=>reset());
const key=()=>randomUUID();
const minor=(v)=>String(v);
async function draft(page,lines=[{service_id:1,employee_id:5}],customer=1){const r=await post(page,'draft',null,{customer_id:customer,lines});expect(r.status).toBe(200);return r.body.id;}
async function issue(page,id,policy='flexible',extra={}){const r=await post(page,'issue',id,{policy,...extra});expect(r.status).toBe(200);return id;}
async function order(page,policy='flexible',lines,extra={}){return issue(page,await draft(page,lines),policy,extra);}
async function pay(page,id,amount,extra={}){return post(page,'payment',id,{amount,method_id:2,external_reference:'MANUAL-TEST',request_key:key(),...extra});}
async function start(page,line){return post(page,'start',line,{reason:'Manager work update'});}
const lines=(id)=>db(`SELECT * FROM order_lines WHERE order_id=${id} ORDER BY sequence`);

test('AT-01 and AT-02 server authorization and own-record restrictions',async({page,browser})=>{
  await login(page,'employee');const before=db('SELECT COUNT(*) n FROM orders')[0].n;
  for(const route of ['orders','cash','catalog','reports','administration','approvals'])expect((await page.goto('/admin/'+route)).status()).toBe(403);
  await page.goto('/admin/schedule');expect((await post(page,'open-session',null,{drawer_id:2,opening_float:0})).status).toBe(403);expect((await post(page,'customer',null,{name:'Forbidden',contact:'010'})).status).toBe(403);
  const peer=await page.request.get('/staff/6/schedule');expect(peer.status()).toBe(403);expect((await page.request.get('/staff/5/schedule')).status()).toBe(200);expect(db('SELECT COUNT(*) n FROM orders')[0].n).toBe(before);
  const ctx=await browser.newContext();const manager=await ctx.newPage();await login(manager,'manager');expect((await manager.request.get('/staff/6/schedule')).status()).toBe(200);await ctx.close();
});

test('AT-03 AT-04 dynamic service UI, duplicate rejection and issued snapshots',async({page})=>{
  await login(page);await page.goto('/admin/catalog');const f=form(page,'service');await f.getByLabel('Service code').fill('DYNAMIC');await f.getByLabel('Service name').fill('New dynamic service');await f.getByLabel('Price').fill('45.00');await save(f,'Add service');await expect(page.locator('.cq-notice')).toContainText('Saved successfully');
  const s=db("SELECT * FROM services WHERE code='DYNAMIC'")[0];await page.goto('/admin/orders');await expect(form(page,'service-order').getByLabel('Service',{exact:true})).toContainText('New dynamic service');const id=await order(page,'flexible',[{service_id:s.id,employee_id:5}]);
  expect((await post(page,'service',null,{code:'DYNAMIC',name:'Duplicate',price:1,policy:'flexible',active:1})).status).toBe(422);
  expect((await post(page,'service',s.id,{...s,name:'Changed service',price:9000,active:0})).status).toBe(200);expect(lines(id)[0].name).toBe('New dynamic service');expect(lines(id)[0].quoted).toBe(4500);
  expect((await draftFailure(page,[{service_id:s.id}])).status).toBe(422);expect((await start(page,lines(id)[0].id)).status).toBe(200);expect((await post(page,'complete',lines(id)[0].id,{reason:'Historical work completed'})).status).toBe(200);
});
async function draftFailure(page,ls,customer=1){return post(page,'draft',null,{customer_id:customer,lines:ls});}

test('AT-05 AT-06 anonymous atomic checkout and price override authorization',async({page,browser})=>{
 await login(page);const id=await draft(page,[{service_id:1}],null);expect((await post(page,'issue',id,{policy:'deposit',deposit_value:100})).status).toBe(422);expect((await post(page,'issue',id,{policy:''})).status).toBe(422);
 const failure=await post(page,'issue',id,{policy:'before',checkout:{method_id:2,request_key:key()}});expect(failure.status).toBe(422);expect(db(`SELECT lifecycle FROM orders WHERE id=${id}`)[0].lifecycle).toBe('draft');expect(db(`SELECT COUNT(*) n FROM payments WHERE order_id=${id}`)[0].n).toBe(0);
 expect((await post(page,'issue',id,{policy:'before',checkout:{method_id:2,external_reference:'ANON-CHECKOUT',request_key:key()}})).status).toBe(200);expect(db(`SELECT SUM(amount) n FROM payments WHERE order_id=${id}`)[0].n).toBe(60000);
 const ctx=await browser.newContext();const cashier=await ctx.newPage();await login(cashier,'cashier');expect((await draftFailure(cashier,[{service_id:1,quoted:500,reason:'Cashier override'}])).status).toBe(403);await ctx.close();
 const override=await draft(page,[{service_id:1,quoted:500,reason:'Authorized customer quote'}]);await issue(page,override);expect(lines(override)[0].quoted).toBe(500);
});

test('AT-07 AT-08 AT-09 AT-10 before, after and rounded deposit gates',async({page,browser})=>{
 await login(page);const before=await order(page,'before',[{service_id:1,quoted:1000,reason:'Gate test quote',employee_id:5}]);let l=lines(before)[0];expect((await pay(page,before,900)).status).toBe(200);expect((await start(page,l.id)).status).toBe(422);expect((await pay(page,before,100)).status).toBe(200);expect((await start(page,l.id)).status).toBe(200);
 const after=await order(page,'after',[{service_id:1,employee_id:5},{service_id:2,employee_id:5}]);let ls=lines(after);expect((await pay(page,after,100)).status).toBe(422);expect((await start(page,ls[0].id)).status).toBe(200);await post(page,'complete',ls[0].id,{reason:'One line complete'});expect((await pay(page,after,100)).status).toBe(422);await start(page,ls[1].id);await post(page,'complete',ls[1].id,{reason:'All lines complete'});expect((await pay(page,after,100)).status).toBe(200);
 const deposit=await order(page,'deposit',[{service_id:1,quoted:1001,reason:'Rounding quote',employee_id:5}],{deposit_kind:'percent',deposit_value:3000});l=lines(deposit)[0];expect(db(`SELECT required_deposit FROM orders WHERE id=${deposit}`)[0].required_deposit).toBe(301);await pay(page,deposit,300);expect((await start(page,l.id)).status).toBe(422);await pay(page,deposit,1);expect((await start(page,l.id)).status).toBe(200);
 const override=await order(page,'before');l=lines(override)[0];const ctx=await browser.newContext();const employee=await ctx.newPage();await login(employee,'employee');expect((await post(employee,'start',l.id,{override:1,reason:'Cannot override'})).status).toBe(422);await ctx.close();expect((await post(page,'start',l.id,{override:1,reason:'Owner approved start exception'})).status).toBe(200);expect(db(`SELECT * FROM audit_events WHERE action='work.gate_override' AND entity_id=${l.id}`).length).toBe(1);
});

test('AT-11 AT-12 AT-14 atomic allocations, overpayment and request replay',async({page})=>{
 await login(page);const id=await order(page,'flexible',[{service_id:1},{service_id:2}]);const ls=lines(id);const other=await order(page);const pkey=key();const receipt=await pay(page,id,30000,{request_key:pkey,allocations:{[ls[0].id]:20000,[ls[1].id]:10000}});expect(receipt.status).toBe(200);
 const replay=await pay(page,id,30000,{request_key:pkey,allocations:{[ls[0].id]:20000,[ls[1].id]:10000}});expect(replay.body.id).toBe(receipt.body.id);expect(db(`SELECT COUNT(*) n FROM payments WHERE request_key='${pkey}'`)[0].n).toBe(1);
 for(const extra of [{allocations:{[ls[0].id]:1}},{allocations:{[lines(other)[0].id]:100}},{allocations:{[ls[0].id]:60000}}])expect((await pay(page,id,100,extra)).status).toBe(422);
 expect((await pay(page,id,70001)).status).toBe(422);expect(db(`SELECT SUM(amount) n FROM payments WHERE order_id=${id}`)[0].n).toBe(30000);
});

test('AT-16 cash requires session while noncash remains independent',async({page,browser})=>{
 const ctx=await browser.newContext();const cashier=await ctx.newPage();await login(cashier,'cashier');const id=await order(cashier);expect((await pay(cashier,id,100,{method_id:1,tendered:100})).status).toBe(422);expect((await pay(cashier,id,100)).status).toBe(200);expect(db('SELECT COUNT(*) n FROM cash_sessions WHERE cashier_id=3')[0].n).toBe(0);expect(db('SELECT COUNT(*) n FROM attendance_intervals WHERE employee_id=3')[0].n).toBe(0);await ctx.close();
});

test('AT-19 AT-20 AT-21 AT-22 AT-23 real cancellation and refund with drawer funding',async({page})=>{
 await login(page);const id=await newOrder(page);const ls=lines(id);const p=form(page,'payment',id);await p.getByLabel('Payment method').selectOption('2');await p.getByLabel('Payment amount').fill('300.00');await p.getByLabel('External payment reference').fill('DEPOSIT-REFUND-TEST');await p.getByText('Advanced collection options',{exact:true}).click();await p.getByText('Choose allocations manually',{exact:true}).click();await p.locator(`[name="allocations[money__${ls[0].id}]"]`).fill('200.00');await p.locator(`[name="allocations[money__${ls[1].id}]"]`).fill('100.00');await save(p,'Receive payment');
 await page.getByText('More options and history',{exact:true}).click();const manage=page.getByText('Manage service: Service B',{exact:true});await manage.click();let f=form(page,'cancel-line',ls[1].id);await f.getByLabel('Cancellation reason').fill('Customer canceled Service B');await save(f,'Cancel service');await expect(page.locator('[data-metric="due"]')).toContainText('400.00');await page.getByText('More options and history',{exact:true}).click();await expect(page.locator(`tr[data-line-id="${ls[1].id}"] td`).last()).toContainText('100.00');
 expect((await pay(page,id,1,{allocations:{[ls[1].id]:1}})).status).toBe(422);
 const allocation=db(`SELECT a.id FROM payment_allocations a JOIN order_lines l ON l.id=a.line_id WHERE l.id=${ls[1].id}`)[0].id;
 f=form(page,'refund-request',id);await f.getByLabel('Refund amount').fill('100.00');await f.getByLabel('Refund reason').fill('Return canceled service deposit');await f.locator(`[name="allocations[money__${allocation}]"]`).fill('100.00');await save(f,'Request refund');const req=db(`SELECT id FROM refund_requests WHERE order_id=${id}`)[0].id;
 f=form(page,'refund-approve',req);await f.getByLabel('Refund review reason').fill('Cancellation verified');await save(f,'Approve refund');expect((await post(page,'disburse',req,{request_key:key()})).status).toBe(422);
 await page.goto('/admin/cash');f=form(page,'open-session');await f.getByLabel('Opening float').fill('20.00');await save(f,'Open cash session');const s=db('SELECT id FROM cash_sessions WHERE cashier_id=1 AND closed_at IS NULL')[0].id;expect((await post(page,'disburse',req,{request_key:key()})).status).toBe(422);
 expect((await post(page,'movement',s,{kind:'paid_in',amount:8000,category:'Actual replenishment',reason:'Fund canceled-service refund',request_key:key()})).status).toBe(200);await page.goto('/admin/orders?order='+id);await save(form(page,'disburse',req),'Disburse refund');expect((await post(page,'disburse',req,{request_key:key()})).status).toBe(422);
 expect((await pay(page,id,40000)).status).toBe(200);await start(page,ls[0].id);await post(page,'complete',ls[0].id,{reason:'Service A completed'});expect((await post(page,'close-order',id)).status).toBe(200);expect((await post(page,'cancel-line',ls[0].id,{reason:'Cannot cancel delivered work'})).status).toBe(422);expect(db(`SELECT SUM(amount) n FROM credits WHERE line_id=${ls[1].id}`)[0].n).toBe(40000);expect(db(`SELECT session_id FROM refunds WHERE request_id=${req}`)[0].session_id).toBe(s);
 const unpaid=await order(page);expect((await post(page,'cancel-line',lines(unpaid)[0].id,{reason:'Unpaid cancellation'})).status).toBe(200);expect(db(`SELECT COUNT(*) n FROM payments WHERE order_id=${unpaid}`)[0].n).toBe(0);
});
