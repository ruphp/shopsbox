const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='http://127.0.0.1:18102',docker='C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture=JSON.parse(execFileSync(docker,[...compose,'exec','-T','backend','php','tests/Support/checkout-fixture.php'],{encoding:'utf8'}));
const out=path.resolve(__dirname,'../../var/password-login-recovery-qa');fs.mkdirSync(out,{recursive:true});
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
 const context=await browser.newContext();await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
 const page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));
 const load=async()=>{const r=await page.goto(origin+'/auth/login');assert.match(r.headers()['cache-control'],/no-store/);if(await page.locator('[data-cookie-accept]').isVisible())await page.locator('[data-cookie-accept]').click();await page.locator('[name=email]').fill(fixture.a.email);await page.locator('[name=password]').fill('Workflow-local-2026!');};
 await load();await context.clearCookies();
 let posts=0,refreshes=0;page.on('request',r=>{if(r.url()===origin+'/auth/login'&&r.method()==='POST')posts++;if(r.url()===origin+'/auth/login/csrf')refreshes++;});
 await page.locator('form[data-password-login]').evaluate(form=>{form.requestSubmit();form.requestSubmit();});await page.waitForURL(origin+'/owner');
 assert.equal(posts,1);assert.equal(refreshes,1,'Expired-session login refreshes once and submits once');
 await context.clearCookies();await load();
 const originalPosts=posts;await page.route(origin+'/auth/login/csrf',route=>route.fulfill({status:503,contentType:'application/json',body:'{}'}));
 await page.getByRole('button',{name:'Войти',exact:true}).click();await page.locator('[data-login-error]').waitFor({state:'visible'});
 assert.equal(posts,originalPosts,'Refresh failure must not submit credentials');assert.equal(await page.locator('[name=password]').inputValue(),'Workflow-local-2026!');assert.equal(await page.getByRole('button',{name:'Войти',exact:true}).isEnabled(),true);
 for(const width of[320,390,1440]){await page.setViewportSize({width,height:1000});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:path.join(out,'retry-'+width+'.png')});}
 await page.unroute(origin+'/auth/login/csrf');await page.getByRole('button',{name:'Войти',exact:true}).click();await page.waitForURL(origin+'/owner');
 const direct=await browser.newContext();const invalid=await direct.request.post(origin+'/auth/login',{form:{email:fixture.a.email,password:'Workflow-local-2026!',_token:'invalid'}});
 assert.equal(invalid.status(),422);assert.match(await invalid.text(),/Форма входа устарела/);assert.equal((await direct.request.get(origin+'/owner',{maxRedirects:0})).status(),302);
 const tokenResponse=await direct.request.get(origin+'/auth/login/csrf');assert.match(tokenResponse.headers()['cache-control'],/no-store/);assert.equal(tokenResponse.headers()['access-control-allow-origin'],undefined);assert.deepEqual(Object.keys(await tokenResponse.json()),['token']);
 const nojs=await browser.newContext({javaScriptEnabled:false}),raw=await nojs.newPage();await raw.goto(origin+'/auth/login');await raw.locator('[name=email]').fill(fixture.b.email);await raw.locator('[name=password]').fill('Workflow-local-2026!');await nojs.clearCookies();
 const failure=raw.waitForResponse(r=>r.url()===origin+'/auth/login'&&r.request().method()==='POST');await raw.getByRole('button',{name:'Войти',exact:true}).click();assert.equal((await failure).status(),422);assert.equal(await raw.locator('[name=email]').inputValue(),fixture.b.email);assert.equal(await raw.locator('[name=password]').inputValue(),'');
 await raw.locator('[name=password]').fill('Workflow-local-2026!');await raw.getByRole('button',{name:'Войти',exact:true}).click();await raw.waitForURL(origin+'/owner');
 assert.deepEqual(errors,[]);console.log('PASS expired session first-submit recovery, duplicate-submit guard, refresh failure/retry, invalid CSRF denied, no-JS recovery, private token responses and320/390/1440px');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
