const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='http://127.0.0.1:18103',compose='docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml';
const php=command=>execFileSync('make',['backend-exec','COMPOSE='+compose,'BACKEND_COMMAND=php '+command],{encoding:'utf8'}).trim();
const fixture=()=>JSON.parse(php('tests/Support/promotion-fixture.php'));
const probe=(action,owner,extra='')=>php('tests/Support/promotion-probe.php '+action+' '+owner.store+(extra?' '+extra:''));
const inspect=owner=>JSON.parse(probe('inspect',owner));
const post=(c,url,form)=>c.request.post(url,{form});
const out=path.resolve(__dirname,'../../var/quick-coupons');fs.mkdirSync(out,{recursive:true});
const apply=async(page,code)=>{
    const form=page.locator('[data-quick-checkout]');
    if(!await form.locator('.quick-order-coupon').evaluate(node=>node.open))await form.locator('.quick-order-coupon summary').click();
    await form.locator('[name=coupon]').fill(code);await form.locator('[data-quick-coupon=apply]').click();
    await page.waitForFunction(code=>document.querySelector('[data-quick-checkout]')?.dataset.appliedCoupon===code,code);
    await form.locator('[data-quick-coupon=apply]:enabled').waitFor();
};
async function open(page,base,owner) {
    await page.goto(base+'/products/tenderness');
    if(await page.locator('[data-cookie-necessary]').isVisible())await page.locator('[data-cookie-necessary]').click();
    await page.locator('.add-to-cart [data-variant-choice="'+owner.variant+'"]').click();
    await page.locator('.add-to-cart [data-quick-order]').click();await page.locator('[data-quick-checkout]').waitFor();
}
async function fill(page) {
    const form=page.locator('[data-quick-checkout]');
    await form.locator('[name=customer_name]').fill('Quick coupon buyer');await form.locator('[name=customer_email]').fill('quick@example.test');await form.locator('[name=customer_phone]').fill('+79990000000');await form.locator('[name=comment]').fill('Keep my draft');await form.locator('[name=delivery_method]').selectOption('courier');await form.locator('[name=delivery_address]').fill('Local test address');
}
async function preserved(page) {
    const form=page.locator('[data-quick-checkout]');assert.equal(await form.locator('[name=customer_name]').inputValue(),'Quick coupon buyer');assert.equal(await form.locator('[name=customer_email]').inputValue(),'quick@example.test');assert.equal(await form.locator('[name=comment]').inputValue(),'Keep my draft');assert.equal(await form.locator('[name=delivery_method]').inputValue(),'courier');assert.equal(await form.locator('[name=delivery_address]').inputValue(),'Local test address');
}
(async()=>{
    const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true,args:['--host-resolver-rules=MAP *.shopsbox.local 127.0.0.1','--no-proxy-server']});
    try {
        for(const width of [1440,390,320]) {
            const f=fixture(),base=origin+'/s/'+f.a.slug,c=await browser.newContext({viewport:{width,height:1000}}),page=await c.newPage(),errors=[],couponRequests=[];page.on('pageerror',e=>errors.push(e.message));
            await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
            page.on('request',r=>{if(r.url().endsWith('/quick-order/coupon'))couponRequests.push(r.postData() || '');});
            await page.goto(base);let token=await page.locator('.product-card [name=_token]').first().inputValue();
            assert.equal((await post(c,base+'/cart/add',{_token:token,product_id:f.a.product,quantity:'2'})).status(),200);
            await page.goto(base+'/cart');token=await page.locator('.cart-coupon [name=_token]').inputValue();assert.equal((await post(c,base+'/cart/coupon',{_token:token,coupon:'FIX200'})).status(),200);
            if(width===320)probe('dark',f.a);
            await open(page,base,f.a);let form=page.locator('[data-quick-checkout]');assert.equal(await form.getAttribute('data-applied-coupon'),'');
            await form.locator('.quick-order-coupon summary').click();await form.locator('[name=coupon]').fill('DEMO10');await form.locator('[name=coupon]').press('Enter');await page.waitForFunction(()=>document.querySelector('[data-quick-checkout]')?.dataset.appliedCoupon==='DEMO10');await form.locator('[data-quick-coupon=remove]').click();await page.waitForFunction(()=>document.querySelector('[data-quick-checkout]')?.dataset.appliedCoupon==='');await fill(page);
            await apply(page,'DEMO10');await preserved(page);assert.equal(await form.locator('[data-quick-total]').getAttribute('data-items-total'),'135000');assert.match(await form.locator('[data-quick-total]').innerText(),/1\s?700/);
            const key=await form.locator('[name=checkout_key]').inputValue(),csrf=await form.locator('[name=_token]').inputValue();
            assert.equal((await post(c,base+'/quick-order/coupon',{_token:'wrong',checkout_key:key,coupon:'FIX200'})).status(),403);
            assert.equal((await post(c,origin+'/s/'+f.b.slug+'/quick-order/coupon',{_token:csrf,checkout_key:key,coupon:'FIX200'})).status(),409);
            await form.locator('[name=coupon]').fill('UNKNOWN');await form.locator('[data-quick-coupon=apply]').click();await page.locator('[data-quick-error]').filter({hasText:'Промокод не найден'}).waitFor();await preserved(page);assert.equal(await form.locator('[name=checkout_key]').inputValue(),key);
            await form.locator('[type=submit]').click();await page.locator('[data-quick-error]').filter({hasText:'Примените промокод'}).waitFor();assert.equal(inspect(f.a).orders.length,0);
            await form.locator('[data-quick-coupon=remove]').click();await page.waitForFunction(()=>document.querySelector('[data-quick-checkout]')?.dataset.appliedCoupon==='');await preserved(page);assert.equal(await form.locator('[data-quick-total]').getAttribute('data-items-total'),'150000');
            await apply(page,'FIX200');await preserved(page);assert.equal(await form.locator('[data-quick-total]').getAttribute('data-items-total'),'130000');
            // Losing a quote response cannot create an order or discard the current form.
            await page.route('**/quick-order/coupon',async route=>{await route.fetch();await route.abort();},{times:1});
            await form.locator('[name=coupon]').fill('DEMO10');await form.locator('[data-quick-coupon=apply]').click();await page.locator('[data-quick-error]').filter({hasText:'Нет подтверждения'}).waitFor();await preserved(page);assert.equal(inspect(f.a).orders.length,0);
            await apply(page,'DEMO10');await preserved(page);
            if(width===1440) {
                probe('expire',f.a,'DEMO10');await form.locator('[type=submit]').click();await page.locator('[data-quick-error]').filter({hasText:'недействителен'}).waitFor();await preserved(page);assert.equal(inspect(f.a).orders.length,0);
            }
            await apply(page,'ONCE');await preserved(page);await form.locator('[name=delivery_method]').selectOption('pickup');
            const ordinary=await(await c.request.get(base+'/cart/summary')).json();assert.equal(ordinary.count,2);assert.equal(ordinary.totalMinor,220000);assert.equal(ordinary.discountMinor,20000);
            assert.ok(couponRequests.every(body=>!body.includes('customer_name')&&!body.includes('customer_email')&&!body.includes('delivery_address')),'quote requests do not transmit contact drafts');
            await page.screenshot({path:path.join(out,'quick-coupon-'+width+'.png')});assert.ok(await page.locator('[data-quick-order-dialog]').evaluate(node=>node.scrollWidth<=node.clientWidth),'dialog content fits');
            assert.ok(await page.locator('[data-quick-order-dialog]').evaluate(node=>{const box=node.getBoundingClientRect(),close=node.querySelector('[data-quick-close]').getBoundingClientRect();return close.top>=box.top&&close.bottom<=box.bottom;}),'close button stays visible while scrolling');
            // An accepted checkout with a lost response must retry its exact bound coupon.
            await page.route('**/quick-order/checkout',async route=>{await route.fetch();await route.abort();},{times:1});
            await form.locator('[type=submit]').click();await form.getByRole('button',{name:'Проверить отправку',exact:true}).waitFor();
            assert.equal(await form.locator('[data-quick-coupon=apply]').isDisabled(),true);assert.equal(inspect(f.a).orders.length,1);probe('off',f.a,'ONCE');
            await form.getByRole('button',{name:'Проверить отправку',exact:true}).click();await page.waitForURL(/\/orders\//);
            const state=inspect(f.a);assert.equal(state.orders.length,1);assert.equal(state.orders[0].discount_minor,15000);assert.equal(state.orders[0].total_minor,135000);assert.equal(state.redemptions,1);assert.equal(JSON.parse(state.orders[0].discount_snapshot).code,'ONCE');
            assert.equal((await(await c.request.get(base+'/cart/summary')).json()).totalMinor,220000);assert.deepEqual(errors,[]);await c.close();console.log('PASS quick coupon/apply/remove/validation/draft/no-PII/uncertain-retry/ordinary-isolation',width);
        }
        const f=fixture(),host='http://'+f.b.slug+'.shopsbox.local:18103',c=await browser.newContext({viewport:{width:390,height:900}});await c.route('**/*',r=>new URL(r.request().url()).origin===host?r.continue():r.abort());const p=await c.newPage();await open(p,host,f.b);await fill(p);await apply(p,'FIX200');await preserved(p);const form=p.locator('[data-quick-checkout]');assert.equal(await form.getAttribute('data-coupon-action'),'/quick-order/coupon');await form.locator('[name=delivery_method]').selectOption('pickup');await form.locator('[type=submit]').click();await p.waitForURL(/\/orders\//);assert.equal(inspect(f.b).orders[0].total_minor,130000);assert.equal(await p.locator('script[src*="sitewidget"]').count(),0);await c.close();console.log('PASS public subdomain quick coupon and checkout');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
