import {test,expect} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {execFileSync,spawn} from 'node:child_process';
import {login,form,save,db,post,reset,execute,race} from './helpers.js';
test.beforeEach(()=>reset());
const k=()=>randomUUID();
async function issued(page,quote=1000,policy='flexible'){let r=await post(page,'draft',null,{customer_id:1,lines:[{service_id:1,quoted:quote,reason:quote===0?'Complimentary approved work':'Fixture quote',employee_id:5}]});expect(r.status).toBe(200);let id=r.body.id;expect((await post(page,'issue',id,{policy,deposit_kind:'fixed',deposit_value:policy==='deposit'?quote:0})).status).toBe(200);return id;}
async function pay(page,id,amount,extra={}){return post(page,'payment',id,{amount,method_id:2,external_reference:'Actual manual receipt',request_key:k(),...extra});}

test('AT-24 AT-25 AT-47 AT-50 error return, explicit closure, zero charge and order revision',async({page})=>{
 await login(page);let id=await issued(page);await pay(page,id,1000);const a=db(`SELECT a.id FROM payment_allocations a JOIN payments p ON p.id=a.payment_id WHERE p.order_id=${id}`)[0].id;
 let req=await post(page,'refund-request',id,{amount:1000,method_id:2,purpose:'payment_error_return',reason:'Recorded receipt amount was wrong; bank reversal confirmed',allocations:{[a]:1000}});expect(req.status).toBe(200);expect((await post(page,'close-order',id)).status).toBe(422);await post(page,'refund-approve',req.body.id,{reason:'Bank reversal reviewed'});await post(page,'disburse',req.body.id,{external_reference:'BANK-REVERSAL-1000',request_key:k()});expect(db(`SELECT SUM(amount) n FROM payments WHERE order_id=${id}`)[0].n).toBe(1000);await pay(page,id,800,{correction_id:db('SELECT id FROM financial_corrections')[0].id});expect(db('SELECT status FROM financial_corrections')[0].status).toBe('replaced');expect(db('SELECT correction_id FROM payments ORDER BY id DESC LIMIT 1')[0].correction_id).not.toBeNull();expect((await post(page,'close-order',id)).status).toBe(422);
 let line=db(`SELECT id FROM order_lines WHERE order_id=${id}`)[0].id;await post(page,'start',line,{reason:'Work started after reversal'});await post(page,'complete',line,{reason:'Work delivered with partial balance'});expect((await post(page,'close-order',id)).status).toBe(422);await pay(page,id,200);expect((await post(page,'close-order',id)).status).toBe(200);expect((await post(page,'reopen',id,{reason:''})).status).toBe(422);expect((await post(page,'reopen',id,{reason:'Customer approved later service'})).status).toBe(200);
 expect((await post(page,'revise',id,{reason:'Add accepted service',customer_accepted:1,line:{service_id:2,employee_id:5},policy:'before'})).status).toBe(200);expect(db(`SELECT revision FROM orders WHERE id=${id}`)[0].revision).toBe(2);expect(db(`SELECT quoted FROM order_lines WHERE id=${line}`)[0].quoted).toBe(1000);
 const free=await issued(page,0);line=db(`SELECT id FROM order_lines WHERE order_id=${free}`)[0].id;await post(page,'start',line,{reason:'Complimentary start'});await post(page,'complete',line,{reason:'Complimentary finish'});expect((await post(page,'close-order',free)).status).toBe(200);expect(db(`SELECT COUNT(*) n FROM payments WHERE order_id=${free}`)[0].n).toBe(0);
 const dep=await issued(page,1000,'deposit');line=db(`SELECT id FROM order_lines WHERE order_id=${dep}`)[0].id;await post(page,'credit',line,{amount:900,reason:'Reduce service scope'});await pay(page,dep,100);expect((await post(page,'start',line,{reason:'Effective threshold capped'})).status).toBe(200);
});

test('AT-21 concurrent refund approvals reserve only available receipt funds',async({page})=>{
 await login(page);const id=await issued(page,100);await pay(page,id,100);const a=db('SELECT id FROM payment_allocations')[0].id;const l=db('SELECT id FROM order_lines')[0].id;await post(page,'credit',l,{amount:100,reason:'Full service credit'});const ids=[];for(let i=0;i<2;i++){const r=await post(page,'refund-request',id,{amount:80,method_id:2,reason:'Competing refund request',allocations:{[a]:80}});expect(r.status).toBe(200);ids.push(r.body.id);}const results=await race(ids.map(id=>({user:1,action:'approve',id,data:{reason:'Confirm available refund'}})));expect(results.filter(x=>x.ok).length).toBe(1);const excessive=await post(page,'refund-request',id,{amount:101,method_id:2,reason:'Exceeds original receipt',allocations:{[a]:101}});expect(excessive.status).toBe(200);expect((await post(page,'refund-approve',excessive.body.id,{reason:'Excess request denied'})).status).toBe(422);
});

test('AT-13 AT-27 EX-03 exact drawer reconciliation and variance explanation',async({page})=>{
 await login(page);let r=await post(page,'open-session',null,{drawer_id:1,opening_float:20000});expect(r.status).toBe(200);const session=r.body.id;const id=await issued(page,100000);expect((await pay(page,id,100000,{method_id:1,tendered:110000,change:9000})).status).toBe(422);expect((await pay(page,id,100000,{method_id:1,tendered:110000,change:10000})).status).toBe(200);
 const l=db(`SELECT id FROM order_lines WHERE order_id=${id}`)[0].id,a=db('SELECT id FROM payment_allocations')[0].id;await post(page,'credit',l,{amount:10000,reason:'Partial service credit'});const req=await post(page,'refund-request',id,{amount:10000,method_id:1,reason:'Return credit in cash',allocations:{[a]:10000}});await post(page,'refund-approve',req.body.id,{reason:'Credit verified'});await post(page,'disburse',req.body.id,{request_key:k()});for(const [kind,amount] of [['paid_in',5000],['paid_out',3000],['safe_drop',60000]])expect((await post(page,'movement',session,{kind,amount,category:'EX-03',reason:'Actual documented funds movement',request_key:k()})).status).toBe(200);
 const noncash=await issued(page,40000);await pay(page,noncash,40000);expect((await post(page,'close-session',session,{counted:51000})).status).toBe(422);
 await page.goto('/admin/cash');let f=form(page,'close-session',session);await f.locator('..').locator(':scope > summary').click();await f.getByLabel('Counted cash').fill('510.00');await f.getByLabel('Variance or forced closure reason').fill('Physical drawer short by 10 currency units');await save(f,'Close cash session');const s=db(`SELECT * FROM cash_sessions WHERE id=${session}`)[0];expect(s.expected).toBe(52000);expect(s.variance).toBe(-1000);expect(db(`SELECT COUNT(*) n FROM cash_movements WHERE session_id=${session} AND kind='payment'`)[0].n).toBe(1);
});

test('AT-35 EX-04 report planned 450, actual 520 and outside 70 minutes',async({page})=>{
 await login(page);await post(page,'schedule',null,{employee_id:5,starts_at:'2026-10-09T09:00:00+03:00',ends_at:'2026-10-09T17:00:00+03:00',break_minutes:30,status:'published',reason:'Worked example schedule'});
 execute("INSERT INTO attendance_intervals (employee_id,original_in,original_out,effective_in,effective_out,in_key) VALUES (5,'2026-10-09 05:50:00','2026-10-09 10:00:00','2026-10-09 05:50:00','2026-10-09 10:00:00','EX04-A'),(5,'2026-10-09 10:30:00','2026-10-09 15:00:00','2026-10-09 10:30:00','2026-10-09 15:00:00','EX04-B')");
 await page.goto('/admin/reports?from=2026-10-09&to=2026-10-09');const row=page.locator('.cq-card').filter({has:page.getByRole('heading',{name:'Planned versus actual hours'})}).locator('tr').filter({has:page.getByRole('cell',{name:'Employee',exact:true})});const cells=await row.locator('td').allTextContents();expect(cells).toEqual(['Employee','450','520','70','70','0']);
});

test('AT-39 AT-40 AT-49 reports, cutoff, safe export and repeatable print layouts',async({page})=>{
 await login(page);const id=await issued(page,1000);await pay(page,id,1000);const payment=db('SELECT * FROM payments')[0];const n=db('SELECT COUNT(*) n FROM payments')[0].n;await page.goto('/print/payment/'+payment.id);await expect(page.locator('[data-reference]')).toHaveText(payment.reference);await page.getByRole('button',{name:'Toggle receipt / A4'}).click();await expect(page.locator('body')).toHaveClass('receipt');await page.emulateMedia({media:'print'});await page.pdf({path:'test-results/payment-receipt.pdf',format:'A4'});await page.emulateMedia({media:'screen'});await page.reload();await expect(page.locator('[data-reference]')).toHaveText(payment.reference);expect(db('SELECT COUNT(*) n FROM payments')[0].n).toBe(n);
 await page.goto('/admin/reports');const response=await page.request.get('/reports/export');expect(response.status()).toBe(200);expect(await response.text()).toContain('"Card (manual)",1000,0,1000');
 const line=db('SELECT id FROM order_lines')[0].id,a=db('SELECT id FROM payment_allocations')[0].id;await post(page,'credit',line,{amount:100,reason:'Later partial credit'});let req=await post(page,'refund-request',id,{amount:100,method_id:2,reason:'Later refund after historical cutoff',allocations:{[a]:100}});await post(page,'refund-approve',req.body.id,{reason:'Credit reviewed'});await post(page,'disburse',req.body.id,{external_reference:'LATER-REFUND',request_key:k()});const refund=db('SELECT * FROM refunds')[0];await page.goto('/print/refund/'+refund.id);await expect(page.locator('body')).toContainText(payment.reference);await expect(page.locator('body')).toContainText(refund.reference);
});

test('AT-42 main workflow and assets operate with external network blocked',async({page,context})=>{
 const external=[];await context.route('**/*',route=>{if(new URL(route.request().url()).hostname!=='127.0.0.1'){external.push(route.request().url());return route.abort();}return route.continue();});await login(page);const id=await issued(page);expect((await pay(page,id,1000)).status).toBe(200);await page.goto('/admin/attendance');await save(form(page,'clock-in'),'Clock in');await page.goto('/print/order/'+id);await expect(page.getByText('Order:',{exact:false})).toBeVisible();expect(external).toEqual([]);
});

test('AT-44 consistent online snapshot restores into isolated deployment and permits login',async({page,browser})=>{
 await login(page);const id=await issued(page);await pay(page,id,300);await post(page,'open-session',null,{drawer_id:1,opening_float:200});await pay(page,id,100,{method_id:1,tendered:100});await post(page,'clock-in',null,{request_key:k()});const env={...process.env,APP_ENV:'testing',DB_URL:'',DB_CONNECTION:'sqlite',DB_DATABASE:process.cwd()+'/storage/cqms-e2e.sqlite',CACHE_STORE:'array',SESSION_DRIVER:'file',APP_DEBUG:'false'};
 const keyed=data=>({...data,request_key:k()});
 const stock=await post(page,'stock-item',null,keyed({code:'RESTORE-P7',name:'Restored product',kind:'retail',unit:'piece',price:1000,active:1}));expect(stock.status).toBe(200);
 const supplier=await post(page,'supplier',null,keyed({name:'Restore supplier',contact:'01012345678'}));expect(supplier.status).toBe(200);
 const purchase=await post(page,'purchase',null,keyed({supplier_id:supplier.body.id,lines:[{item_id:stock.body.id,quantity:'2',unit_price:200}]}));expect(purchase.status).toBe(200);
 expect((await post(page,'purchase-receive',purchase.body.id,keyed({line_id:db('select id from purchase_lines')[0].id,quantity:'2'}))).status).toBe(200);
 expect((await post(page,'product-sale',null,keyed({collect_now:'1',lines:[{item_id:stock.body.id,quantity:'1'}],checkout:{amount:1000,method_id:2,external_reference:'RESTORE-COMMERCE'}}))).status).toBe(200);
 const backup=execFileSync('php',['artisan','cqms:backup','--no-ansi'],{env,encoding:'utf8'}).trim();const target=process.cwd()+'/storage/cqms-restored-'+Date.now()+'.sqlite';execFileSync('php',['artisan','cqms:restore',backup,target,'--no-ansi'],{env});const restored=JSON.parse(execFileSync('python3',['-c',"import sqlite3,json,sys\nc=sqlite3.connect(sys.argv[1]);print(json.dumps([c.execute('SELECT COUNT(*) FROM users').fetchone()[0],c.execute('SELECT SUM(amount) FROM payments').fetchone()[0],c.execute('SELECT COUNT(*) FROM attendance_intervals').fetchone()[0],c.execute('SELECT opening_float FROM cash_sessions').fetchone()[0],c.execute('SELECT SUM(direction*amount) FROM cash_movements').fetchone()[0]]))",target],{encoding:'utf8'}));expect(restored).toEqual([7,400,1,200,100]);
 const restorePort=Number(process.env.CQMS_E2E_PORT||8097)+1;
 const restoreUrl=`http://127.0.0.1:${restorePort}`;
 const proc=spawn('php',['artisan','serve','--host=127.0.0.1',`--port=${restorePort}`,'--no-reload','--no-interaction'],{env:{...env,DB_DATABASE:target,APP_URL:restoreUrl},stdio:'ignore',detached:true});
 try {
  let ready=false;
  for(let i=0;i<30;i++){try{if((await fetch(restoreUrl+'/admin/login')).ok){ready=true;break;}}catch{}await new Promise(r=>setTimeout(r,200));}
  expect(ready,'Isolated restored server must start on its own port').toBe(true);
  const ctx=await browser.newContext({baseURL:restoreUrl});
  const restoredPage=await ctx.newPage();await login(restoredPage);await restoredPage.goto('/admin/orders?order='+id);await expect(restoredPage.locator('[data-metric="due"]')).toContainText('6.00');
  await restoredPage.goto('/admin/inventory');await expect(restoredPage.getByText('Restored product',{exact:true}).first()).toBeVisible();
  await restoredPage.goto('/admin/reports');await expect(restoredPage.locator('#commerce-records')).toContainText('10.00');
  await restoredPage.goto('/commerce/print/settlement/1');await expect(restoredPage.locator('body')).toContainText('Restored product');await expect(restoredPage.locator('body')).toContainText('10.00');await ctx.close();
 } finally {try{process.kill(-proc.pid,'SIGTERM');}catch(error){if(error.code!=='ESRCH')throw error;}}
 expect(db(`SELECT SUM(amount) n FROM payments WHERE order_id=${id}`)[0].n).toBe(400);
});
