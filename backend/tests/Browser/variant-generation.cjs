const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const docker='C:/Program Files/Docker/Docker/resources/bin/docker.exe',compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const origin='http://127.0.0.1:18102',out=path.resolve(__dirname,'../../var/variant-generation');fs.mkdirSync(out,{recursive:true});
const local=(...args)=>execFileSync(docker,[...compose,'exec','-T','backend','php',...args],{encoding:'utf8'});
const sql=query=>execFileSync(docker,[...compose,'exec','-T','postgres','psql','-XAtq','-v','ON_ERROR_STOP=1','-U','shopsbox','-d','shopsbox_workflow','-c',query],{encoding:'utf8'}).trim();
const data=form=>form.evaluate(node=>new URLSearchParams(new FormData(node)).toString());
async function save(context,form){const response=await context.request.post(await form.getAttribute('action'),{data:await data(form),headers:{'Content-Type':'application/x-www-form-urlencoded'},maxRedirects:0});assert.equal(response.status(),302,await response.text());return response.headers().location;}
(async()=>{
 for(const engine of ['chrome','firefox']){
  const browser=await(engine==='chrome'?chromium:firefox).launch({headless:true,executablePath:engine==='chrome'?'C:/Program Files/Google/Chrome/Application/chrome.exe':path.resolve(__dirname,'../../var/firefox-1495-qa/firefox/firefox.exe')});
  try{for(const width of engine==='chrome'?[1440,390,320]:[390]){
   const fixture=JSON.parse(local('tests/Support/variant-gallery-fixture.php')),a=fixture.a;
   const context=await browser.newContext({baseURL:origin,viewport:{width,height:1000}});
   await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
   const page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));
   await page.goto('/auth/login');if(await page.locator('[data-cookie-accept]').isVisible())await page.locator('[data-cookie-accept]').click();
   await page.locator('[name=email]').fill(a.email);await page.locator('[name=password]').fill('Workflow-local-2026!');await page.getByRole('button',{name:'Войти',exact:true}).click();await page.waitForURL(origin+'/owner');
   const edit='/owner/products/'+a.product;
   await page.goto(edit);
   assert.equal(await page.locator('[data-existing-variant][open]').count(),0);
   const firstEditor=page.locator('[data-existing-variant]').first();
   assert.match(await firstEditor.locator(':scope > summary').innerText(),/Название[\s\S]*Артикул \(SKU\)[\s\S]*Цена/);
   await firstEditor.locator(':scope > summary').focus();await page.keyboard.press('Enter');assert.equal(await firstEditor.getAttribute('open'),'');
   await firstEditor.locator(':scope > summary').click();assert.equal(await firstEditor.getAttribute('open'),null);
   assert.equal(await page.locator('[data-generate-variants]').isVisible(),false);
   assert.equal(await page.locator('[data-new-variant]').isVisible(),true);
   await page.locator('#new-variant-name').fill('Ручной черновик');
   await page.getByLabel('Автогенерация по всем опциям',{exact:true}).check();
   assert.equal(await page.locator('[data-new-variant]').isVisible(),false);
   await page.locator('[name=generation_price]').fill('1700');
   await page.getByLabel('Один вариант вручную',{exact:true}).check();
   assert.equal(await page.locator('#new-variant-name').inputValue(),'Ручной черновик');
   await page.getByLabel('Автогенерация по всем опциям',{exact:true}).check();assert.equal(await page.locator('[name=generation_price]').inputValue(),'1700');
   assert.ok(await page.locator('[data-variant-creation]').evaluate(node=>Boolean(node.previousElementSibling)));
   assert.equal(await page.locator('#product-pricing-mode option').count(),2);
   assert.equal(await page.locator('#product-pricing-mode').inputValue(),'variants');
   assert.equal(await page.locator('#product-price').inputValue(),'');
   assert.equal(await page.locator('[name=gallery_mode],[name=gallery_in_general]').count(),0);
   assert.equal(await page.locator('[data-variant-price-form]').first().getByText('Цифры или латинские буквы',{exact:false}).count(),0);
   await page.locator('#product-name').fill('Китайский чай');await page.locator('#product-slug').fill('');await page.locator('#product-price').fill('100');
   assert.equal(await page.locator('#product-slug').getAttribute('required'),null);
   await save(context,page.locator('form.owner-form'));await page.goto(edit);
   assert.equal(await page.locator('#product-slug').inputValue(),'kitayskiy-chay');
   const before=sql("SELECT json_agg(v ORDER BY id)::text FROM product_variants v WHERE product_id='"+a.product+"'");
   const valueForm=page.locator('form.option-value-form').last();await valueForm.locator('[name=value]').fill('Люкс');await save(context,valueForm);await page.reload();
   await page.getByLabel('Автогенерация по всем опциям',{exact:true}).check();
   await page.getByRole('button',{name:'Запустить автогенерацию',exact:true}).click();await page.waitForURL(/notice=generated/);
   assert.equal(await page.getByLabel('Автогенерация по всем опциям',{exact:true}).isChecked(),true);
   assert.equal(await page.locator('[data-new-variant]').isVisible(),false);
   assert.equal(await page.locator('[data-existing-variant][open]').count(),0);
   assert.equal(await page.locator('[data-combination-preview]').count(),0);
   assert.match(await page.locator('.owner-notice').innerText(),/Создано вариантов: 1/);
   assert.equal(sql("SELECT count(*) FROM product_variants WHERE product_id='"+a.product+"' AND name='Люкс' AND active=FALSE AND price IS NULL"),'1');
   assert.equal(sql("SELECT json_agg(v ORDER BY id)::text FROM product_variants v WHERE product_id='"+a.product+"' AND name<>'Люкс'"),before);
   const form=page.locator('[data-generate-variants]'),payload=await data(form);
   const rapid=await context.request.post(await form.getAttribute('action'),{data:payload,headers:{'Content-Type':'application/x-www-form-urlencoded'},maxRedirects:0});assert.equal(rapid.status(),422);assert.match(await rapid.text(),/5 секунд/);
   const badToken=new URLSearchParams(payload);badToken.set('_token','wrong');assert.equal((await context.request.post(await form.getAttribute('action'),{data:badToken.toString(),headers:{'Content-Type':'application/x-www-form-urlencoded'}})).status(),400);
   await page.locator('#variants').evaluate(node=>node.scrollIntoView({block:'start'}));await page.screenshot({path:path.join(out,engine+'-'+width+'-owner.png')});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   const gift=page.locator('form[action$="/variants/'+a.gift+'"]');
   await gift.locator('xpath=ancestor::details[@data-existing-variant]').locator(':scope > summary').click();
   await gift.locator('.variant-gallery-settings summary').click();
   for(const checkbox of await gift.locator('input[name="gallery_media_ids[]"]:checked').all())await checkbox.uncheck();
   await save(context,gift);
   const product='/s/'+a.slug+'/products/kitayskiy-chay';
   await page.goto(product);assert.ok((await page.locator('[data-gallery-main]').getAttribute('src')).endsWith('hoodie-1.jpg'));
   await page.locator('[data-variant-choice="'+a.variant+'"]').click();assert.ok((await page.locator('[data-gallery-main]').getAttribute('src')).endsWith('starter-kit-1.jpg'));
   await page.locator('[data-variant-choice="'+a.gift+'"]').click();assert.ok((await page.locator('[data-gallery-main]').getAttribute('src')).endsWith('hoodie-1.jpg'));
   await page.screenshot({path:path.join(out,engine+'-'+width+'-product.png'),fullPage:true});
   const catalog='/s/'+a.slug+'/products';await page.goto(catalog);
   const card=()=>page.locator('.product-card').filter({has:page.locator('a.product-media[href$="/kitayskiy-chay"]')}).first();
   assert.ok((await card().locator('.product-media img').getAttribute('src')).endsWith('hoodie-1.jpg'));
   const cardButtons=card().locator('[data-card-variant]');if(await cardButtons.count())await cardButtons.first().click();assert.ok((await card().locator('.product-media img').getAttribute('src')).endsWith('hoodie-1.jpg'));
   sql("UPDATE product_images SET deleted_at=CURRENT_TIMESTAMP WHERE product_id='"+a.product+"'");
   await page.reload();assert.ok((await card().locator('.product-media img').getAttribute('src')).endsWith('starter-kit-1.jpg'));
   await page.goto(product);await page.locator('[data-variant-choice="'+a.gift+'"]').click();assert.equal(await page.locator('[data-gallery-main]').isVisible(),false);
   if(engine==='chrome'&&width===390){
    const native=await browser.newContext({baseURL:origin,javaScriptEnabled:false,storageState:await context.storageState()});await native.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());const nativePage=await native.newPage();await nativePage.goto(edit);
    assert.equal(await nativePage.locator('[data-existing-variant][open]').count(),0);await nativePage.locator('[data-existing-variant] > summary').first().click();assert.equal(await nativePage.locator('[data-existing-variant][open]').count(),1);
    await nativePage.getByLabel('Автогенерация по всем опциям',{exact:true}).check();assert.equal(await nativePage.locator('[data-generate-variants]').isVisible(),true);assert.equal(await nativePage.locator('[data-new-variant]').isVisible(),false);await native.close();
    await page.goto('/owner/products/new');await page.locator('#product-name').fill('Китайский чай');await page.locator('#product-slug').fill('');await page.locator('#product-price').fill('100');await page.locator('#product-sku').fill('AUTO-LINK-QA');
    await page.goto(await save(context,page.locator('form.owner-form')));assert.equal(await page.locator('#product-slug').inputValue(),'kitayskiy-chay-2');
   }
   assert.deepEqual(errors,[]);await context.close();console.log('PASS one-click generation/inactive/unchanged existing/rate/CSRF, optional common price, blank slug, automatic PDP gallery and catalog fallback',engine,width);
  }}finally{await browser.close();}
 }
})().catch(error=>{console.error(error);process.exitCode=1;});
