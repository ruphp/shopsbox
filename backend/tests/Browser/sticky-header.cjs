const assert=require('node:assert/strict'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='http://127.0.0.1:18102',compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
async function ready(p){await p.waitForFunction(()=>{const f=document.querySelector('[data-appearance-frame]');return f?.contentDocument?.readyState==='complete'&&f.classList.contains('is-ready');});}
async function scrolled(header,sticky){await header.evaluate(el=>window.scrollTo(0,0));await header.evaluate(el=>window.scrollTo(0,300));await header.page().waitForTimeout(100);const state=await header.evaluate(el=>({top:el.getBoundingClientRect().top,position:getComputedStyle(el).position,scroll:scrollY}));assert.ok(state.scroll>50,JSON.stringify(state));assert.equal(state.position,sticky?'sticky':'static');assert.ok(sticky?Math.abs(state.top)<1:state.top< -50,JSON.stringify(state));}
(async()=>{for(const engine of ['chrome','firefox']){const b=await(engine==='chrome'?chromium:firefox).launch({headless:true,executablePath:engine==='chrome'?'C:/Program Files/Google/Chrome/Application/chrome.exe':path.resolve(__dirname,'../../var/firefox-1495-qa/firefox/firefox.exe')});try{for(const width of [1440,390]){
const a=JSON.parse(execFileSync('C:/Program Files/Docker/Docker/resources/bin/docker.exe',[...compose,'exec','-T','backend','php','tests/Support/appearance-preview-fixture.php'],{encoding:'utf8'})).a,c=await b.newContext({baseURL:origin,viewport:{width,height:600}});await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());await c.addInitScript(id=>localStorage.setItem('shopsbox-appearance-autosave:'+id,'off'),a.store);const token=(await(await c.request.get('/auth/login/csrf')).json()).token;assert.equal((await c.request.post('/auth/login',{form:{email:a.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0})).status(),302);const p=await c.newPage(),publicPage=await c.newPage();await p.goto('/owner/store/appearance');await ready(p);
for(const sticky of [true,false]){
await p.locator('[data-appearance-editor]').evaluate(e=>e.dispatchEvent(new CustomEvent('appearance:select-section',{detail:{name:'header'}})));
const control=p.locator('[name="chrome[header][sticky]"][type=checkbox]');
await control.evaluate(el=>{const panel=el.closest('.appearance-controls');panel.scrollTop+=el.getBoundingClientRect().top-panel.querySelector('.navigation-header').getBoundingClientRect().bottom-30;});
await control.setChecked(sticky);
await p.waitForFunction(expected=>{const h=document.querySelector('[data-appearance-frame]')?.contentDocument?.querySelector('.storefront-header');return h&&h.classList.contains('chrome-not-sticky')===!expected;},sticky);
await ready(p);await scrolled(p.frameLocator('[data-appearance-frame]').locator('.storefront-header'),sticky);
await p.locator('button[name=appearance_action][value=publish]').first().click();await p.waitForURL(/published=1/);await ready(p);
await publicPage.goto('/s/'+a.slug);await scrolled(publicPage.locator('.storefront-header'),sticky);
}
await c.close();console.log('PASS sticky on/off actual scroll in editor and public storefront',engine,width);
}}finally{await b.close();}}})().catch(e=>{console.error(e);process.exitCode=1;});
