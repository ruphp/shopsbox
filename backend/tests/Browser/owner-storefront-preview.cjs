const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const root=path.resolve(__dirname,'../..'),out=path.join(root,'var/owner-storefront-preview');fs.mkdirSync(out,{recursive:true});
const compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml','exec','-T','backend','php'];
const php=args=>execFileSync('C:/Program Files/Docker/Docker/resources/bin/docker.exe',[...compose,...args],{encoding:'utf8'});
const origin='http://127.0.0.1:18102';
(async()=>{
 const ff=process.env.SHOPSBOX_BROWSER==='firefox',browser=await(ff?firefox:chromium).launch({executablePath:ff?path.join(root,'var/firefox-1495-qa/firefox/firefox.exe'):'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
 try{for(const width of ff?[390]:[1440,390,320]){
  const fixture=JSON.parse(php(['tests/Support/publication-hook-fixture.php']));php(['tests/Support/publication-design-state.php',fixture.store,'pending_review']);
  const c=await browser.newContext({viewport:{width,height:1000}}),anonymous=await browser.newContext();
  assert.equal((await anonymous.request.get(origin+'/s/'+fixture.slug)).status(),404);
  assert.equal((await anonymous.request.get(origin+'/s/'+fixture.slug+'/preview',{maxRedirects:0})).status(),302);
  const token=(await(await c.request.get(origin+'/auth/login/csrf')).json()).token;
  assert.equal((await c.request.post(origin+'/auth/login',{form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0})).status(),302);
  const oldLink=await c.request.get(origin+'/s/'+fixture.slug,{maxRedirects:0});assert.equal(oldLink.status(),303);assert.equal(oldLink.headers().location,'/s/'+fixture.slug+'/preview');
  assert.equal((await c.request.get(origin+'/s/foreign-store/preview')).status(),404);
  await c.route('**/*',r=>r.request().url().startsWith(origin+'/')?r.continue():r.abort());
  const p=await c.newPage(),errors=[];p.on('pageerror',e=>errors.push(e.message));
  const response=await p.goto(origin+'/owner/store/publication');assert.equal(response.status(),200);
  await p.getByText('Пока идёт проверка, витрина доступна только вам в кабинете и модератору.',{exact:true}).waitFor();
  const href=await p.getByRole('link',{name:'Посмотреть витрину',exact:true}).getAttribute('href');assert.equal(href,'/s/'+fixture.slug+'/preview');
  const preview=await p.goto(origin+href);assert.equal(preview.status(),200);assert.ok(preview.headers()['cache-control'].includes('no-store'));assert.ok(preview.headers()['x-robots-tag'].includes('noindex'));
  await p.getByText('Предпросмотр владельца',{exact:true}).waitFor();
  assert.equal(await p.locator('a[href$="/checkout"],a[href$="/cart"]').count(),0);
  assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
  await p.screenshot({path:path.join(out,(ff?'firefox':'chrome')+'-'+width+'.png'),fullPage:true});
  await p.goto(origin+href+'/products');await p.getByRole('heading',{name:'Товары',exact:true}).waitFor();
  const productLink=p.locator('a[href*="/preview/products/"]').first();assert.ok(await productLink.count(),'Published product visible in private catalog');await p.goto(origin+await productLink.getAttribute('href'));
  assert.ok(await p.getByRole('button',{name:'Заказ в режиме проверки недоступен',exact:true}).isDisabled());
  assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));assert.deepEqual(errors,[]);
  await c.unrouteAll({behavior:'wait'});await c.close();await anonymous.close();console.log('PASS private owner preview, anonymous404, foreign404, published catalog/product, ordering disabled',width,ff?'Firefox':'Chrome');
 }}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
