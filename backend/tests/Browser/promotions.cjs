const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {execFileSync,spawn}=require('node:child_process');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='http://127.0.0.1:18103',compose='docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml';
const php=command=>execFileSync('make',['backend-exec','COMPOSE='+compose,'BACKEND_COMMAND=php '+command],{encoding:'utf8'}).trim();
const fixture=()=>JSON.parse(php('tests/Support/promotion-fixture.php'));
const probe=(action,owner,extra='')=>php('tests/Support/promotion-probe.php '+action+' '+owner.store+(extra?' '+extra:''));
const inspect=owner=>JSON.parse(probe('inspect',owner));
const out=path.resolve(__dirname,'../../var/promotions');fs.mkdirSync(out,{recursive:true});
const body=async form=>form.evaluate(node=>new URLSearchParams(new FormData(node)).toString());
const post=(context,url,data)=>context.request.post(url,{data,headers:{'Content-Type':'application/x-www-form-urlencoded'}});
async function localContext(browser,options={}) {const c=await browser.newContext(options);await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());return c;}
async function add(page,owner,quantity=1,variable=false) {
    await page.goto(origin+'/s/'+owner.slug);
    if(await page.locator('[data-cookie-necessary]').isVisible())await page.locator('[data-cookie-necessary]').click();
    const token=await page.locator('.product-card input[name=_token]').first().inputValue();
    const data=new URLSearchParams({_token:token,product_id:variable?owner.variable:owner.product,quantity:String(quantity)});if(variable)data.set('variant_id',owner.variant);
    const response=await post(page.context(),origin+'/s/'+owner.slug+'/cart/add',data.toString());assert.equal(response.status(),200);
    await page.goto(origin+'/s/'+owner.slug+'/cart');
}
async function apply(page,code) {await page.locator('.cart-coupon [name=coupon]').fill(code);await page.locator('.cart-coupon').getByRole('button',{name:'Применить',exact:true}).click();await page.waitForLoadState('load');}
async function checkoutBody(page) {
    const form=page.locator('#checkout-form');await form.locator('[name=customer_name]').fill('Local buyer');await form.locator('[name=customer_email]').fill('buyer@example.test');await form.locator('[name=customer_phone]').fill('+79990000000');await form.locator('[name=delivery_method]').selectOption('pickup');return body(form);
}
async function login(page,owner) {await page.goto(origin+'/auth/login');if(await page.locator('[data-cookie-accept]').isVisible())await page.locator('[data-cookie-accept]').click();await page.locator('[name=email]').fill(owner.email);await page.locator('[name=password]').fill('Workflow-local-2026!');await page.getByRole('button',{name:'Войти',exact:true}).click();await page.waitForURL(origin+'/owner');}
function worker(payload) {return new Promise((resolve,reject)=>{const child=spawn('make',['backend-exec','COMPOSE='+compose,'BACKEND_COMMAND=php tests/Support/promotion-race-worker.php '+Buffer.from(JSON.stringify(payload)).toString('base64')]);let stdout='',stderr='';child.stdout.on('data',v=>stdout+=v);child.stderr.on('data',v=>stderr+=v);child.on('error',reject);child.on('exit',code=>{if(code!==0)return reject(new Error(stdout+stderr));try{resolve(JSON.parse(stdout.trim()));}catch(error){reject(new Error(stdout+stderr));}});});}
(async()=>{
    const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true,args:['--host-resolver-rules=MAP *.shopsbox.local 127.0.0.1','--no-proxy-server']});
    try {
        if(!process.env.PROMOTIONS_FALLBACK_ONLY) {
        for(const width of [1440,390,320]) {
            const f=fixture(),c=await localContext(browser,{viewport:{width,height:1000}}),page=await c.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
            await page.addInitScript(()=>Object.defineProperty(navigator,'clipboard',{value:{writeText:async text=>{window.__copiedPromo=text;}}}));
            await page.goto(origin+'/s/'+f.a.slug);
            await page.locator('[data-promo-countdown]').filter({hasText:/:/}).waitFor();
            await page.locator('[data-promo-copy]').click();assert.equal(await page.evaluate(()=>window.__copiedPromo),'DEMO10');
            assert.equal(await page.locator('script[src*="sitewidget"]').count(),0);
            await page.screenshot({path:path.join(out,'promotion-'+width+'.png'),fullPage:true});
            await add(page,f.a,2);await apply(page,'demo10');
            assert.equal(await page.locator('#checkout-form').getAttribute('data-items-total'),'216000');
            const summary=await(await c.request.get(origin+'/s/'+f.a.slug+'/cart/summary')).json();assert.equal(summary.totalMinor,216000);assert.equal(summary.discountMinor,24000);
            const other=await(await c.request.get(origin+'/s/'+f.b.slug+'/cart/summary')).json();assert.equal(other.count,0);assert.equal(other.discountMinor,0);assert.equal(other.couponError,null,'same-browser stores do not share coupon selection');
            assert.equal((await post(c,origin+'/s/'+f.a.slug+'/cart/coupon','coupon=FIX200')).status(),403,'coupon action requires CSRF');
            assert.equal((await(await c.request.get(origin+'/s/'+f.a.slug+'/cart/summary')).json()).discountMinor,24000,'rejected coupon action keeps the selection');
            const update=page.locator('form[action$="/cart/update"]');await update.locator('input[type=number]').fill('1');await update.locator('button').click();
            assert.equal(await page.locator('#checkout-form').getAttribute('data-items-total'),'108000');
            await apply(page,'NO_SUCH_CODE');await page.getByText('Промокод не найден.',{exact:true}).waitFor();assert.equal(await page.locator('[data-applied-coupon]').getAttribute('data-applied-coupon'),'DEMO10');
            await apply(page,'FIX200');assert.equal(await page.locator('#checkout-form').getAttribute('data-items-total'),'100000');
            await page.locator('[name=delivery_method]').selectOption('courier');assert.match(await page.locator('[data-checkout-total]').innerText(),/1\s?350/);
            await page.screenshot({path:path.join(out,'cart-'+width+'.png'),fullPage:true});
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'cart overflow '+width);
            await apply(page,'ONCE');const payload=await checkoutBody(page);
            const response=await post(c,origin+'/s/'+f.a.slug+'/checkout',payload);assert.equal(response.status(),200);
            let state=inspect(f.a);assert.equal(state.orders.length,1);assert.equal(state.orders[0].discount_minor,12000);assert.equal(state.orders[0].total_minor,108000);assert.equal(state.redemptions,1);
            const snapshot=JSON.parse(state.orders[0].discount_snapshot);assert.equal(snapshot.code,'ONCE');
            probe('off',f.a,'ONCE');const retry=await post(c,origin+'/s/'+f.a.slug+'/checkout',payload);assert.equal(retry.status(),200);
            state=inspect(f.a);assert.equal(state.orders.length,1);assert.equal(state.coupons.find(v=>v.code==='ONCE').used_count,1);assert.deepEqual(JSON.parse(state.orders[0].discount_snapshot),snapshot);
            await add(page,f.a,1);await apply(page,'DEMO10');const changed=await checkoutBody(page);probe('change',f.a,'DEMO10');
            assert.equal((await post(c,origin+'/s/'+f.a.slug+'/checkout',changed)).status(),422);assert.equal(inspect(f.a).orders.length,1);
            await page.goto(origin+'/s/'+f.a.slug+'/cart');assert.equal(await page.locator('#checkout-form').getAttribute('data-items-total'),'96000');
            const stale=await checkoutBody(page);probe('expire',f.a,'DEMO10');
            assert.equal((await post(c,origin+'/s/'+f.a.slug+'/checkout',stale)).status(),422);assert.equal(inspect(f.a).orders.length,1);
            await page.goto(origin+'/s/'+f.a.slug+'/cart');assert.equal(await page.locator('#checkout-form button[type=submit]').isDisabled(),true);
            await page.locator('.cart-coupon button[value=remove]').click();await apply(page,'FIX200');await add(page,f.a,1,true);
            assert.equal(await page.locator('#checkout-form').getAttribute('data-items-total'),'250000');
            if(width===1440) {
                await page.goto(origin+'/s/'+f.a.slug+'/products/tenderness');
                await page.locator('.add-to-cart [data-variant-choice="'+f.a.variant+'"]').click();await page.locator('.add-to-cart [data-quick-order]').click();
                const quick=page.locator('[data-quick-checkout]');await quick.waitFor();await quick.locator('[name=customer_name]').fill('Quick buyer');await quick.locator('[name=customer_email]').fill('quick@example.test');await quick.locator('[name=customer_phone]').fill('+79990000000');await quick.locator('[name=delivery_method]').selectOption('pickup');
                const result=await post(c,origin+'/s/'+f.a.slug+'/quick-order/checkout',await body(quick));assert.equal((await result.json()).accepted,true);
                const quickOrder=inspect(f.a).orders.find(order=>order.discount_minor===0);assert.equal(quickOrder.total_minor,150000);assert.equal(quickOrder.discount_snapshot,null);
                await page.goto(origin+'/s/'+f.a.slug+'/cart');assert.equal(await page.locator('#checkout-form').getAttribute('data-items-total'),'250000','quick order preserves ordinary coupon and cart');
            }
            probe('dark',f.a);await page.reload();await page.screenshot({path:path.join(out,'cart-dark-'+width+'.png'),fullPage:true});
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));assert.deepEqual(errors,[]);
            await c.close();
            if(width===1440) {
                const owner=await localContext(browser,{viewport:{width:1440,height:1000}}),p=await owner.newPage();await login(p,f.a);await p.goto(origin+'/owner/coupons');
                const create=p.locator('.coupon-create form');await create.locator('[name="coupon[code]"]').fill('EDITOR15');await create.locator('[name="coupon[value]"]').fill('15.00');await create.locator('[name="coupon[ends_at]"]').fill('2030-01-02T03:04');await create.locator('button').click();await p.getByText('Промокод сохранён.',{exact:true}).waitFor();
                const row=p.locator('.coupon-list details').filter({has:p.locator('summary strong').filter({hasText:'EDITOR15'})});await row.locator('summary').click();const edit=row.locator('form'),old=await body(edit);
                assert.equal(await edit.locator('[name="coupon[ends_at]"]').inputValue(),'2030-01-02T03:04');
                await edit.locator('[name="coupon[value]"]').fill('20.00');await edit.locator('button').click();await p.getByText('Промокод сохранён.',{exact:true}).waitFor();
                const id=inspect(f.a).coupons.find(v=>v.code==='EDITOR15').id;
                assert.equal((await post(owner,origin+'/owner/coupons/'+id,old)).status(),422,'stale admin revision');
                await p.screenshot({path:path.join(out,'owner-coupons.png'),fullPage:true});
                const foreign=await localContext(browser),p2=await foreign.newPage();await login(p2,f.b);await p2.goto(origin+'/owner/coupons');const foreignToken=await p2.locator('.coupon-create [name=_token]').inputValue();
                const forged=new URLSearchParams(old);forged.set('_token',foreignToken);
                assert.equal((await post(foreign,origin+'/owner/coupons/'+id,forged.toString())).status(),422);
                await add(p2,f.b,1);await apply(p2,'EDITOR15');await p2.getByText('Промокод не найден.',{exact:true}).waitFor();
                await foreign.close();
                await p.evaluate(id=>localStorage.setItem('shopsbox-appearance-autosave:'+id,'off'),f.a.store);await p.goto(origin+'/owner/store/appearance');
                const settled=async()=>{await p.waitForFunction(()=>['Готово','Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));await p.locator('[data-appearance-frame].is-ready').waitFor();};await settled();
                const menu=p.locator('[data-navigation-screen]');await menu.getByRole('button',{name:'Страницы',exact:true}).click();await menu.getByRole('button',{name:'Главная',exact:true}).click();await menu.getByRole('button',{name:'Добавить блок',exact:true}).click();await p.locator('[data-layout-add]').click();await settled();await p.locator('[data-navigation-back]').click();await menu.getByRole('button',{name:'Добавить элемент в колонку 1',exact:true}).last().click();await p.locator('[data-layout-add-type=promotion]').click();await settled();
                await p.locator('[data-layout-field=title]:visible').fill('Новая акция из редактора');await p.locator('[data-layout-field=coupon_code]:visible').fill('FIX200');await settled();
                const frame=p.frameLocator('[data-appearance-frame]'),promo=frame.locator('[data-store-promotion]').filter({hasText:'Новая акция из редактора'});await promo.locator('[data-promo-code]').filter({hasText:'FIX200'}).waitFor();
                await p.getByRole('tab',{name:'Настройки',exact:true}).click();await p.getByLabel('Таймер до окончания промокода',{exact:true}).filter({visible:true}).uncheck();await settled();assert.equal(await promo.locator('[data-promo-countdown]').count(),0);
                await p.locator('button[name=appearance_action][value=draft]').first().click();await p.waitForURL(/draft_saved=1/);await settled();
                const publicPage=await owner.newPage();await publicPage.goto(origin+'/s/'+f.a.slug);assert.equal(await publicPage.getByText('Новая акция из редактора',{exact:true}).count(),0);
                await p.locator('button[name=appearance_action][value=publish]').first().click();await p.waitForURL(/published=1/);await settled();await publicPage.reload();assert.equal(await publicPage.getByText('Новая акция из редактора',{exact:true}).count(),1);
                await owner.close();console.log('PASS coupon owner CRUD/timezone/revision/foreign-store and promotion editor/draft/publish');
            }
            console.log('PASS percent/fixed/quantity/delivery/variant/snapshot/retry/expiry',width);
        }
        const rollback=fixture(),c=await localContext(browser),page=await c.newPage();probe('track-zero',rollback.a,rollback.a.product);await add(page,rollback.a,1);await apply(page,'ROLLBACK');const payload=await checkoutBody(page);
        assert.equal((await post(c,origin+'/s/'+rollback.a.slug+'/checkout',payload)).status(),422);
        let state=inspect(rollback.a);assert.equal(state.orders.length,0);assert.equal(state.redemptions,0);assert.equal(state.coupons.find(v=>v.code==='ROLLBACK').used_count,0);
        probe('untrack',rollback.a,rollback.a.product);assert.equal((await post(c,origin+'/s/'+rollback.a.slug+'/checkout',payload)).status(),200);state=inspect(rollback.a);assert.equal(state.orders.length,1);assert.equal(state.coupons.find(v=>v.code==='ROLLBACK').used_count,1);await c.close();console.log('PASS stock failure rolls back coupon claim and order');
        const race=fixture(),startAt=Date.now()+6000;
        const results=await Promise.all([0,1].map(()=>worker({slug:race.a.slug,product:race.a.product,key:crypto.randomBytes(32).toString('hex'),startAt})));
        assert.equal(results.filter(v=>v.accepted).length,1);assert.equal(results.filter(v=>!v.accepted&&v.field==='coupon').length,1);
        state=inspect(race.a);assert.equal(state.orders.length,1);assert.equal(state.redemptions,1);assert.equal(state.coupons.find(v=>v.code==='ONCE').used_count,1);console.log('PASS PostgreSQL last-slot race: two prepared quotes, one redemption');
        const timer=await localContext(browser),timerPage=await timer.newPage();await timerPage.clock.install();await timerPage.goto(origin+'/s/'+race.b.slug);await timerPage.locator('[data-promo-countdown]').filter({hasText:/:/}).waitFor();const end=await timerPage.locator('[data-store-promotion]').getAttribute('data-ends-at');await timerPage.clock.fastForward(3*86400000);await timerPage.getByText('Акция завершена.',{exact:true}).waitFor();assert.equal(await timerPage.locator('[data-promo-actions]').isVisible(),false);assert.equal(await timerPage.locator('[data-store-promotion]').getAttribute('data-ends-at'),end);await timer.close();console.log('PASS fixed-deadline timer expires without restarting');
        }
        const html=fixture(),plain=await localContext(browser,{javaScriptEnabled:false}),plainPage=await plain.newPage();
        await add(plainPage,html.a);await apply(plainPage,'DEMO10');
        assert.equal(await plainPage.locator('#checkout-form').getAttribute('data-items-total'),'108000');
        await checkoutBody(plainPage);await plainPage.locator('#checkout-form button[type=submit]').click();
        await plainPage.getByRole('heading',{name:/Заказ/}).first().waitFor();
        assert.equal(inspect(html.a).orders[0].discount_minor,12000);await plain.close();console.log('PASS coupon HTML apply/checkout without JavaScript');
        const host='http://'+html.b.slug+'.shopsbox.local:18103',hosted=await browser.newContext(),requested=[];
        await hosted.route('**/*',route=>{
            const request=route.request(),url=new URL(request.url());requested.push(url.href);
            if(url.origin!==host)return route.abort();
            return route.continue();
        });
        const hostPage=await hosted.newPage();await hostPage.goto(host+'/');
        const addForm=hostPage.locator('.product-card form').filter({has:hostPage.locator('input[name=product_id][value="'+html.b.product+'"]')}).first();
        const addData=new URLSearchParams({_token:await addForm.locator('[name=_token]').inputValue(),product_id:html.b.product,quantity:'1'});
        assert.equal((await post(hosted,origin+'/cart/add',addData.toString()).catch(()=>null))?.status(),404,'host scope is required');
        await addForm.evaluate(node=>node.submit());await hostPage.waitForURL(host+'/cart');
        await hostPage.goto(host+'/cart');assert.equal(await hostPage.locator('.cart-coupon').getAttribute('action'),'/cart/coupon');await apply(hostPage,'FIX200');
        assert.equal(await hostPage.locator('#checkout-form').getAttribute('data-items-total'),'100000');
        await checkoutBody(hostPage);await hostPage.locator('#checkout-form button[type=submit]').click();await hostPage.waitForURL(new RegExp('/orders/'));
        assert.equal(inspect(html.b).orders[0].total_minor,100000);assert.equal(inspect(html.b).redemptions,1);
        assert.equal(await hostPage.locator('script[src*="sitewidget"]').count(),0);assert.ok(requested.every(url=>new URL(url).origin===host),'no external storefront requests');
        await hosted.close();console.log('PASS public subdomain coupon/checkout without external SDK');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
