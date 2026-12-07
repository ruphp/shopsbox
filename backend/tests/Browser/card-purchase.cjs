const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const root=path.resolve(__dirname,'../..'),out=path.join(root,'var/card-purchase');fs.mkdirSync(out,{recursive:true});
const compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml','exec','-T','backend','php'];
const php=args=>execFileSync('C:/Program Files/Docker/Docker/resources/bin/docker.exe',[...compose,...args],{encoding:'utf8'}),origin='http://127.0.0.1:18102';
const svg=(w,h)=>'data:image/svg+xml,'+encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}"><rect width="100%" height="100%" fill="#1a8068"/><rect x="4" y="4" width="${w-8}" height="${h-8}" fill="white" stroke="#e52332" stroke-width="8"/><circle cx="${w/2}" cy="${h/2}" r="${Math.min(w,h)/3}" fill="#2173be"/></svg>`);
(async()=>{
 const ff=process.env.SHOPSBOX_BROWSER==='firefox',browser=await(ff?firefox:chromium).launch({executablePath:ff?path.join(root,'var/firefox-1495-qa/firefox/firefox.exe'):'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
 const results=[];
 try{for(const width of ff?[390]:[1440,390,320]){
  const fixture=JSON.parse(php(['tests/Support/card-purchase-fixture.php'])).a;
  for(const mode of ['compact','separate','button','none']){
   php(['tests/Support/card-purchase-settings.php',fixture.store,mode]);
   const c=await browser.newContext({viewport:{width,height:1000}}),p=await c.newPage(),posts=[],errors=[];
   await c.route('**/*',r=>r.request().url().startsWith(origin+'/')?r.continue():r.abort());
   p.on('request',r=>{if(r.method()==='POST')posts.push(r.url());});p.on('pageerror',e=>errors.push(e.message));
   const base=origin+'/s/'+fixture.slug;
   await p.goto(base);const cookie=p.locator('[data-cookie-accept]');if(await cookie.isVisible())await cookie.click();
   await p.locator('.product-card').first().waitFor();
   await p.locator('.product-media').evaluateAll((nodes,images)=>nodes.forEach((n,i)=>{const img=document.createElement('img');img.src=images[i%images.length];img.alt='Image fit verification';n.replaceChildren(img);}),[svg(160,400),svg(400,160)]);
   await p.waitForFunction(()=>[...document.querySelectorAll('.product-media img')].every(n=>n.complete&&n.naturalWidth>0));
   for(const image of await p.locator('.product-media img').all()){
    const data=await image.evaluate(n=>({fit:getComputedStyle(n).objectFit,position:getComputedStyle(n).objectPosition,box:n.parentElement.getBoundingClientRect().toJSON()}));assert.equal(data.fit,'cover');assert.equal(data.position,'50% 50%');assert.ok(Math.abs(data.box.width-data.box.height)<=1,'Stable square frame');
   }
   assert.equal(await p.locator('[data-card-purchase]').count(),mode==='none'?0:1);
   assert.equal(await p.locator('.card-variant-button').count(),mode==='none'?0:1);
   assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   await p.screenshot({path:path.join(out,(ff?'firefox':'chrome')+'-'+width+'-'+mode+'.png'),fullPage:true});
   await p.goto(base+'/products');
   assert.equal(await p.locator('[data-card-purchase]').count(),mode==='none'?0:1);
   assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Two-column mobile card controls fit');
   if(mode!=='none'){
    const form=p.locator('[data-card-purchase]');
    if(mode!=='button'){
     await form.locator('[data-quantity-adjust="1"]').click();await form.locator('[data-quantity-adjust="1"]').click();await form.locator('[data-quantity-adjust="-1"]').click();
     assert.equal(await form.locator('input[name=quantity]').inputValue(),'2');assert.equal(await form.locator('[data-purchase-value]').innerText(),'2');
    }
    assert.deepEqual(posts,[],'Quantity changes never mutate cart');
    await form.locator('[type=submit]').click();await form.locator('[data-card-purchase-status]').filter({hasText:'Добавлено в корзину'}).waitFor();assert.equal(posts.length,1);assert.equal(await form.locator('input[name=quantity]').inputValue(),'0');await p.goto(base+'/cart');
    assert.equal(await p.locator('input[name^="quantity["]').inputValue(),mode==='button'?'1':'2');
    await p.goto(base+'/products');await p.locator('.card-variant-button').click();await p.locator('[name=variant_id]').waitFor({state:'attached'});
   }
   assert.deepEqual(errors,[]);results.push({width,mode,engine:ff?'firefox':'chrome'});await c.unrouteAll({behavior:'wait'});await c.close();
  }
  php(['tests/Support/card-purchase-settings.php',fixture.store,'compact','contain','landscape']);
  const c=await browser.newContext({viewport:{width,height:1000}});await c.route('**/*',r=>r.request().url().startsWith(origin+'/')?r.continue():r.abort());const p=await c.newPage();await p.goto(origin+'/s/'+fixture.slug+'/products');
  await p.locator('.product-media').first().evaluate((n,src)=>{const img=document.createElement('img');img.src=src;n.replaceChildren(img);},svg(160,400));
  assert.equal(await p.locator('.product-media img').first().evaluate(n=>getComputedStyle(n).objectFit),'contain','Explicit merchant fit preserved');
  const box=await p.locator('.product-media').first().boundingBox();assert.ok(Math.abs(box.width/box.height-4/3)<.02);
  php(['tests/Support/card-purchase-stock.php',fixture.store,fixture.simple,'zero']);await p.reload();await p.getByText('Нет в наличии',{exact:true}).waitFor();assert.ok(await p.locator('[data-card-purchase] [type=submit]').isDisabled());
  php(['tests/Support/card-purchase-stock.php',fixture.store,fixture.simple,'three']);await p.reload();const limited=p.locator('[data-card-purchase]');await limited.locator('[data-quantity-adjust="1"]').click();await limited.locator('[data-quantity-adjust="1"]').click();assert.equal(await limited.locator('input[name=quantity]').inputValue(),'3');assert.ok(await limited.locator('[data-quantity-adjust="1"]').isDisabled());
  php(['tests/Support/card-purchase-stock.php',fixture.store,fixture.simple,'untracked']);await p.reload();assert.equal(await p.locator('[data-card-purchase]').getAttribute('data-quantity-max'),'99');assert.ok(await p.locator('[data-card-purchase] [type=submit]').isEnabled());
  await c.unrouteAll({behavior:'wait'});await c.close();
 }}finally{await browser.close();}
 fs.writeFileSync(path.join(out,(ff?'firefox':'chrome')+'-result.json'),JSON.stringify(results,null,2));console.log('PASS '+results.length+' card image/purchase layouts; quantity-only before submit, native cart, variants, explicit crop; isolated local fixture');
})().catch(e=>{console.error(e);process.exitCode=1;});
