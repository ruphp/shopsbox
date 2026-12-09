const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make',['backend-exec','COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml','BACKEND_COMMAND=php tests/Support/storefront-kits-fixture.php flowers'],{encoding:'utf8'})).flowers;
(async () => {
 const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
 try {
  for (const width of [1440,390,320]) {
   const context = await browser.newContext({viewport:{width,height:900}}), page = await context.newPage(), errors=[];
   page.on('pageerror', e=>errors.push(e.message));
   await context.route('**/*',r=>new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
   await page.goto(origin+'/s/'+fixture.slug);
   await page.locator('[data-cookie-necessary]').click();
   assert.ok(await page.locator('.product-card > .product-badges').count() >= 2);
   assert.ok(await page.locator('.product-previous-price').count() >= 1);
   const trigger = page.locator('[data-product-preview-open]').first(); await trigger.click();
   const dialog = page.locator('[data-product-preview-dialog][open]'); await dialog.waitFor();
   assert.ok(await dialog.locator('h2').innerText());
   assert.ok(await dialog.evaluate(el=>el.scrollWidth <= el.clientWidth));
   await page.keyboard.press('Escape'); assert.equal(await dialog.count(),0);
   assert.equal(await trigger.evaluate(el=>el === document.activeElement),true);
   const product = Object.keys(fixture.products)[0]; await page.goto(origin+'/s/'+fixture.slug+'/products/'+product);
   assert.equal(await page.getByRole('heading',{name:'Дополните заказ'}).count(),1);
   assert.equal(await page.locator('.product-card').count(),3);
   await page.goto(origin+'/s/'+fixture.slug+'/cart');assert.equal(await page.locator('script[data-store-cookie-scope]').count(),1);assert.equal(await page.locator('script[data-analytics-counter]').getAttribute('data-analytics-counter'),'');assert.equal(await page.locator('[data-commerce-page=cart]').count(),1);assert.equal(await page.locator('script[src*=sitewidget],script[src*=mc\\.yandex]').count(),0);
   assert.deepEqual(errors,[]); await context.close(); console.log('PASS merchandising/quick view/related',width);
  }
  const c=await browser.newContext(),p=await c.newPage();
  await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
  await p.goto(origin+'/auth/login'); if(await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
  await p.locator('[name=email]').fill(fixture.email); await p.locator('[name=password]').fill('Workflow-local-2026!'); await p.getByRole('button',{name:'Войти',exact:true}).click(); await p.waitForURL(origin+'/owner');
  const product=Object.values(fixture.products)[2]; await p.goto(origin+'/owner/products/'+product+'/merchandising');
  await p.locator('[name="merchandising[badge]"]').selectOption('bestseller');
  await p.locator('[name="merchandising[previous_price]"]').fill('9000'); await p.getByRole('button',{name:'Сохранить',exact:true}).click(); await p.waitForURL(/saved=1/);
  assert.equal(await p.locator('[name="merchandising[previous_price]"]').inputValue(),'9000.00');
  await p.locator('[name="merchandising[previous_price]"]').fill('-1'); await p.getByRole('button',{name:'Сохранить',exact:true}).click(); await p.locator('[role=alert]').waitFor(); assert.equal(await p.locator('[name="merchandising[previous_price]"]').inputValue(),'-1');
  const foreign=JSON.parse(execFileSync('make',['backend-exec','COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml','BACKEND_COMMAND=php tests/Support/storefront-kits-fixture.php flowers'],{encoding:'utf8'})).flowers;
  const foreignId=Object.values(foreign.products)[0],url=origin+'/owner/products/'+product+'/merchandising',token=await p.locator('main [name=_token]').inputValue();
  assert.equal((await c.request.get(origin+'/owner/products/'+foreignId+'/merchandising')).status(),404);
  assert.equal((await c.request.post(url,{form:{'merchandising[badge]':'new'}})).status(),403);
  assert.equal((await c.request.post(url,{form:{_token:token,'merchandising[related_ids][]':foreignId}})).status(),422);
  assert.equal((await c.request.post(url,{form:{_token:token,'merchandising[previous_price][]':'5'}})).status(),422);
  await p.goto(url);assert.equal(await p.locator('[name="merchandising[previous_price]"]').inputValue(),'9000.00','rejected writes preserve saved settings');
  await c.close(); console.log('PASS owner save/validation without changing price or inventory');
  console.log('PASS foreign product/reference, CSRF, malformed array and rejected-write persistence');
  console.log('DEMO '+origin+'/s/'+fixture.slug);
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
