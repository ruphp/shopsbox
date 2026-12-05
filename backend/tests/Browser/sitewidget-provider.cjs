const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102', provider = 'https://sitewidget.ru';
const expectedHash = process.argv[2];
assert.match(expectedHash || '', /^[a-f0-9]{64}$/);
const bundlePath = process.argv[3];
const bundle = bundlePath ? fs.readFileSync(bundlePath) : null;
if (bundle) assert.equal(crypto.createHash('sha256').update(bundle).digest('hex'), expectedHash);
const docker = 'C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const {fixture, targets} = JSON.parse(execFileSync(docker, [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/owner-help-fixture.php'], {encoding:'utf8'}));
const snapshot = () => execFileSync(docker, [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/owner-help-snapshot.php'], {encoding:'utf8'}).trim();
const hash = value => crypto.createHash('sha256').update(JSON.stringify(value)).digest('hex');
const catalogs = new Map(), states = new Map(), events = new Map(), requests = [];
const contextKey = 'a'.repeat(64);
const output = path.resolve(__dirname, '../../var/sitewidget-provider-qa'); fs.mkdirSync(output, {recursive:true});
let debugPage;
function progress(catalog) {
    if (!states.has(catalog.pathname)) states.set(catalog.pathname, {version:2, pathname:catalog.pathname, contextKey,
        tours:catalog.tours.map(tour => ({id:tour.id,revision:hash(tour.steps.map(({id,selector,position}) => ({id,selector,position}))),stepId:null,completed:false,stateVersion:0,updatedAt:null})),
        articles:catalog.articles.map(article => ({id:article.id,lastViewedAt:null}))});
    return states.get(catalog.pathname);
}
(async () => {
    for (const pathname of Object.keys(targets)) {
        const response = await fetch(provider + '/api/help/catalog?publicKey=14&pathname=' + encodeURIComponent(pathname), {redirect:'error', signal:AbortSignal.timeout(20000)});
        assert.equal(response.status, 200, pathname); const catalog = await response.json();
        assert.equal(catalog.pathname, pathname); catalogs.set(pathname, catalog);
    }
    const before = snapshot();
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const context = await browser.newContext({viewport:{width:1440,height:1000}}), errors = [], scriptHashes = new Set();
        await context.addCookies([{name:'provider-qa-cookie',value:'must-not-send',domain:'sitewidget.ru',path:'/'}]);
        await context.route('**/*', async route => {
            const request = route.request(), url = new URL(request.url());
            if (url.origin === provider) {
                if (!['/widget.js','/api/help/catalog'].includes(url.pathname)) return route.abort();
                requests.push({url:request.url(),headers:request.headers(),method:request.method(),body:request.postData()});
                assert.equal(request.method(), 'GET'); assert.equal(request.headers().referer, undefined); assert.equal(request.headers().cookie, undefined);
                assert.ok(['/widget.js','/api/help/catalog'].includes(url.pathname), 'No legacy analytics/support endpoints');
                if (url.pathname === '/widget.js' && bundle) return route.fulfill({contentType:'application/javascript',headers:{'Access-Control-Allow-Origin':'*'},body:bundle});
                if (url.pathname === '/api/help/catalog') {
                    assert.deepEqual([...url.searchParams.keys()].sort(), ['pathname','publicKey']); assert.equal(url.searchParams.get('publicKey'), '14');
                    assert.ok(catalogs.has(url.searchParams.get('pathname')));
                }
                return route.continue();
            }
            if (url.origin !== origin) return route.abort();
            if (url.pathname === '/owner/help/catalog') throw new Error('Catalog must come directly from SiteWidget');
            if (url.pathname === '/owner/help/progress') return route.fulfill({contentType:'application/json',body:JSON.stringify(progress(catalogs.get(url.searchParams.get('pathname'))))});
            if (url.pathname === '/owner/help/events') {
                const event = request.postDataJSON(); assert.ok(request.headers()['x-csrf-token']); assert.equal(request.headers()['x-shopsbox-help-context'],contextKey);
                assert.deepEqual(Object.keys(event).sort(), ['version','pathname','eventId','event','objectId','stepId','revision','expectedStateVersion'].sort());
                const state = progress(catalogs.get(event.pathname));
                if (events.has(event.eventId)) {assert.deepEqual(events.get(event.eventId).event,event);return route.fulfill({contentType:'application/json',body:JSON.stringify(events.get(event.eventId).response)});}
                if (event.event === 'article_opened') state.articles.find(article => article.id === event.objectId).lastViewedAt = '2026-12-05T10:00:00Z';
                else {
                    const tour = state.tours.find(tour => tour.id === event.objectId); assert.equal(tour.revision,event.revision); assert.equal(tour.stateVersion,event.expectedStateVersion);
                    const spec = catalogs.get(event.pathname).tours.find(tour => tour.id === event.objectId); assert.ok(spec.steps.some(step => step.id === event.stepId));
                    tour.stateVersion++; if(event.event !== 'tour_started' || !tour.stepId) tour.stepId=event.stepId;
                    if(event.event === 'tour_restarted')tour.completed=false;
                    if(event.event === 'tour_completed')tour.completed=true;
                    tour.updatedAt='2026-12-05T10:00:00Z';
                }
                const response = structuredClone({version:2,eventId:event.eventId,progress:state}); events.set(event.eventId,{event,response});
                return route.fulfill({contentType:'application/json',body:JSON.stringify(response)});
            }
            return route.continue();
        });
        const page = await context.newPage(); page.on('pageerror',error => errors.push(error.message));
        debugPage=page;
        page.setDefaultTimeout(15000);
        page.on('response', async response => {if(response.url().startsWith(provider+'/widget.js') && response.status()===200)scriptHashes.add(crypto.createHash('sha256').update(await response.body()).digest('hex'));});
        await page.goto(origin+'/auth/login'); await page.locator('[name=email]').fill(fixture.a.email); await page.locator('[name=password]').fill('Workflow-local-2026!');
        await page.getByRole('button',{name:'Войти',exact:true}).click(); await page.waitForURL(origin+'/owner');
        if(await page.locator('[data-cookie-accept]').isVisible())await page.locator('[data-cookie-accept]').click();
        let contexts=0, articleViews=0;
        for(const width of [1440,390,320]) {
            await page.setViewportSize({width,height:1000});
            for(const [canonical,catalog] of catalogs) {
                const route = canonical==='/owner/products/edit'?'/owner/products/'+fixture.a.product:canonical;
                const response = await page.goto(origin+route+'?private=DO-NOT-SEND#PRIVATE-HASH'); assert.equal(response.status(),200);
                console.log('Checking provider UI',width,canonical);
                if(canonical==='/owner/store/appearance')await page.waitForFunction(()=>document.querySelector('[data-appearance-editor]')?.dataset.helpScreen==='home');
                const tag=page.locator('script[data-sitewidget-embed]'); assert.equal(await tag.count(),1); assert.equal(await tag.getAttribute('data-sitewidget-path'),canonical);
                assert.equal(await page.locator('script[src*="owner-help.js"],script[src*="sitewidget-help-v1.js"]').count(),0);
                const launcher=page.getByRole('button',{name:'Открыть SiteWidget',exact:true}); await launcher.waitFor();
                const box=await launcher.boundingBox();assert.ok(box&&box.x>=0&&box.y>=0&&box.x+box.width<=width+1&&box.y+box.height<=1001);
                await launcher.click(); await page.getByRole('button',{name:'Инструкции',exact:true}).waitFor();
                const article=catalog.articles[0];assert.ok(article);await page.getByRole('button',{name:article.title,exact:false}).click();
                await page.getByRole('heading',{name:article.title,exact:true}).waitFor();articleViews++;
                await page.getByRole('button',{name:'Туры',exact:true}).click();
                assert.ok((await page.locator('.native-widget').innerText()).includes(catalog.tours[0].title));
                if(canonical==='/owner'){
                    await page.waitForFunction(()=>getComputedStyle(document.querySelector('[data-sitewidget-help-root]').shadowRoot.querySelector('.native-widget')).opacity==='1');
                    await page.screenshot({path:path.join(output,'widget-'+width+'.png')});
                }
                await page.getByRole('button',{name:'Закрыть справку',exact:true}).click();
                if(canonical==='/owner'&&width===1440) {
                    await page.getByRole('button',{name:'Обзор кабинета',exact:true}).click();
                    const step=page.locator('[data-sitewidget-onboarding-step]');await step.waitFor();
                    await page.getByRole('button',{name:'Далее',exact:true}).click();
                    await page.getByRole('button',{name:'Закрыть тур',exact:true}).click();
                    assert.equal(progress(catalog).tours.find(tour=>tour.id===5).completed,false);
                }
                if(canonical==='/owner/store/appearance') {
                    assert.match(response.headers()['content-security-policy'],/script-src 'self' https:\/\/sitewidget.ru\/widget.js;/);
                    assert.match(response.headers()['content-security-policy'],/connect-src 'self' https:\/\/sitewidget.ru\/api\/help\/catalog;/);
                    await page.waitForFunction(()=>document.querySelector('[data-appearance-frame]')?.contentDocument?.querySelector('.storefront-header'));
                    assert.equal(await page.locator('[data-appearance-frame]').evaluate(node=>node.contentDocument.querySelectorAll('script[data-sitewidget-embed],[data-sitewidget-help-root]').length),0);
                }
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));contexts++;
            }
        }
        assert.equal(snapshot(),before,'Help must not change store/product/order data');assert.deepEqual(errors,[]);
        assert.deepEqual([...scriptHashes],[expectedHash]);
        for(const request of requests)assert.ok(!JSON.stringify(request).includes('DO-NOT-SEND')&&!JSON.stringify(request).includes('PRIVATE-HASH'));
        fs.writeFileSync(path.join(output,'result.json'),JSON.stringify({mode:bundle?'approved-artifact-at-provider-URL':'live-provider',expectedHash,contexts,articleViews,widths:[1440,390,320],externalProviderScript:true,directCatalog:true,accountHistory:'isolated gateway fixture',businessDataUnchanged:true,errors},null,2));
        console.log('PASS '+contexts+' actual owner contexts: native visible launcher/articles/tours, provider URL/catalog, editor CSP, account-history bridge fixture, privacy and unchanged store data');
    } catch(error) {
        if(debugPage){await debugPage.screenshot({path:path.join(output,'failure.png')});fs.writeFileSync(path.join(output,'failure.txt'),await debugPage.locator('[data-sitewidget-help-root]').innerText().catch(()=> 'No root'));}
        throw error;
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
