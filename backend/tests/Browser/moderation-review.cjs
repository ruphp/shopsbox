const {execFileSync}=require('node:child_process'),path=require('node:path'),fs=require('node:fs'),assert=require('node:assert/strict');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const docker='C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml','exec','-T','backend','php'];
const fixture=JSON.parse(execFileSync(docker,[...compose,'tests/Support/moderation-review-fixture.php'],{encoding:'utf8'}));
const origin='http://127.0.0.1:18102',root='/moderator/stores/'+fixture.a.store,preview=root+'/preview';
const out=path.resolve(__dirname,'../../var/moderation-review');fs.mkdirSync(out,{recursive:true});
(async()=>{
    const ff=process.env.SHOPSBOX_BROWSER==='firefox';
    const browser=await(ff?firefox:chromium).launch({executablePath:ff?path.resolve(__dirname,'../../var/firefox-1495-qa/firefox/firefox.exe'):'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    async function context(width){const c=await browser.newContext({viewport:{width,height:1000}});await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());return c;}
    async function login(c,email){const p=await c.newPage();await p.goto(origin+'/auth/login');const cookie=p.locator('[data-cookie-accept]');if(await cookie.isVisible())await cookie.click();await p.locator('[name=email]').fill(email);await p.locator('[name=password]').fill('Workflow-local-2026!');await p.getByRole('button',{name:'Войти',exact:true}).click();await p.waitForURL(origin+'/owner');return p;}
    try{
        const guest=await context(390);
        for(const route of[root,preview,preview+'/products/test-product',preview+'/pages/contacts'])assert.equal((await guest.request.get(origin+route)).status(),403);
        assert.equal((await guest.request.get(origin+'/s/'+fixture.a.slug)).status(),404);
        assert.equal((await guest.request.get(origin+'/s/'+fixture.a.slug+'/products/test-product')).status(),404);
        assert.equal((await guest.request.get(origin+'/s/'+fixture.a.slug+'/contacts')).status(),404);
        const owner=await context(390);await login(owner,fixture.b.email);assert.equal((await owner.request.get(origin+root)).status(),403);assert.equal((await owner.request.get(origin+preview)).status(),403);await owner.close();await guest.close();
        for(const width of ff?[390]:[1440,390,320]){
            const c=await context(width),p=await login(c,fixture.a.email),errors=[];p.on('pageerror',e=>errors.push(e.message));
            const response=await p.goto(origin+root);assert.equal(response.status(),200);assert.ok(response.headers()['cache-control'].includes('no-store'));assert.ok(response.headers()['x-robots-tag'].includes('noindex'));
            await p.getByRole('heading',{name:'Товары магазина: 1',exact:true}).waitFor();
            for(const text of['QA owner','review@example.test','QA seller','1234567890','QA delivery','QA payment','QA draft product','Черновик'])assert.ok((await p.locator('main').innerText()).includes(text));
            assert.ok(await p.getByRole('button',{name:'Одобрить магазин',exact:true}).isDisabled());
            const csrf=await p.locator('main input[name=_token]').inputValue();
            const approval=await c.request.post(origin+'/moderator/store/'+fixture.a.store+'/review',{form:{_token:csrf,decision:'approve',reason:''},maxRedirects:0});
            assert.equal(approval.status(),302);assert.ok(approval.headers().location.startsWith('/moderator?error='),'Server must reject approval without a published product');
            assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
            await p.screenshot({path:path.join(out,'review-'+(ff?'firefox-':'')+width+'.png'),fullPage:true});
            assert.equal((await c.request.get(origin+root+'?page=99999')).status(),404);
            assert.equal((await c.request.get(origin+preview+'/products/other-store-only')).status(),404);
            assert.equal((await c.request.get(origin+'/moderator/stores/not-a-uuid')).status(),404);
            assert.equal((await p.goto(origin+preview)).status(),200);await p.getByText('Предпросмотр для модератора',{exact:true}).waitFor();
            assert.ok(!(await p.locator('main').innerText()).includes('QA draft product'),'Drafts stay out of actual storefront');
            assert.equal((await p.goto(origin+preview+'/products/test-product')).status(),200);await p.getByRole('heading',{name:'QA draft product',exact:true}).waitFor();
            assert.ok(await p.getByRole('button',{name:'Заказ в режиме проверки недоступен',exact:true}).isDisabled());
            assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
            await p.screenshot({path:path.join(out,'product-'+(ff?'firefox-':'')+width+'.png'),fullPage:true});
            assert.equal((await p.goto(origin+preview+'/pages/contacts')).status(),200);await p.getByText('QA seller contacts',{exact:true}).waitFor();
            assert.deepEqual(errors,[]);console.log('PASS moderator details/draft product/closed storefront/page preview, guest and owner denied, public stays404, cross-store product404, width',width,ff?'Firefox':'Chrome');await c.close();
        }
    }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
