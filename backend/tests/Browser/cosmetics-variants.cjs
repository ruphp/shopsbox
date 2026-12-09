const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin=process.env.QA_ORIGIN||'http://127.0.0.1:18103',out=path.resolve(__dirname,'../../var/cosmetics-variants');
const products=require('../../resources/storefront-kits/cosmetics/catalog.json').products.filter(p=>p.variants.length);
fs.mkdirSync(out,{recursive:true});
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
 for(const style of ['dew','ink'])for(const width of [1440,320]){
  const c=await browser.newContext({viewport:{width,height:950}}),p=await c.newPage(),errors=[],writes=[];
  p.on('pageerror',e=>errors.push(e.message));await c.route('**/*',r=>{if(r.request().method()!=='GET')writes.push(r.request().url());return new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort();});
  const base=origin+'/templates/demo/cosmetics--'+style;
  for(const product of products){
   await p.goto(base+'/products');const card=p.locator('.product-card').filter({hasText:product.name}),select=card.locator('[name=variant_id]');
   for(const variant of product.variants){const options=await select.locator('option').evaluateAll(nodes=>nodes.map(n=>({label:n.textContent,value:n.value})));await select.selectOption(options.find(o=>o.label.trim().startsWith(variant.name)).value);await card.locator('.product-media').scrollIntoViewIfNeeded();assert.ok((await card.locator('.product-media img').getAttribute('src')).endsWith(variant.images[0]));const expected=Number(variant.price).toLocaleString('ru-RU',{minimumFractionDigits:2});assert.ok((await card.locator('[data-card-price]').first().textContent()).replace(/\s/g,'').includes(expected.replace(/\s/g,'')));}
   await p.goto(base+'/products/'+product.slug);const config=JSON.parse(await p.locator('[data-gallery-config]').textContent());assert.equal(await p.locator('[data-variant-choice]').count(),3);
   for(const variant of product.variants){const id=Object.keys(config.variants).find(id=>config.variants[id].sku===variant.sku);await p.locator('[data-variant-choice="'+id+'"]').click();assert.ok((await p.locator('[data-gallery-main]').getAttribute('src')).endsWith(variant.images[0]));await p.locator('[data-gallery-main]').evaluate(i=>i.decode());assert.ok((await p.locator('[data-variant-price]').textContent()).replace(/\s/g,'').includes(Number(variant.price).toLocaleString('ru-RU',{minimumFractionDigits:2}).replace(/\s/g,'')));}
   assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));await p.screenshot({path:path.join(out,style+'-'+product.slug+'-'+width+'.png')});
  }
  assert.deepEqual(errors,[]);assert.deepEqual(writes,[]);await c.close();console.log('PASS volume/shade photo and price changes on cards and PDP',style,width);
 }
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
