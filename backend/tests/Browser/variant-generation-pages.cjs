const assert=require('node:assert/strict'),path=require('node:path'),fs=require('node:fs'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const docker='C:/Program Files/Docker/Docker/resources/bin/docker.exe',compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture=JSON.parse(execFileSync(docker,[...compose,'exec','-T','backend','php','tests/Support/variant-combinations-check.php'],{encoding:'utf8'}));
const origin='http://127.0.0.1:18102',out=path.resolve(__dirname,'../../var/variant-generation');fs.mkdirSync(out,{recursive:true});
(async()=>{for(const engine of ['chrome','firefox']){
 const browser=await(engine==='chrome'?chromium:firefox).launch({headless:true,executablePath:engine==='chrome'?'C:/Program Files/Google/Chrome/Application/chrome.exe':path.resolve(__dirname,'../../var/firefox-1495-qa/firefox/firefox.exe')});
 try{for(const width of engine==='chrome'?[1440,390,320]:[390]){
  const context=await browser.newContext({baseURL:origin,viewport:{width,height:1000}});await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
  const page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));await page.goto('/auth/login');if(await page.locator('[data-cookie-accept]').isVisible())await page.locator('[data-cookie-accept]').click();
  await page.locator('[name=email]').fill(fixture.fixture.email);await page.locator('[name=password]').fill('Workflow-local-2026!');await page.getByRole('button',{name:'Войти',exact:true}).click();await page.waitForURL(origin+'/owner');
  const edit='/owner/products/'+fixture.largeProduct;
  await page.goto(edit+'?variant_page=2#variants');
  const rows=()=>page.locator('[data-variant-price-form]:not([data-new-variant])');assert.equal(await rows().count(),20);assert.match(await page.getByRole('navigation',{name:'Страницы вариантов'}).first().innerText(),/21-40 из 121/);
  const action=await rows().first().getAttribute('action');const form=()=>page.locator('form[action="'+action+'"]');
  assert.equal(await page.locator('[data-existing-variant][open]').count(),0);await form().locator('xpath=ancestor::details').locator(':scope > summary').click();
  const inherited=form().locator('[name=use_common_price]');const size=await inherited.boundingBox();assert.ok(size.width<=20&&size.height<=20,'Compact common-price checkbox');
  await inherited.uncheck();await form().locator('[name=price]').fill('1300');await form().getByRole('button',{name:'Сохранить вариант',exact:true}).click();await page.waitForURL(/variant_page=2/);
  await page.locator('.owner-notice').waitFor();assert.equal(await rows().count(),20);assert.equal(await form().locator('[name=price]').inputValue(),'1300.00');
  await form().locator('xpath=ancestor::details').locator(':scope > summary').click();
  await form().locator('[name=price]').fill('bad');await form().getByRole('button',{name:'Сохранить вариант',exact:true}).click();await page.locator('.owner-error').waitFor();assert.equal(await rows().count(),20);assert.equal(await page.locator('#product-name').inputValue(),'Большой товар');
  assert.equal(await form().locator('xpath=ancestor::details').getAttribute('open'),'');
  await page.locator('#variants').evaluate(node=>node.scrollIntoView({block:'start'}));assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:path.join(out,engine+'-'+width+'-page2.png')});
  await page.goto(edit+'?variant_page=999999#variants');assert.equal(await rows().count(),1);assert.match(await page.getByRole('navigation',{name:'Страницы вариантов'}).first().innerText(),/121-121 из 121/);
  assert.deepEqual(errors,[]);await context.close();console.log('PASS 121 variants paged by twenty, page retained on save/error, bounds, compact checkbox',engine,width);
 }}finally{await browser.close();}
}})().catch(error=>{console.error(error);process.exitCode=1;});
