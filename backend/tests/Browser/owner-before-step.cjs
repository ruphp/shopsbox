const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const root=path.resolve(__dirname,'../..'),dir=process.argv[2],sha=process.argv[3],cssSha=process.argv[4],assets={};
for(const[name,hash]of[['lib.js',sha],['lib.css',cssSha]]){assets[name]=fs.readFileSync(path.join(dir,name));assert.equal(crypto.createHash('sha256').update(assets[name]).digest('hex'),hash);}
const fixture=JSON.parse(fs.readFileSync(process.env.SITEWIDGET_OVERVIEW_FIXTURE || path.join(dir,'existing5-navigation-v2.fixture.json'),'utf8'));
const compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml','exec','-T','backend','php'];
const generated=JSON.parse(execFileSync('C:/Program Files/Docker/Docker/resources/bin/docker.exe',[...compose,process.env.SHOPSBOX_OWNER_FIXTURE_SCRIPT||'tests/Support/checkout-fixture.php'],{encoding:'utf8'})),owner=generated.a||generated;
const origin='https://shopsbox.ru',backend='http://127.0.0.1:18102',provider='https://sitewidget.ru',out=path.join(root,'var/owner-before-step');fs.mkdirSync(out,{recursive:true});
(async()=>{
 const ff=process.env.SHOPSBOX_BROWSER==='firefox',browser=await(ff?firefox:chromium).launch({executablePath:ff?path.join(root,'var/firefox-1495-qa/firefox/firefox.exe'):'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
 try{for(const width of process.argv[5]?[Number(process.argv[5])]:ff?[390]:[1440,390,320]){
  const c=await browser.newContext({viewport:{width,height:700}}),errors=[],requests=[];
  await c.routeWebSocket('**',socket=>socket.close());
  await c.route('**/*',async route=>{const req=route.request(),u=new URL(req.url());
   if(u.origin===provider){requests.push(u);if(['/static/lib.js','/static/lib.css'].includes(u.pathname)){if(process.env.SHOPSBOX_LIVE_WIDGET==='1')return route.continue();return route.fulfill({contentType:u.pathname.endsWith('.js')?'application/javascript':'text/css',body:assets[path.basename(u.pathname)]});}if(u.pathname.startsWith('/custom/'))return process.env.SHOPSBOX_LIVE_WIDGET==='1'?route.continue():route.fulfill({contentType:'text/css',body:''});let body=[];
    if(u.pathname==='/api/configuration')body={domain:['shopsbox.ru'],modules:['onboarding'],position:'right',run:true,theme:'dark',type_tickets:0,text_contacts:''};
    if(u.pathname==='/api/tooltip'&&u.searchParams.get('id')==='5')body=fixture;
    if(u.pathname==='/api/onboarding_log')body={ok:true};
    return route.fulfill({contentType:'application/json',headers:{'Access-Control-Allow-Origin':'*'},body:JSON.stringify(body)});
   }
   if(u.origin===origin){if(u.pathname==='/owner/overview-intro/claim')return route.fulfill({contentType:'application/json',body:'{"claimed":false}'});const response=await route.fetch({url:backend+u.pathname+u.search,headers:await req.allHeaders(),maxRedirects:0});return route.fulfill({response});}
   return route.abort();
  });
  const token=(await(await c.request.get(backend+'/auth/login/csrf')).json()).token;await c.request.post(backend+'/auth/login',{form:{email:owner.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});await c.addCookies((await c.cookies(backend)).map(v=>({...v,domain:'shopsbox.ru',secure:true})));
  const p=await c.newPage();p.on('pageerror',e=>errors.push(e.message));await p.goto(origin+'/owner');const cookie=p.locator('[data-cookie-accept]');if(await cookie.isVisible())await cookie.click();
  await p.waitForFunction(()=>window.SiteWidget?.api?.capabilities?.beforeStep===true);if(process.env.SHOPSBOX_LIVE_WIDGET==='1'){for(const[name,hash]of[['lib.js',sha],['lib.css',cssSha]]){const response=await c.request.get(provider+'/static/'+name);assert.equal(response.status(),200);assert.equal(crypto.createHash('sha256').update(await response.body()).digest('hex'),hash);}}await p.evaluate(()=>window.SiteWidget.api.getTooltipById(5));
  for(const step of fixture[0].data[0].content){
   const popup=p.locator('[data-sitewidget-onboarding-step="'+step.id+'"]');await popup.waitFor({state:'visible'});
   const target=p.locator(step.selector);assert.ok(await target.isVisible());
   assert.equal(await p.locator('[data-owner-shell]').evaluate(n=>n.classList.contains('is-menu-open')),width<1000&&[18,19,20].includes(step.id));
   const a=await popup.boundingBox(),b=await target.boundingBox();assert.ok(a&&b&&a.y>=0&&a.y+a.height<=700,'Whole guide card fits');
   await p.screenshot({path:path.join(out,(ff?'firefox':'chrome')+'-'+width+'-'+step.id+'.png')});
   assert.ok(a.y+a.height<=b.y||a.y>=b.y+b.height||a.x+a.width<=b.x||a.x>=b.x+b.width,'Card overlaps target '+JSON.stringify({step:step.id,a,b}));
   const next=popup.getByRole('button').filter({hasText:/Далее|Завершить|Готово/}).first();await next.click();
  }
  await p.waitForTimeout(300);assert.equal(await p.locator('[data-sitewidget-onboarding-step]').count(),0);assert.ok(requests.some(u=>u.pathname==='/api/tooltip'&&u.searchParams.get('onboarding_lifecycle')==='before-step-v1'),'Ordinary SDK advertises lifecycle capability');assert.deepEqual(errors,[]);
  await c.unrouteAll({behavior:'wait'});await c.close();console.log('PASS actual host seven-step existing tour5 with ordinary verified SDK/native drawer,700pxheight',width,ff?'Firefox':'Chrome');
 }}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
