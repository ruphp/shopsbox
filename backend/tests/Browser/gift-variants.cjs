const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='http://127.0.0.1:18103',fixture=require('../../var/gift-styles/fixture.json'),out=path.resolve(__dirname,'../../var/gift-styles');
const variants=require('../../resources/storefront-kits/gifts/catalog.json').products.find(p=>p.slug==='nabor-upakovki-lenta').variants;
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
 for(const style of ['daylight','workshop'])for(const width of [1440,320]){
  const store=fixture[style],c=await browser.newContext({viewport:{width,height:950}});await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());const p=await c.newPage(),errors=[];p.on('pageerror',e=>errors.push(e.message));
  await p.goto(origin+'/s/'+store.slug+'/products/nabor-upakovki-lenta');if(await p.locator('[data-cookie-necessary]').isVisible())await p.locator('[data-cookie-necessary]').click();
  const select=p.locator('.add-to-cart select[name=variant_id]');assert.equal(await select.inputValue(),'');assert.equal(await p.locator('[data-variant-choice]').count(),4);
  for(const item of variants){const id=store.variants['nabor-upakovki-lenta'][item.code],choice=p.locator('[data-variant-choice="'+id+'"]');await choice.click();assert.equal(await select.inputValue(),id);assert.equal(await choice.getAttribute('aria-pressed'),'true');assert.ok((await choice.textContent()).includes('Размер упаковки:'));assert.ok((await choice.textContent()).includes('Комплектов в наборе:'));assert.ok((await choice.textContent()).includes(item.sku));const price=Number(item.price).toLocaleString('ru-RU',{minimumFractionDigits:2}).replace(/\u00a0/g,' ');assert.ok((await p.locator('[data-variant-price]').textContent()).replace(/\u00a0/g,' ').includes(price));}
  assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));await p.screenshot({path:path.join(out,'variants-'+style+'-'+width+'.png')});assert.deepEqual(errors,[]);await c.close();console.log('PASS four two-property combinations, exact independent price/SKU, explicit choice',style,width);
 }
}finally{await browser.close();}})().catch(error=>{console.error(error);process.exitCode=1;});
