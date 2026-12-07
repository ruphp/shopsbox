const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const compose = ['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const docker = 'C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const fixture = JSON.parse(execFileSync(docker,[...compose,'exec','-T','backend','php','tests/Support/variant-picker-fixture.php'],{encoding:'utf8'}));
const sql = query => execFileSync(docker,[...compose,'exec','-T','postgres','psql','-XAtq','-v','ON_ERROR_STOP=1','-U','shopsbox','-d','shopsbox_workflow','-c',query],{encoding:'utf8'}).trim();
const origin = 'http://127.0.0.1:18102';
const payload = form => form.evaluate(node => new URLSearchParams(new FormData(node)).toString());
const post = (context,url,data) => context.request.post(url,{data:data.toString(),headers:{'Content-Type':'application/x-www-form-urlencoded'},maxRedirects:0});
async function login(browser, owner) {
    const context = await browser.newContext({viewport:{width:390,height:900}});
    await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    const page = await context.newPage();
    await page.goto(origin+'/auth/login');
    if (await page.locator('[data-cookie-accept]').isVisible()) await page.locator('[data-cookie-accept]').click();
    await page.locator('[name=email]').fill(owner.email);
    await page.locator('[name=password]').fill('Workflow-local-2026!');
    await page.getByRole('button',{name:'Войти',exact:true}).click();
    await page.waitForURL(origin+'/owner');
    return {context,page};
}
(async () => {
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const {context,page} = await login(browser,fixture.a);
        const edit = origin+'/owner/products/'+fixture.a.product;
        const path = edit+'/variants/'+fixture.a.variant;
        await page.goto(edit);
        assert.equal(await page.locator('#product-price').inputValue(),'');
        const form = page.locator('form[action$="/variants/'+fixture.a.variant+'"]');
        assert.equal(await form.locator('[name=price]').inputValue(),'350.00');
        assert.equal(await form.locator('[name=price_adjustment]').count(),0);
        assert.equal(await page.locator('[data-base-variant-preset]').count(),0);
        const data = new URLSearchParams(await payload(form));
        const identity = sql("SELECT id||':'||sku FROM product_variants WHERE id='"+fixture.a.variant+"'");
        for (const price of ['-1','1.001','NaN','']) {
            data.set('price',price);
            assert.equal((await post(context,path,data)).status(),422);
            assert.equal(sql("SELECT price FROM product_variants WHERE id='"+fixture.a.variant+"'"),'350.00');
        }
        data.set('price','351,25');
        assert.equal((await post(context,path,data)).status(),302);
        assert.equal(sql("SELECT price FROM product_variants WHERE id='"+fixture.a.variant+"'"),'351.25');
        assert.equal(sql("SELECT id||':'||sku FROM product_variants WHERE id='"+fixture.a.variant+"'"),identity);
        await page.goto(edit);
        const parent = new URLSearchParams(await payload(page.locator('#product-price').locator('xpath=ancestor::form')));
        parent.set('price','999.00');
        parent.set('pricing_mode','individual');
        assert.equal((await post(context,edit,parent)).status(),302);
        assert.equal(sql("SELECT price FROM product_variants WHERE id='"+fixture.a.variant+"'"),'351.25');
        await page.goto(origin+'/s/'+fixture.a.slug+'/products/test-product');
        await page.locator('[data-variant-choice="'+fixture.a.variant+'"]').click();
        assert.match(await page.locator('[data-variant-price]').innerText(),/351,25/);
        await page.getByRole('button',{name:'Добавить в корзину',exact:true}).click();
        await page.waitForURL(/\/cart/);
        assert.match(await page.locator('.cart-row > strong').innerText(),/351,25/);
        const foreign = await login(browser,fixture.b);
        assert.equal((await post(foreign.context,path,data)).status(),404);
        assert.equal(sql("SELECT price FROM product_variants WHERE id='"+fixture.a.variant+"'"),'351.25');
        const legacy = new URLSearchParams(data);
        legacy.delete('price'); legacy.set('price_adjustment','1.25');
        assert.equal((await post(context,path,legacy)).status(),302);
        assert.equal(sql("SELECT price FROM product_variants WHERE id='"+fixture.a.variant+"'"),'51.25');
        console.log('PASS owner final-price validation/save, IDs/SKU retained, parent independence, actual cart, foreign-store isolation and cached legacy form');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode=1; });
