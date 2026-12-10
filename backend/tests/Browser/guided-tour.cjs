const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const base='C:/Users/perms/Documents/Smguide/outputs/',js=fs.readFileSync(base+'shopsbox-short-intro-v3-sdk.js'),css=fs.readFileSync(base+'shopsbox-short-intro-v3-sdk.css'),fixture=JSON.parse(fs.readFileSync(base+'shopsbox-short-intro-v3-api-fixture.json'));
assert.equal(crypto.createHash('sha256').update(js).digest('hex'),'41de90e5b43234ce3edcbabd23219b691406a679082b01e3b390bef9f64f4412');assert.equal(crypto.createHash('sha256').update(css).digest('hex'),'b3d308a87aefbd751c6418207acb58c7f4fbd094af2391476b7d5dd9767c71a7');
const origin='https://shopsbox.ru',backend='http://127.0.0.1:18103',out=path.resolve(__dirname,'../../var/guided-tour');fs.mkdirSync(out,{recursive:true});
const f=JSON.parse(execFileSync('make',['backend-exec','COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml','BACKEND_COMMAND=php tests/Support/guided-launch-fixture.php ready'],{encoding:'utf8'}));
(async()=>{for(const ff of [false,true]){const browser=await(ff?firefox:chromium).launch({executablePath:ff?path.resolve(__dirname,'../../var/firefox-1495-qa/firefox/firefox.exe'):'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{for(const width of ff?[390]:[1440,390,320]){
 const c=await browser.newContext({viewport:{width,height:700}});let writes=0;const network=[];await c.routeWebSocket('**/*',socket=>socket.close());
 await c.route('**/*',async r=>{const u=new URL(r.request().url());if(u.origin===origin){const response=await r.fetch({url:backend+u.pathname+u.search,maxRedirects:0});return r.fulfill({response});}if(u.origin===backend)return r.continue();if(u.origin!=='https://sitewidget.ru')return r.abort();network.push(u.pathname+u.search);
  if(u.pathname==='/static/lib.js')return r.fulfill({contentType:'application/javascript',body:js});if(u.pathname==='/static/lib.css')return r.fulfill({contentType:'text/css',body:css});
  if(u.pathname==='/api/tooltip'||(u.pathname==='/api/onboardings'&&u.searchParams.get('id')==='25'))return r.fulfill({json:fixture.data});
  if(['/api/onboardings','/api/instructions','/api/hints'].includes(u.pathname))return r.fulfill({json:[]});
  if(r.request().method()==='GET'&&(u.pathname==='/api/configuration'||u.pathname.startsWith('/custom/')))return r.fulfill({response:await r.fetch()});
  if(r.request().method()!=='GET')writes++;
  return r.fulfill({json:{data:[],success:true}});
 });
 const token=(await(await c.request.get(backend+'/auth/login/csrf')).json()).token;await c.request.post(backend+'/auth/login',{form:{email:f.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});await c.addCookies((await c.cookies(backend)).map(cookie=>({...cookie,domain:'shopsbox.ru',secure:true})));
 const p=await c.newPage(),errors=[];p.on('pageerror',e=>errors.push(e.message));await p.goto(origin+'/owner');if(await p.locator('[data-cookie-accept]').isVisible())await p.locator('[data-cookie-accept]').click();await p.waitForFunction(()=>window.SiteWidget?.api?.capabilities?.beforeStep===true);
 await p.waitForTimeout(1000);await p.evaluate(()=>window.SiteWidget.api.getTooltipById(25,{trigger:'automatic'}));await p.getByRole('button',{name:'Начать',exact:true}).waitFor();await p.getByRole('button',{name:'Начать',exact:true}).click();
 for(const [index,step]of fixture.data[0].data[0].content.entries()){
  await p.locator('[data-sitewidget-onboarding-step]').filter({hasText:step.text}).waitFor();await p.waitForTimeout(300);
  const target=await p.locator(step.selector).boundingBox(),popup=await p.locator('[data-sitewidget-onboarding-step]').boundingBox();assert.ok(target&&popup);assert.ok(popup.x>=-1&&popup.y>=-1&&popup.x+popup.width<=width+1&&popup.y+popup.height<=701);assert.ok(target.y>=0&&target.y+target.height<=701);assert.ok(target.x+target.width<=popup.x||popup.x+popup.width<=target.x||target.y+target.height<=popup.y||popup.y+popup.height<=target.y,'popup must not overlap target');
  await p.screenshot({path:path.join(out,(ff?'firefox':'chrome')+'-'+width+'-'+index+'.png')});
  await p.getByRole('button',{name:index===2?'Завершить':'Далее',exact:true}).click();
 }
 assert.deepEqual(errors,[]);await c.close();console.log('PASS actual SDK25 invitation/manual steps and non-overlapping targets',ff?'Firefox':'Chrome',width,'provider writes intercepted',writes);
}}finally{await browser.close();}}})().catch(e=>{console.error(e);process.exitCode=1;});
