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
  await expect(page).toHaveURL(/\/admin\/dashboard/);
}
export const form=(page,action,id)=>page.locator(`form[action$="/actions/${action}${id?'/'+id:''}"]`);
export async function save(f,label){await f.getByRole('button',{name:label,exact:true}).click();}
export async function post(page,action,id,data={}){
  return page.evaluate(async({action,id,data})=>{
    const csrf=document.querySelector('meta[name="csrf-token"]')?.content||document.querySelector('input[name="_token"]')?.value;
    const response=await fetch(`/actions/${action}${id?'/'+id:''}`,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(data)});
    return {status:response.status,body:await response.json().catch(()=>({}))};
  },{action,id,data});
}
export async function newOrder(page,{policy='deposit',services=['1','2'],employee='5',deposit=30000,customer='1'}={}){
  await page.goto('/admin/orders');
  const f=form(page,'draft');await f.getByLabel('Customer',{exact:true}).selectOption(customer);
  for(let i=0;i<services.length;i++){if(i>0)await f.getByRole('button',{name:'Add another service'}).click();await f.getByLabel('Service',{exact:true}).nth(i).selectOption(services[i]);await f.getByLabel('Assign employee',{exact:true}).nth(i).selectOption(employee);}
  await save(f,'Create draft');await expect(page).toHaveURL(/order=\d+/);
  const id=Number(new URL(page.url()).searchParams.get('order'));
  const issue=form(page,'issue',id);await issue.getByLabel('Order payment policy').selectOption(policy);await issue.getByLabel('Deposit amount or percentage',{exact:true}).fill((deposit/100).toFixed(2));await save(issue,'Issue order');await expect(page.locator('.cq-notice')).toContainText('Saved successfully');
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
