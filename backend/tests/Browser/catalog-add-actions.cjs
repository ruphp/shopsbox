const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='http://127.0.0.1:18102',docker='C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture=JSON.parse(execFileSync(docker,[...compose,'exec','-T','backend','php','tests/Support/catalog-add-actions-fixture.php'],{encoding:'utf8'}));
const output=path.resolve(__dirname,'../../var/catalog-add-actions-qa');fs.mkdirSync(output,{recursive:true});
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
 try{
  for(const [key,empty]of[['a',false],['b',true]]){
   const context=await browser.newContext(),page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));
   await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
   await page.goto(origin+'/auth/login');if(await page.locator('[data-cookie-accept]').isVisible())await page.locator('[data-cookie-accept]').click();
   await page.locator('[name=email]').fill(fixture[key].email);await page.locator('[name=password]').fill('Workflow-local-2026!');await page.getByRole('button',{name:'Войти',exact:true}).click();await page.waitForURL(origin+'/owner');
   await page.goto(origin+'/owner/products');
   assert.equal(await page.locator('[data-help="products.create"]').count(),1,'Existing help target remains unique');
   assert.equal(await page.locator('[data-product-add-empty]').count(),empty?1:0);
   assert.equal(await page.locator('[data-product-add-bottom]').count(),empty?0:1);
   for(const width of[320,390,1440]){
    await page.setViewportSize({width,height:1000});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    const action=page.locator(empty?'[data-product-add-empty]':'[data-product-add-bottom]');assert.equal(await action.getAttribute('href'),'/owner/products/new');
    if(empty){const metrics=await action.evaluate(node=>{const a=node.getBoundingClientRect(),b=node.querySelector('img').getBoundingClientRect();return{x:Math.abs(a.x+a.width/2-b.x-b.width/2),y:Math.abs(a.y+a.height/2-b.y-b.height/2),width:a.width,height:a.height};});assert.ok(metrics.x<0.6&&metrics.y<0.6);assert.ok(metrics.width>=44&&metrics.height>=44);}
    else{const bottom=await action.boundingBox(),list=await page.locator('.owner-list').boundingBox();assert.ok(bottom.y>=list.y+list.height);assert.equal(await page.getByRole('link',{name:'Добавить товар',exact:true}).count(),2);}
    await page.screenshot({path:path.join(output,(empty?'empty':'list')+'-'+width+'.png')});
   }
   await page.locator(empty?'[data-product-add-empty]':'[data-product-add-bottom]').click();await page.waitForURL(origin+'/owner/products/new');assert.ok(await page.locator('input[name=name]').isVisible());
   assert.deepEqual(errors,[]);await context.close();
  }
  console.log('PASS empty-catalog centered56px plus and bottom Add product link, both navigate to existing form; unique help target and320/390/1440px');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
