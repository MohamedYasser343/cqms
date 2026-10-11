import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {writeFileSync} from 'node:fs';
import {randomUUID} from 'node:crypto';
import {login,db,post,reset} from './helpers.js';
test.beforeEach(()=>reset());
test('AT-45 actual-host headed five-user load at 10000 orders 30000 lines 20000 payments',async({browser})=>{
 test.setTimeout(120000);execFileSync('python3',['scripts/load-fixtures.py','storage/cqms-e2e.sqlite']);const roles=['admin','manager','cashier','cashier2','reviewer'];const contexts=await Promise.all(roles.map(()=>browser.newContext()));const pages=await Promise.all(contexts.map(c=>c.newPage()));await Promise.all(pages.map((page,i)=>login(page,roles[i],'ar')));
 const samples=await Promise.all(pages.map(async(page,i)=>{const route=roles[i]==='reviewer'?'/admin/reports':'/admin/orders';const start=performance.now();const response=await page.goto(route);await expect(page.locator('.cq-shell')).toBeVisible();return {role:roles[i],route,milliseconds:Math.round(performance.now()-start),status:response.status()};}));
 const id=db("SELECT id FROM orders WHERE reference='LOAD-09999'")[0].id;await pages[0].goto('/admin/orders?order='+id);const start=performance.now();const paid=await post(pages[0],'payment',id,{amount:100,method_id:2,external_reference:'ACTUAL-LOAD-MUTATION',request_key:randomUUID()});expect(paid.status).toBe(200);samples.push({role:'admin',route:'payment posting',milliseconds:Math.round(performance.now()-start),status:paid.status});expect(db(`SELECT SUM(a.amount) n FROM payment_allocations a JOIN payments p ON p.id=a.payment_id WHERE p.order_id=${id}`)[0].n).toBe(300);expect((await post(pages[0],'close-order',id)).status).toBe(200);
 const enforceTarget=process.env.CQMS_CAPACITY_ENFORCE_TARGET!=='0';const exceeded=samples.filter(s=>s.milliseconds>2000);
 writeFileSync('test-results/host-capacity.json',JSON.stringify({date:new Date().toISOString().slice(0,10),dataset:{orders:10000,lines:30000,payments:20000},browserUsers:5,server:'PHP development server, 5 workers, opcode cache, SQLite WAL',host:process.env.CI?'GitHub hosted runner':'local validation host',targetMilliseconds:2000,targetEnforced:enforceTarget,targetAchieved:exceeded.length===0,samples},null,2));
 for(const result of samples){expect(result.status).toBe(200);if(enforceTarget)expect(result.milliseconds,JSON.stringify(result)).toBeLessThanOrEqual(2000);}
 if(exceeded.length&&!enforceTarget)console.warn('AT-45 provisional 2-second target exceeded on this non-deployment host: '+JSON.stringify(exceeded));
 await Promise.all(contexts.map(c=>c.close()));
});
