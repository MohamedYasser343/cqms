import { expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import {rmSync,writeFileSync,existsSync} from 'node:fs';
export const db=(sql)=>JSON.parse(execFileSync('python3',['-c',`import sqlite3,json,sys\nc=sqlite3.connect('storage/cqms-e2e.sqlite');c.row_factory=sqlite3.Row\nprint(json.dumps([dict(r) for r in c.execute(sys.argv[1]).fetchall()]))`,sql],{encoding:'utf8'}));
export async function login(page,role='admin',locale='en'){
  await page.goto('/language/'+locale);
  await page.goto('/admin/login');
  await page.getByLabel(locale==='ar'?'البريد الإلكتروني':'Email address').fill(`${role}@cqms.test`);
  await page.locator('input[type="password"]').fill('CQMS-testing-only-2026!');
  await page.getByRole('button',{name:locale==='ar'?'تسجيل الدخول':'Sign in',exact:true}).click();
  await expect(page).toHaveURL(/\/admin\/dashboard/,{timeout:30000});
}
export async function openLoggedSale(page,kind) {
 await expect(page).toHaveURL(/\/admin\/dashboard$/);
 const row=page.locator(`.cq-saved-sale[data-sale-kind="${kind}"]`);await expect(row).toHaveCount(1);await row.getByRole('link').click();
}
// Expand optional sections for business regressions while using native form controls.
function visibleLocator(locator) {
 return new Proxy(locator,{get(target,key){
  if(['fill','selectOption','check','click'].includes(key))return async(...args)=>{
   if(key==='selectOption'&&await target.evaluate(element=>Boolean(element.closest('[data-entry-workspace]')&&element.closest('[data-line], [data-stock-line]')?.hidden))){
    const value=String(typeof args[0]==='object'?(args[0].value??args[0]):args[0]);
    const name=await target.evaluate((element,value)=>Array.from(element.options).find(option=>option.value===value)?.dataset.name,value);
    const entry=target.locator('xpath=ancestor::form');
    if(name){await entry.locator('[data-catalog-search]').fill(name);await entry.locator(`[data-catalog-item="${value}"]`).click();}
   }
   if(await target.evaluate(element=>element.tagName!=='SUMMARY')){
    const details=target.locator('xpath=ancestor::details');
    for(let i=0;i<await details.count();i++){const container=details.nth(i);if(await container.getAttribute('open')===null)await container.locator(':scope > summary').click();}
   }
   return target[key](...args);
  };
  const value=target[key];
  if(typeof value!=='function')return value;
  return (...args)=>{if(key==='getByRole')args[1]={...args[1],includeHidden:true};const result=value.apply(target,args);return result&&typeof result.locator==='function'&&typeof result.evaluate==='function'?visibleLocator(result):result;};
 }});
}
export const form=(page,action,id)=>visibleLocator(page.locator(`form[action$="/actions/${action}${id?'/'+id:''}"]`));
export async function save(f,label){
 await f.getByRole('button',{name:label,exact:true,includeHidden:true}).click();
 const confirmation=f.locator('[data-review-confirm]');
 if(await confirmation.isVisible())await confirmation.click();
}
export async function post(page,action,id,data={}){
  return page.evaluate(async({action,id,data})=>{
    const csrf=document.querySelector('meta[name="csrf-token"]')?.content||document.querySelector('input[name="_token"]')?.value;
    const response=await fetch(`/actions/${action}${id?'/'+id:''}`,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(data)});
    return {status:response.status,body:await response.json().catch(()=>({}))};
  },{action,id,data});
}
export async function newOrder(page,{policy='deposit',services=['1','2'],employee='5',deposit=30000,customer='1'}={}){
  // Legacy policy fixture: draft/issue APIs remain supported for deposit regressions.
  // The primary one-save service-order UI is covered by daily-workflow.spec.js.
  await page.goto('/admin/orders');
  const draft=await post(page,'draft',null,{customer_id:customer,lines:services.map(service=>({service_id:service,employee_id:employee}))});
  expect(draft.status).toBe(200);
  const id=draft.body.id;
  await page.goto('/admin/orders?order='+id);
  const issue=form(page,'issue',id);await issue.getByLabel('Order payment policy').selectOption(policy);if(policy==='deposit')await issue.getByLabel('Deposit amount or percentage',{exact:true}).fill((deposit/100).toFixed(2));await save(issue,'Issue order');await expect(page.locator('.cq-notice')).toContainText('Saved successfully');
  return id;
}

export function reset(){
  if(existsSync('bootstrap/cache/config.php'))throw new Error('E2E requires an uncached checkout; refusing to reuse production configuration.');
  const env={...process.env,APP_ENV:'testing',APP_DEBUG:'false',DB_URL:'',DB_CONNECTION:'sqlite',DB_DATABASE:process.cwd()+'/storage/cqms-e2e.sqlite',CACHE_STORE:'array',SESSION_DRIVER:'file'};
  for(const suffix of ['', '-wal', '-shm']) rmSync(env.DB_DATABASE+suffix,{force:true});
  writeFileSync(env.DB_DATABASE,'');
  execFileSync('php',['artisan','migrate','--force','--no-interaction'],{env,stdio:'pipe'});
  execFileSync('php',['artisan','cqms:test-seed'],{env,stdio:'pipe'});
}
export function execute(sql){return execFileSync('python3',['-c',"import sqlite3,sys\nc=sqlite3.connect('storage/cqms-e2e.sqlite');c.execute('PRAGMA foreign_keys=ON');c.executescript(sys.argv[1]);c.commit()",sql],{encoding:'utf8',stdio:['pipe','pipe','pipe']});}
export async function race(payloads){
 const {spawn}=await import('node:child_process');const at=Date.now()/1000+1;
 return Promise.all(payloads.map(p=>new Promise((resolve,reject)=>{const child=spawn('php',['scripts/race-worker.php',JSON.stringify({...p,at})],{env:{...process.env,APP_ENV:'testing',DB_URL:'',DB_CONNECTION:'sqlite',DB_DATABASE:process.cwd()+'/storage/cqms-e2e.sqlite',CACHE_STORE:'array'}});let out='';let err='';child.stdout.on('data',x=>out+=x);child.stderr.on('data',x=>err+=x);child.on('close',code=>{try{resolve(JSON.parse(out))}catch(e){reject(new Error(out+err))}});})))
}
