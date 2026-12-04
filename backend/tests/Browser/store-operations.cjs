const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process');
const {execFile}=require('node:child_process');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const docker='C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture=JSON.parse(execFileSync(docker,[...compose,'exec','-T','backend','php','tests/Support/inventory-check.php'],{encoding:'utf8'})).fixture;
const origin='http://127.0.0.1:18102';
async function run(){
 const worker=()=>new Promise((resolve,reject)=>execFile(docker,[...compose,'exec','-T','backend','php','tests/Support/inventory-race-worker.php',Buffer.from(JSON.stringify(fixture.a)).toString('base64')],{encoding:'utf8'},(e,out)=>e?reject(e):resolve(JSON.parse(out))));
 const race=await Promise.all([worker(),worker()]);assert.deepEqual(race.map(r=>r.status).sort(),['created','insufficient']);
 const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
 try{
  const ctx=await browser.newContext({viewport:{width:1440,height:1000}});await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
  const p=await ctx.newPage();const errors=[];p.on('pageerror',e=>errors.push(e.message));
  await p.goto(origin+'/auth/login');if(await p.locator('[data-cookie-accept]').isVisible())await p.locator('[data-cookie-accept]').click();
  await p.locator('[name=email]').fill(fixture.a.email);await p.locator('[name=password]').fill('Workflow-local-2026!');await p.getByRole('button',{name:'Войти',exact:true}).click();await p.waitForURL('**/owner');
  assert.equal((await p.goto(origin+'/owner/inventory')).status(),200);assert.match(await p.locator('#balances').innerText(),/Тестовый товар/);
  const token=await p.locator('#balances [name=_token]').first().inputValue();
  assert.equal((await ctx.request.post(origin+'/owner/inventory',{form:{_token:'bad',action:'directory',kind:'warehouse',name:'bad'}})).status(),403);
  await ctx.request.post(origin+'/owner/inventory',{form:{_token:token,action:'tracking',product:fixture.b.product,variant:fixture.b.variant,tracked:'1'},maxRedirects:0});
  await p.goto(origin+'/owner/inventory');assert.match(await p.locator('[role=alert]').innerText(),/не найден/);
  const out=path.resolve(__dirname,'../../var/store-operations-qa');fs.mkdirSync(out,{recursive:true});
  for(const width of [1440,390,320]){await p.setViewportSize({width,height:1000});assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await p.screenshot({path:path.join(out,'inventory-'+width+'.png'),fullPage:true});}
  await p.goto(origin+'/owner/buyers');await p.locator('[name=account_enabled]').check();await p.locator('[name=guest_allowed]').uncheck();await p.getByRole('button',{name:'Сохранить',exact:true}).click();await p.waitForURL('**/owner/buyers');
  const buyerCtx=await browser.newContext({viewport:{width:390,height:950}});await buyerCtx.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
  const b=await buyerCtx.newPage();const shop='/s/'+fixture.a.slug;
  await b.goto(origin+shop+'/products/test-product');if(await b.locator('[data-cookie-accept]').isVisible())await b.locator('[data-cookie-accept]').click();const addToken=await b.locator('.add-to-cart [name=_token]').inputValue();
  await buyerCtx.request.post(origin+shop+'/cart/add',{form:{_token:addToken,product_id:fixture.a.product,variant_id:fixture.a.variant,quantity:'1'}});
  await b.goto(origin+shop+'/cart');await b.locator('[name=customer_name]').fill('Гостевой покупатель');await b.locator('[name=customer_email]').fill('guest@example.test');await b.locator('[name=customer_phone]').fill('+79990000000');await b.locator('[name=delivery_method]').selectOption('pickup');
  await b.getByRole('button',{name:'Оформить заказ',exact:true}).click();await b.waitForURL('**/checkout');assert.match(await b.locator('.checkout-panel [role=alert]').innerText(),/нужно войти/);
  assert.equal((await b.goto(origin+shop+'/account')).status(),200);
  assert.equal((await buyerCtx.request.post(origin+'/s/'+fixture.a.slug+'/account',{form:{_token:'bad',action:'request',email:'buyer@example.test'}})).status(),403);
  const verifiedEmail='buyer-'+Date.now()+'@example.test';await b.locator('[name=email]').fill(verifiedEmail);await b.getByRole('button',{name:'Получить код',exact:true}).click();await b.waitForURL('**/account');
  const code=(await b.locator('[data-buyer-dev-code]').innerText()).match(/[0-9]{6}/)[0];await b.locator('[name=code]').fill(code);await b.getByRole('button',{name:'Войти',exact:true}).click();await b.waitForURL('**/account');
  await b.locator('[name=name]').fill('Тестовый покупатель');await b.locator('[name=address]').fill('Тестовый адрес');await b.getByRole('button',{name:'Сохранить',exact:true}).click();await b.waitForURL('**/account');assert.equal(await b.locator('[name=address]').inputValue(),'Тестовый адрес');
  await b.goto(origin+shop+'/cart');assert.equal(await b.locator('[name=customer_email]').inputValue(),verifiedEmail);await b.locator('[name=customer_email]').fill('forged@example.test');await b.locator('[name=customer_phone]').fill('+79990000000');await b.locator('[name=delivery_method]').selectOption('pickup');await b.getByRole('button',{name:'Оформить заказ',exact:true}).click();await b.waitForURL('**/orders/*');
  await b.goto(origin+shop+'/account');assert.equal(await b.locator('tbody tr').count(),1);assert.match(await b.locator('tbody').innerText(),/SB-/);
  assert.equal((await buyerCtx.request.get(origin+'/s/'+fixture.b.slug+'/account')).status(),404);
  await b.screenshot({path:path.join(out,'buyer-account-390.png'),fullPage:true});assert.ok(await b.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
  await b.getByRole('button',{name:'Выйти',exact:true}).click();await b.waitForURL('**/account');assert.equal(await b.locator('[name=address]').count(),0);
  assert.deepEqual(errors,[]);console.log('PASS inventory UI/CSRF/store isolation/320-1440px, buyer settings, email login, profile and logout/store isolation');
 }finally{await browser.close();}
}
run().catch(e=>{console.error(e);process.exitCode=1;});
