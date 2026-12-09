const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='http://127.0.0.1:18103';
const compose='docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml';
const php=command=>execFileSync('make',['backend-exec','COMPOSE='+compose,'BACKEND_COMMAND=php '+command],{encoding:'utf8'}).trim();
const count=fixture=>JSON.parse(php('tests/Support/lead-forms-probe.php count '+fixture.a.store)).count;
const out=path.resolve(__dirname,'../../var/lead-popups');fs.mkdirSync(out,{recursive:true});
const settle=async page=>{
    await page.waitForFunction(()=>['Готово','Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));
    await page.locator('[data-appearance-frame].is-ready').waitFor();
};

(async()=>{
    const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        for(const width of [1440,390,320]) {
            const fixture=JSON.parse(php('tests/Support/lead-forms-fixture.php --popups'));
            const context=await browser.newContext({viewport:{width,height:900}});
            const errors=[],sent=[];let drop=true;
            await context.route('**/*',async route=>{
                const request=route.request();
                if(new URL(request.url()).origin!==origin) return route.abort();
                if(request.method()==='POST' && request.url().endsWith('/inquiries')) {
                    sent.push(request.postData());
                    if(drop){drop=false;const response=await route.fetch();assert.equal(response.status(),200);return route.abort('failed');}
                }
                return route.continue();
            });
            const page=await context.newPage();page.on('pageerror',error=>errors.push(error.message));
            const home=origin+'/s/'+fixture.a.slug;
            await page.goto(home);
            assert.equal(await page.locator('script[src*="sitewidget"]').count(),0,'no platform support SDK on storefront');
            assert.equal(await page.locator('dialog[open]').count(),0,'no automatic popup');
            const widget=page.locator('[data-store-contact-widget]'),launch=widget.locator('[data-lead-open]');
            await launch.waitFor({state:'visible'});
            const cookie=page.locator('[data-store-cookie-banner]');
            const buttonBox=await launch.boundingBox(),cookieBox=await cookie.boundingBox();
            assert.ok(buttonBox.y+buttonBox.height<=cookieBox.y-8,'widget stays above cookie notice');
            await launch.click();
            const dialog=widget.locator('dialog[open]');await dialog.waitFor();
            assert.equal(await dialog.locator('a[href="tel:+79000000001"]').count(),1);
            assert.equal(await dialog.locator('a[href="mailto:shop@example.test"]').count(),1);
            const close=dialog.locator('[data-lead-close]');
            assert.ok(await close.evaluate(node=>{
                const a=node.getBoundingClientRect(),b=node.querySelector('img').getBoundingClientRect();
                return Math.abs(a.x+a.width/2-b.x-b.width/2)<0.6 && Math.abs(a.y+a.height/2-b.y-b.height/2)<0.6;
            }),'centered close icon');
            const form=dialog.locator('form');
            await form.locator('[name=customer_name]').fill('Покупатель');
            await form.locator('[name=contact]').fill('widget@example.test');
            await form.locator('[name=message]').fill('Помогите подобрать подарок.');
            await form.locator('[name=consent]').check();
            const box=await dialog.boundingBox();assert.ok(box.x>=0 && box.y>=0 && box.x+box.width<=width+1 && box.y+box.height<=900);
            await page.screenshot({path:path.join(out,'widget-'+width+'.png')});
            await page.keyboard.press('Escape');
            assert.equal(await launch.evaluate(node=>document.activeElement===node),true,'focus returns to opener');
            await launch.click();assert.equal(await form.locator('[name=message]').inputValue(),'Помогите подобрать подарок.');
            await form.locator('button[type=submit]').click();
            await form.locator('[data-lead-status]').filter({hasText:'Не удалось подтвердить'}).waitFor();
            await close.click();await launch.click();
            await form.getByRole('button',{name:'Проверить отправку',exact:true}).click();
            await form.locator('[data-lead-status]').filter({hasText:'Обращение передано'}).waitFor();
            assert.equal(sent[0],sent[1]);assert.equal(count(fixture),1);
            assert.equal(await form.locator('[name=message]').inputValue(),'');
            await close.click();
            await page.locator('[data-cookie-necessary]').click();
            const popup=page.locator('[data-lead-popup]').filter({has:page.locator('[data-lead-open][aria-label="Задать вопрос"]')});
            assert.ok(await popup.evaluate(node=>{
                const wrapper=node.closest('.layout-element');wrapper.classList.replace('text-left','text-center');
                const a=wrapper.getBoundingClientRect(),b=node.querySelector('[data-lead-open]').getBoundingClientRect();
                const centered=Math.abs(a.x+a.width/2-b.x-b.width/2)<1;wrapper.classList.replace('text-center','text-left');return centered;
            }),'popup trigger follows layout alignment');
            await popup.locator('[data-lead-open]').click();
            const question=popup.locator('dialog form');
            await question.locator('[name=contact]').fill('question@example.test');
            await question.locator('[name=message]').fill('Можно доставить завтра?');
            await question.locator('[name=consent]').check();await question.locator('button[type=submit]').click();
            await question.locator('[data-lead-status]').filter({hasText:'Обращение передано'}).waitFor();
            assert.equal(count(fixture),2);await page.mouse.click(1,1);
            assert.equal(await popup.locator('dialog[open]').count(),0,'backdrop closes the popup');
            const cart=page.locator('[data-header-cart]');
            await cart.locator('summary').click();await page.waitForFunction(()=>document.querySelector('[data-store-contact-widget] [data-lead-open]').hidden);
            await cart.locator('[data-header-cart-close]').click();await launch.waitFor({state:'visible'});
            php('tests/Support/lead-forms-probe.php dark '+fixture.a.store);
            await page.goto(home);await launch.click();
            assert.notEqual(await dialog.evaluate(node=>getComputedStyle(node).backgroundColor),'rgb(255, 255, 255)');
            assert.equal(await launch.evaluate(node=>getComputedStyle(node).borderRadius),'50%','widget remains circular under design tokens');
            await page.screenshot({path:path.join(out,'widget-dark-'+width+'.png')});
            await page.keyboard.press('Escape');
            for(const suffix of ['/products','/pages/contact-us','/cookies','/cart']) {
                await page.goto(home+suffix);
                assert.equal(await page.locator('[data-store-contact-widget]').count(),1,'global widget '+suffix);
                assert.equal(await page.locator('dialog[open]').count(),0);
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'overflow '+suffix);
            }
            await page.goto(home);await launch.click();
            await form.locator('[name=contact]').fill('widget@example.test');await form.locator('[name=message]').fill('Disabled after rendering');await form.locator('[name=consent]').check();
            const body=await form.evaluate(node=>new URLSearchParams(new FormData(node)).toString());
            php('tests/Support/lead-forms-probe.php widget-off '+fixture.a.store);
            const denied=await context.request.post(home+'/inquiries',{data:body,headers:{'X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded'}});
            assert.equal(denied.status(),422);assert.equal(count(fixture),2);
            await page.goto(home);assert.equal(await page.locator('[data-store-contact-widget]').count(),0);
            assert.deepEqual(errors,[]);
            await context.close();

            if(width===1440) {
                const owner=await browser.newContext({viewport:{width:1440,height:1000}});
                await owner.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
                const p=await owner.newPage(),ownerErrors=[];p.on('pageerror',error=>ownerErrors.push(error.message));
                await p.goto(origin+'/auth/login');if(await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
                await p.locator('[name=email]').fill(fixture.a.email);await p.locator('[name=password]').fill('Workflow-local-2026!');
                await p.getByRole('button',{name:'Войти',exact:true}).click();await p.waitForURL(origin+'/owner');
                await p.evaluate(id=>localStorage.setItem('shopsbox-appearance-autosave:'+id,'off'),fixture.a.store);
                await p.goto(origin+'/owner/store/appearance');await settle(p);
                const menu=p.locator('[data-navigation-screen]');await menu.getByRole('button',{name:'Макет',exact:true}).click();await menu.getByRole('button',{name:'Виджет связи',exact:true}).click();
                await p.locator('[name="storefront_tools[feedback][enabled]"][type=checkbox]').check();
                await p.locator('[name="storefront_tools[feedback][consent_slug]"]').fill('');
                await p.waitForFunction(()=>Number(document.querySelector('[data-preflight-count]').textContent)>0);
                await p.locator('[name="storefront_tools[feedback][consent_slug]"]').fill('data-consent');
                await p.locator('[name="storefront_tools[feedback][position]"]').selectOption('left');
                await p.locator('[name="storefront_tools[feedback][kind]"]').selectOption('callback');
                await p.locator('[name="storefront_tools[feedback][trigger_label]"]').fill('Запросить звонок');await settle(p);
                const frame=p.frameLocator('[data-appearance-frame]'),preview=frame.locator('[data-store-contact-widget]');
                assert.ok(await preview.getAttribute('class').then(value=>value.includes('position-left')));
                await preview.locator('[data-lead-open]').click();
                const previewForm=preview.locator('form');assert.equal(await previewForm.getAttribute('data-preview'),'1');
                await previewForm.evaluate(node=>node.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));
                assert.equal(count(fixture),2);await preview.locator('[data-lead-close]').click();
                await p.locator('button[name=appearance_action][value=draft]').first().click();await p.waitForURL(/draft_saved=1/);await settle(p);
                assert.equal(await p.locator('[name="storefront_tools[feedback][position]"]').inputValue(),'left');
                const publicPage=await owner.newPage();await publicPage.goto(home);assert.equal(await publicPage.locator('[data-store-contact-widget]').count(),0,'widget draft private');
                await p.locator('button[name=appearance_action][value=publish]').first().click();await p.waitForURL(/published=1/);await settle(p);
                await publicPage.reload();assert.equal(await publicPage.locator('[data-lead-open][aria-label="Запросить звонок"]').count(),1);
                await p.screenshot({path:path.join(out,'editor-widget-1440.png')});
                assert.deepEqual(ownerErrors,[]);
                await owner.close();console.log('PASS widget editor/preview-no-post/private-draft/publish');
            }
            console.log('PASS popup/widget/receipt/focus/cookie/cart/scope',width);
        }
        const fixture=JSON.parse(php('tests/Support/lead-forms-fixture.php --popups'));
        const plain=await browser.newContext({javaScriptEnabled:false});await plain.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
        const page=await plain.newPage();await page.goto(origin+'/s/'+fixture.a.slug);
        const widget=page.locator('[data-store-contact-widget]');assert.equal(await widget.locator('[data-lead-open]').isVisible(),false);
        await widget.locator('summary').click();const form=widget.locator('form');
        await form.locator('[name=contact]').fill('fallback@example.test');await form.locator('[name=message]').fill('HTML fallback');await form.locator('[name=consent]').check();await form.evaluate(node=>node.submit());
        await page.getByRole('heading',{name:'Обращение передано магазину',exact:true}).waitFor();assert.equal(count(fixture),1);
        await plain.close();console.log('PASS widget HTML fallback without JavaScript');
        const host='http://'+fixture.b.slug+'.shopsbox.local';
        php('tests/Support/lead-forms-probe.php popups '+fixture.b.store);
        const hosted=await browser.newContext();
        await hosted.route('**/*',async route=>{
            const request=route.request(),url=new URL(request.url());
            if(url.origin!==host) return route.abort();
            const response=await route.fetch({url:origin+url.pathname+url.search,headers:{...await request.allHeaders(),host:url.host},maxRedirects:0});
            return route.fulfill({response});
        });
        const hostedPage=await hosted.newPage();await hostedPage.goto(host+'/');
        const hostedWidget=hostedPage.locator('[data-store-contact-widget]');await hostedWidget.locator('[data-lead-open]').click();
        const hostedForm=hostedWidget.locator('form');
        assert.equal(await hostedForm.getAttribute('action'),'/inquiries');
        await hostedForm.locator('[name=contact]').fill('host@example.test');await hostedForm.locator('[name=message]').fill('Обращение с поддомена');await hostedForm.locator('[name=consent]').check();await hostedForm.locator('button[type=submit]').click();
        await hostedForm.locator('[data-lead-status]').filter({hasText:'Обращение передано'}).waitFor();
        assert.equal(JSON.parse(php('tests/Support/lead-forms-probe.php count '+fixture.b.store)).count,1);
        assert.equal(await hostedPage.locator('script[src*="sitewidget"]').count(),0);
        await hosted.close();console.log('PASS public subdomain widget/route/consent/receipt without platform SDK');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
