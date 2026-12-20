// E2E (Playwright, real browser against the isolated e2e server): Concurrency invariants (AT-15/26/28/29): competing payments serialize, session uniqueness, cash-post vs close races, overlapping shifts.
import {test,expect} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {login,db,post,reset,race,execute} from './helpers.js';
test.beforeEach(()=>reset());
const k=()=>randomUUID();
async function order(page,amount=500){let r=await post(page,'draft',null,{customer_id:1,lines:[{service_id:1,quoted:amount,reason:'Concurrency fixture quote'}]});expect(r.status).toBe(200);let id=r.body.id;r=await post(page,'issue',id,{policy:'flexible'});expect(r.status).toBe(200);return id;}

test('AT-15 separate PHP connections serialize competing payments',async({page})=>{
 await login(page);const id=await order(page);const results=await race([1,2].map(()=>({user:1,action:'payment',id,data:{amount:400,method_id:2,external_reference:'RACE-RECEIPT',request_key:k()}})));expect(results.filter(r=>r.ok).length).toBe(1);expect(db(`SELECT SUM(amount) n FROM payments WHERE order_id=${id}`)[0].n).toBe(400);expect(db(`SELECT SUM(a.amount) n FROM payment_allocations a JOIN payments p ON p.id=a.payment_id WHERE p.order_id=${id}`)[0].n).toBe(400);
});

test('AT-26 AT-28 AT-29 session uniqueness and cash-post/close race',async({page})=>{
 await login(page);const opens=await race([1,3].map(user=>({user,action:'open',data:{drawer_id:1,opening_float:200}})));expect(opens.filter(r=>r.ok).length).toBe(1);const session=db('SELECT * FROM cash_sessions WHERE closed_at IS NULL')[0];expect((await race([{user:session.cashier_id,action:'open',data:{drawer_id:2,opening_float:0}}]))[0].ok).toBe(false);const id=await order(page);const results=await race([{user:session.cashier_id,action:'payment',id,data:{amount:100,method_id:1,tendered:100,request_key:k()}},{user:session.cashier_id,action:'close',id:session.id,data:{counted:200,reason:'Physical count after race'}}]);expect(results[1].ok).toBe(true);const closed=db(`SELECT * FROM cash_sessions WHERE id=${session.id}`)[0];const received=db(`SELECT COALESCE(SUM(amount),0) n FROM payments WHERE order_id=${id}`)[0].n;expect(closed.expected).toBe(200+received);expect(closed.variance).toBe(received===0?0:-received);
 expect((await post(page,'movement',session.id,{kind:'paid_in',amount:1,category:'Test',reason:'Closed posting denied',request_key:k()})).status).toBe(422);expect(()=>execute(`UPDATE cash_sessions SET counted=999 WHERE id=${session.id}`)).toThrow();
 expect((await post(page,'review-session',session.id,{reason:'Variance confirmed without rewriting count'})).status).toBe(200);expect(db(`SELECT counted FROM cash_sessions WHERE id=${session.id}`)[0].counted).toBe(200);
});

test('parallel overlapping shifts create only one assignment',async({page})=>{
 await login(page);const data={employee_id:5,starts_at:'2026-10-19T09:00',ends_at:'2026-10-19T17:00'};
 const results=await race([1,2].map(()=>({user:1,action:'schedule',data})));expect(results.filter(x=>x.ok)).toHaveLength(1);expect(db('SELECT COUNT(*) n FROM schedule_entries')[0].n).toBe(1);
});

test('AT-41 AT-43 protected history and injected write failure fully roll back',async({page})=>{
 await login(page);const id=await order(page);const key=k();execute("CREATE TRIGGER injected_failure BEFORE INSERT ON audit_events WHEN NEW.action='payment.posted' BEGIN SELECT RAISE(ABORT,'Injected storage failure'); END;");let r=await post(page,'payment',id,{amount:100,method_id:2,external_reference:'FAILURE-TEST',request_key:key});expect(r.status).toBe(422);expect(db(`SELECT COUNT(*) n FROM payments WHERE order_id=${id}`)[0].n).toBe(0);expect(db('SELECT COUNT(*) n FROM payment_allocations')[0].n).toBe(0);execute('DROP TRIGGER injected_failure');r=await post(page,'payment',id,{amount:100,method_id:2,external_reference:'FAILURE-TEST',request_key:key});expect(r.status).toBe(200);
 for(const sql of [`UPDATE payments SET amount=90 WHERE id=${r.body.id}`,`DELETE FROM payments WHERE id=${r.body.id}`,`UPDATE order_lines SET quoted=99 WHERE order_id=${id}`,`UPDATE orders SET currency='USD' WHERE id=${id}`,`DELETE FROM audit_events`])expect(()=>execute(sql)).toThrow();expect(db(`SELECT amount FROM payments WHERE id=${r.body.id}`)[0].amount).toBe(100);
});
