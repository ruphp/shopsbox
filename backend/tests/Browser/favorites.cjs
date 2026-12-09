const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path'), {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18103', compose = 'docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml';
const php = command => execFileSync('make', ['backend-exec', 'COMPOSE='+compose, 'BACKEND_COMMAND=php '+command], {encoding:'utf8'}).trim();
const out = path.resolve(__dirname, '../../var/favorites'); fs.mkdirSync(out, {recursive:true});
const fixture = JSON.parse(php('tests/Support/catalog-search-fixture.php'));
for (const store of Object.values(fixture)) php('tests/Support/catalog-search-probe.php favorites-on '+store.store);
const button = p => p.locator('[data-favorite-form] button').first();
async function selected(p, value) { await p.waitForFunction(value => document.querySelector('[data-favorite-form] button')?.getAttribute('aria-pressed') === String(value), value); }
(async () => {
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe', headless:true, args:['--host-resolver-rules=MAP *.shopsbox.local 127.0.0.1','--no-proxy-server']});
    try {
        for (const width of [1440,390,320]) {
            if(width===320) php('tests/Support/catalog-search-probe.php dark '+fixture.a.store);
            const c=await browser.newContext({viewport:{width,height:950}}),p=await c.newPage(),errors=[];
            await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());p.on('pageerror',e=>errors.push(e.message));
            const base=origin+'/s/'+fixture.a.slug, favorites=base+'/favorites';
            await p.goto(base+'/products?q=ROSE-S');if(await p.locator('[data-cookie-necessary]').isVisible())await p.locator('[data-cookie-necessary]').click();
            assert.equal((await c.request.get(favorites)).headers()['cache-control'].includes('no-store'),true);
            assert.equal((await c.request.get(base+'/products')).headers().vary.includes('Cookie'),true);
            const form=p.locator('[data-favorite-form]').first(),token=await form.locator('[name=_token]').inputValue();
            assert.equal((await c.request.post(favorites,{form:{product_id:fixture.a.products.roses,action:'add',_token:'bad'}})).status(),403);
            assert.equal((await c.request.post(favorites,{form:{product_id:fixture.b.products.roses,action:'add',_token:token}})).status(),404);
            assert.equal((await c.request.post(favorites,{form:{product_id:fixture.a.products.secret,action:'add',_token:token}})).status(),404);
            assert.equal((await c.request.post(favorites,{form:{product_id:'invalid',action:'add',_token:token}})).status(),400);
            if(width===1440){
                let posts=0,started;const began=new Promise(resolve=>started=resolve);
                const delayed=async route=>{if(route.request().method()==='GET'){const response=await route.fetch();started();await new Promise(r=>setTimeout(r,1100));await route.fulfill({response});}else{posts++;await new Promise(r=>setTimeout(r,350));await route.continue();}};
                await p.route('**/favorites',delayed);await p.evaluate(()=>window.dispatchEvent(new Event('pageshow')));await began;await button(p).dblclick();await selected(p,true);await p.waitForTimeout(1400);await selected(p,true);assert.equal(posts,1,'in-flight double click sends one mutation; stale GET cannot undo it');await p.unroute('**/favorites',delayed);
            }else{await button(p).click();await selected(p,true);}assert.equal(await p.locator('[data-favorites-count]').innerText(),'1');
            const add={form:{product_id:fixture.a.products.roses,action:'add',_token:token},headers:{'X-ShopsBox-Favorites':'1'}};
            assert.equal((await(await c.request.post(favorites,add)).json()).count,1,'idempotent add');
            await p.reload();await selected(p,true);await p.goto(base+'/products/roses');await selected(p,true);await button(p).click();await selected(p,false);await button(p).click();await selected(p,true);
            await p.goto(origin+'/s/'+fixture.b.slug+'/products?q=ROSE-S');await selected(p,false);assert.equal(await p.locator('[data-favorites-count]').innerText(),'0','store B separate');
            await p.goto(base+'/products?q=ROSE-S');await selected(p,true);
            const fail=route=>route.request().method()==='POST'?route.abort():route.continue();await p.route('**/favorites',fail);await button(p).click();await p.locator('[data-favorites-status]').filter({hasText:/Failed|Не удалось/}).waitFor();await selected(p,true);await p.unroute('**/favorites',fail);
            await p.goto(base+'/products');await p.locator('[data-catalog-filters] [name=q]').fill('LILY-S');await p.locator('[data-catalog-filters] button').click();await p.waitForFunction(()=>new URL(location.href).searchParams.get('q')==='LILY-S'&&!document.querySelector('[data-catalog-component][aria-busy]'));await button(p).click();await selected(p,true);assert.equal(await p.locator('[data-favorites-count]').innerText(),'2');
            await p.locator('[data-favorites-link]').click();assert.equal(await p.locator('.product-card').count(),2);await p.screenshot({path:path.join(out,'favorites-'+width+'.png'),fullPage:true});assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'layout fits '+width);
            await button(p).click();await p.waitForFunction(()=>document.querySelectorAll('.product-card').length===1);await button(p).click();await p.locator('[data-favorites-empty]:visible').waitFor();assert.equal(await p.locator('[data-favorites-count]').innerText(),'0');
            await c.request.post(favorites,add);php('tests/Support/catalog-search-probe.php hide-roses '+fixture.a.store);await p.reload();assert.equal(await p.locator('.product-card').count(),0,'unpublished favorite not leaked');php('tests/Support/catalog-search-probe.php show-roses '+fixture.a.store);
            assert.deepEqual(errors,[]);await c.close();console.log('PASS favorites catalog/PDP/A-B/session/CSRF/visibility/idempotency/network/AJAX/removal',width);
        }
        const c=await browser.newContext({javaScriptEnabled:false,viewport:{width:390,height:900}}),p=await c.newPage(),base=origin+'/s/'+fixture.a.slug;
        await p.goto(base+'/products?q=ROSE-S');if(await p.locator('[data-cookie-necessary]').isVisible())await p.locator('[data-cookie-necessary]').evaluate(node=>node.closest('[data-cookie-banner]').remove());await button(p).click();await p.waitForURL(base+'/favorites');assert.equal(await p.locator('.product-card').count(),1);await button(p).click();await p.waitForURL(base+'/favorites');assert.equal(await p.locator('.product-card').count(),0);await c.close();console.log('PASS favorites native forms without JavaScript');
        const host='http://'+fixture.b.slug+'.shopsbox.local:18103',h=await browser.newContext({viewport:{width:320,height:900}}),hp=await h.newPage();await h.route('**/*',r=>new URL(r.request().url()).origin===host?r.continue():r.abort());await hp.goto(host+'/products?q=ROSE-S');if(await hp.locator('[data-cookie-necessary]').isVisible())await hp.locator('[data-cookie-necessary]').click();await button(hp).click();await selected(hp,true);await hp.locator('[data-favorites-link]').click();assert.equal(hp.url(),host+'/favorites');assert.equal(await hp.locator('.product-card').count(),1);await h.close();
        php('tests/Support/catalog-search-probe.php favorites-off '+fixture.b.store);const disabled=await browser.newContext(),dp=await disabled.newPage();await dp.goto(origin+'/s/'+fixture.b.slug+'/products');assert.equal(await dp.locator('[data-favorite-form],[data-favorites-link],script[src*=storefront-favorites]').count(),0);assert.equal((await disabled.request.get(origin+'/s/'+fixture.b.slug+'/favorites')).status(),404);await disabled.close();console.log('PASS favorites public subdomain and module opt-out');
        console.log('DEMO '+origin+'/s/'+fixture.a.slug+'/products');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
