const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const root=path.resolve(__dirname,'../..'),compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml','exec','-T','backend','php'];
const fixture=JSON.parse(execFileSync('C:/Program Files/Docker/Docker/resources/bin/docker.exe',[...compose,'tests/Support/checkout-fixture.php'],{encoding:'utf8'})).a,origin='http://127.0.0.1:18102';
(async()=>{
 const ff=process.env.SHOPSBOX_BROWSER==='firefox',browser=await(ff?firefox:chromium).launch({executablePath:ff?path.join(root,'var/firefox-1495-qa/firefox/firefox.exe'):'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
 try{for(const width of ff?[390]:[1440,390,320]){
  const c=await browser.newContext({viewport:{width,height:700}});await c.route('**/*',r=>r.request().url().startsWith(origin+'/')?r.continue():r.abort());
  const token=(await(await c.request.get(origin+'/auth/login/csrf')).json()).token;await c.request.post(origin+'/auth/login',{form:{email:fixture.email,password:'Workflow-local-2026!',_token:token}});
  const p=await c.newPage();await p.goto(origin+'/owner');const errors=[];p.on('pageerror',e=>errors.push(e.message));
  await p.waitForFunction(()=>Boolean(window.ShopsBoxOwnerNavigation));
  await p.evaluate(()=>{window.__hookCalls=0;window.SiteWidget.api={capabilities:{beforeStep:true},on:(name,handler)=>{if(name==='beforeStep'){window.__beforeStep=handler;window.__hookCalls++;}},getTooltipById:()=>{}};document.dispatchEvent(new Event('smartiusready'));document.dispatchEvent(new Event('smartiusready'));});
  assert.equal(await p.evaluate(()=>window.__hookCalls),1);
  for(const [group,title]of[['sales','Продажи'],['storefront','Витрина'],['settings','Настройки']]){
   const selector='[data-help="owner.nav.'+group+'"]';const target=p.locator(selector);assert.equal(await target.count(),1);assert.equal(await target.locator('h2').innerText(),title);assert.ok(await target.locator('a').count()>=4);
   assert.equal(await p.evaluate(async selector=>window.__beforeStep({tourId:5,selector,signal:new AbortController().signal}),selector),true);
   assert.equal(await p.locator('[data-owner-shell]').evaluate(n=>n.classList.contains('is-menu-open')),width<1000);
   const box=await target.boundingBox();assert.ok(box&&box.width>0&&box.y>=0&&box.y+box.height<=700);
  }
  assert.equal(await p.evaluate(async()=>{const controller=new AbortController();controller.abort();return window.__beforeStep({tourId:5,selector:'[data-help="overview.heading"]',signal:controller.signal});}),false);
  assert.equal(await p.evaluate(async()=>window.__beforeStep({tourId:6,selector:'[data-help="overview.heading"]',signal:new AbortController().signal})),undefined);
  assert.equal(await p.evaluate(async()=>window.__beforeStep({tourId:5,selector:'[data-help="overview.heading"]',signal:new AbortController().signal})),true);
  assert.equal(await p.locator('[data-owner-shell]').evaluate(n=>n.classList.contains('is-menu-open')),false);assert.deepEqual(errors,[]);
  await c.unrouteAll({behavior:'wait'});await c.close();console.log('PASS native group anchors, headings+links, mobile reveal/close, abort and foreign tour unchanged',width,ff?'Firefox':'Chrome');
 }}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
