import { defineConfig } from '@playwright/test';
const port=process.env.CQMS_E2E_PORT||'8097';
export default defineConfig({
  testDir:'./tests/e2e', timeout:60000, expect:{timeout:10000}, fullyParallel:false, workers:1,
  reporter:[['list'],['html',{open:'never'}],['json',{outputFile:'test-results/results.json'}]],
  use:{baseURL:`http://127.0.0.1:${port}`,headless:process.env.CQMS_HEADED!=='1',launchOptions:process.env.CQMS_HEADED==='1'?{args:['--ozone-platform=x11']}:{},viewport:{width:1440,height:1000},trace:'retain-on-failure',screenshot:'only-on-failure',video:'retain-on-failure'},
  webServer:{command:'bash scripts/e2e-server.sh',url:`http://127.0.0.1:${port}/admin/login`,reuseExistingServer:false,timeout:60000},
});
