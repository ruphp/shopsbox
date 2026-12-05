const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),crypto=require('node:crypto'),{execFileSync}=require('node:child_process');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='https://shopsbox.ru',backend='http://127.0.0.1:18102',provider='https://sitewidget.ru',docker='C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const {fixture}=JSON.parse(execFileSync(docker,[...compose,'exec','-T','backend','php','tests/Support/owner-help-fixture.php'],{encoding:'utf8'}));
const output=path.resolve(__dirname,'../../var/standard-sitewidget-qa');fs.mkdirSync(output,{recursive:true});
let debugPage;
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
 const network=[],violations=[],errors=[],hashes=new Set();let supportWrites=0;
 try{
  const context=await browser.newContext({viewport:{width:1440,height:1000}});
  await context.route('**/*',async route=>{
   const req=route.request(),url=new URL(req.url());
   if(url.origin===provider){
    network.push({path:url.pathname,method:req.method()});
    if(url.pathname.startsWith('/api/support/')&&req.method()!=='GET'){supportWrites++;return route.abort();}
    if(url.pathname==='/widget.js'||url.pathname.startsWith('/api/help/'))throw new Error('Separate help runtime is not allowed');
    return route.continue();
   }
   if(url.origin===origin){
    if(url.pathname.startsWith('/owner/help/'))throw new Error('Standard SDK must not use the private help runtime');
    const response=await route.fetch({url:backend+url.pathname+url.search,headers:{...req.headers(),cookie:req.headers().cookie||''},maxRedirects:0});
    const headers={...response.headers()};if(headers.location?.startsWith(backend))headers.location=headers.location.replace(backend,origin);
    return route.fulfill({response,headers});
   }
   if(url.origin===backend)return route.continue();
   return route.abort();
  });
  const page=await context.newPage();debugPage=page;page.on('pageerror',e=>errors.push(e.message));
  page.on('console',msg=>{if(msg.type()==='error'&&/Content Security Policy|Refused to (?:load|connect|apply)/i.test(msg.text()))violations.push(msg.text());});
  page.on('response',async response=>{if(response.url()===provider+'/static/lib.js'&&response.status()===200)hashes.add(crypto.createHash('sha256').update(await response.body()).digest('hex'));if(response.url().startsWith(provider+'/api/tooltip?'))fs.writeFileSync(path.join(output,'tooltip-response.json'),await response.text());});
  await page.goto(backend+'/auth/login');if(await page.locator('[data-cookie-accept]').isVisible())await page.locator('[data-cookie-accept]').click();
  await page.locator('[name=email]').fill(fixture.a.email);await page.locator('[name=password]').fill('Workflow-local-2026!');await page.getByRole('button',{name:'Войти',exact:true}).click();await page.waitForURL(backend+'/owner');
  await context.addCookies((await context.cookies(backend)).map(cookie=>({...cookie,domain:'shopsbox.ru',secure:true})));
  let checked=0;
  for(const width of[1440,390,320])for(const route of['/owner','/owner/products','/owner/store/settings','/owner/store/appearance','/service','/owner/store/delivery/apiship']){
   await page.setViewportSize({width,height:1000});const response=await page.goto(origin+route,{waitUntil:'load'});assert.equal(response.status(),200,route);console.log('Checking standard SiteWidget',width,route);
   await page.locator('#smartius-widget [data-draggable]').waitFor({state:'visible'});
   assert.equal(await page.locator('#smartius-widget').count(),1);assert.equal(await page.locator('[data-sitewidget-help-root],[data-sitewidget-embed]').count(),0);
   const config=await page.evaluate(()=>({key:window.SiteWidget.publicKey,user:window.SiteWidget._user,methods:['open','openSupport','close','getTooltipById'].filter(name=>typeof window.SiteWidget.api[name]==='function')}));
   assert.equal(config.key,14);assert.deepEqual(config.user,{id:null,role:null,name:null,email:null});assert.deepEqual(config.methods,['open','openSupport','close','getTooltipById']);
   await page.locator('[data-owner-help-open]:visible').first().click();
   const composer=page.locator('#smartius-widget').getByPlaceholder('Коротко опишите проблему или вопрос.');await composer.waitFor({state:'visible'});
   assert.equal(await page.locator('#smartius-widget').getByRole('button',{name:'Начать диалог',exact:true}).isDisabled(),true);
   assert.ok(!(await page.locator('#smartius-widget').evaluate(node=>node.shadowRoot.textContent)).includes('История связана с вашей учётной записью'));
   await page.waitForTimeout(400);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   if(route==='/owner')await page.screenshot({path:path.join(output,'standard-support-'+width+'.png')});
   await page.evaluate(()=>window.SiteWidget.api.close());
   if(route==='/owner'&&width===1440){
    await page.getByRole('button',{name:'Обзор кабинета',exact:true}).click();
    await page.locator('[data-sitewidget-onboarding-step]').waitFor({state:'visible'});
    assert.ok(!(await page.locator('#smartius-widget').evaluate(node=>node.shadowRoot.textContent)).includes('История связана с вашей учётной записью'));
    await page.screenshot({path:path.join(output,'standard-tour.png')});
   }
   if(route==='/owner/store/appearance'){
    await page.waitForFunction(()=>document.querySelector('[data-appearance-frame]')?.contentDocument?.querySelector('.storefront-header'));
    assert.equal(await page.locator('[data-appearance-frame]').evaluate(node=>node.contentDocument.querySelectorAll('#smartius-widget,script[src*="sitewidget"]').length),0);
   }
   checked++;
  }
  const ws=await page.evaluate(()=>new Promise(resolve=>{const socket=new WebSocket(window.SiteWidget.supportWsUrl),timer=setTimeout(()=>{socket.close();resolve('timeout');},8000);socket.onopen=()=>{clearTimeout(timer);socket.close();resolve('open');};socket.onerror=()=>{clearTimeout(timer);resolve('error');};}));
  assert.equal(ws,'open','Existing public WebSocket URL must connect without sending a chat message');
  assert.equal(supportWrites,0);assert.deepEqual(violations,[]);assert.deepEqual(errors,[]);
  assert.deepEqual([...hashes],['2988ebff7373b985c4388091ea7cbe7c9698b7b48e8c666cf20680539e236a7f']);
  for(const expected of['/static/lib.js','/static/lib.css','/custom/custom_14.css','/api/configuration','/api/support/state'])assert.ok(network.some(r=>r.path===expected),expected);
  fs.writeFileSync(path.join(output,'result.json'),JSON.stringify({checked,widths:[1440,390,320],publicSDK:true,supportForm:true,standardTour:true,ws,supportMessagesSent:0,violations,errors,network},null,2));
  console.log('PASS standard public SDK/support form/normal tour on18 owner views, WebSocket handshake, exact CSP, no help-only runtime and no support submissions');
 }catch(error){if(debugPage){await debugPage.screenshot({path:path.join(output,'failure.png')});fs.writeFileSync(path.join(output,'failure.txt'),await debugPage.locator('#smartius-widget').evaluate(node=>node.shadowRoot.innerHTML).catch(()=> 'No standard root'));fs.writeFileSync(path.join(output,'failure-report.json'),JSON.stringify({url:debugPage.url(),errors,violations,network},null,2));}throw error;}finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
