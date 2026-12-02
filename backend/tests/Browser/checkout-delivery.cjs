const assert = require('node:assert/strict');
const { execFileSync, execFile } = require('node:child_process');
const { promisify } = require('node:util');
const crypto = require('node:crypto');
const path = require('node:path');
const qaRoot = 'C:/Users/perms/AppData/Local/ShopsBox/browser-qa';
const { chromium } = require(path.join(qaRoot, 'node_modules/playwright-core'));
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18084';
const port = new URL(origin).port;
const compose = ['compose', '-p', process.env.SHOPSBOX_QA_PROJECT || 'shopsbox-crm-preview', '-f', process.env.SHOPSBOX_QA_COMPOSE || 'backend/var/crm-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/checkout-fixture.php'], { encoding: 'utf8' }));
const sql = query => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-v', 'ON_ERROR_STOP=1', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', query], { encoding: 'utf8' }).trim();
const row = id => JSON.parse(sql("SELECT row_to_json(o) FROM customer_orders o WHERE id='" + id + "'"));
const count = () => Number(sql("SELECT count(*) FROM customer_orders WHERE store_id IN ('" + fixture.a.store + "','" + fixture.b.store + "')"));

async function context(browser) {
    const c = await browser.newContext();
    await c.route('**/*', route => {
        const u = new URL(route.request().url());
        return (u.origin === origin || (u.hostname.endsWith('.shopsbox.local') && u.port === port)) ? route.continue() : route.abort();
    });
    return c;
}
async function owner(browser, account) {
    const c = await context(browser);
    const p = await c.newPage();
    await p.goto(origin + '/auth/login');
    await p.locator('[name=email]').fill(account.email);
    await p.locator('[name=password]').fill('Workflow-local-2026!');
    await p.getByRole('button', { name: 'Войти', exact: true }).click();
    await p.waitForURL(origin + '/owner');
    return { c, p };
}
async function cart(c, account, quantity = 2) {
    const p = await c.newPage();
    const root = origin + '/s/' + account.slug;
    assert.equal((await p.goto(root + '/products/test-product')).status(), 200);
    const token = await p.locator('.add-to-cart [name=_token]').inputValue();
    assert.equal((await c.request.post(root + '/cart/add', { form: { _token: token, product_id: 'invalid', quantity: 1 }, maxRedirects: 0 })).status(), 400);
    assert.equal((await c.request.post(root + '/cart/add', { form: { _token: token, product_id: account.product, variant_id: account.variant, quantity }, maxRedirects: 0 })).status(), 302);
    assert.equal((await p.goto(root + '/cart')).status(), 200);
    await p.locator('[name=customer_name]').fill('Покупатель QA');
    await p.locator('[name=customer_email]').fill('buyer@example.test');
    await p.locator('[name=customer_phone]').fill('+79990000000');
    return p;
}
const payload = p => p.locator('.checkout-form').evaluate(form => Object.fromEntries(new FormData(form).entries()));
const post = (c, account, form) => c.request.post(origin + '/s/' + account.slug + '/checkout', { form, maxRedirects: 0 });
const idFrom = r => r.headers().location.split('/').pop();

async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true, args: ['--host-resolver-rules=MAP *.shopsbox.local 127.0.0.1'] });
    const errors = [];
    browser.on('page', p => p.on('pageerror', e => errors.push(e.message)));
    try {
        const aOwner = await owner(browser, fixture.a);
        const bOwner = await owner(browser, fixture.b);
        assert.equal((await aOwner.p.goto(origin + '/owner/store/delivery')).status(), 200);
        const settings = await aOwner.p.locator('.delivery-settings form').evaluate(f => Object.fromEntries(new FormData(f).entries()));
        assert.equal((await aOwner.c.request.post(origin + '/owner/store/delivery', { form: { ...settings, _token: 'invalid' } })).status(), 403);
        assert.equal((await aOwner.c.request.post(origin + '/owner/store/delivery', { form: { ...settings, courierPrice: '-1' } })).status(), 422);
        assert.equal((await aOwner.c.request.post(origin + '/owner/store/delivery', { form: { ...settings, store_id: fixture.b.store, courierPrice: '350,00' }, maxRedirects: 0 })).status(), 303);
        assert.equal(sql("SELECT configuration->>'courierPriceMinor' FROM store_delivery_settings WHERE store_id='" + fixture.b.store + "'"), '35000');
        const guest = await context(browser);
        assert.equal((await guest.request.get(origin + '/owner/store/delivery', { maxRedirects: 0 })).status(), 302);
        sql("UPDATE users SET status='blocked' WHERE id='" + fixture.b.actor + "'");
        assert.equal((await bOwner.c.request.get(origin + '/owner/store/delivery')).status(), 403);
        sql("UPDATE users SET status='active' WHERE id='" + fixture.b.actor + "'");

        const buyer = await context(browser);
        const page = await cart(buyer, fixture.a);
        page.on('pageerror', e => errors.push(e.message));
        await page.locator('[name=delivery_method]').selectOption('courier');
        await page.locator('[name=delivery_address]').fill('Пермь, тестовая улица 10');
        const firstPayload = { ...await payload(page), total_minor: '1', delivery_price_minor: '0', store_id: fixture.b.store };
        assert.equal((await post(buyer, fixture.a, { ...firstPayload, checkout_key: 'a'.repeat(64) })).status(), 422);
        assert.equal(count(), 0);
        sql("UPDATE products SET price=1100.00 WHERE id='" + fixture.a.product + "'");
        const stale = await post(buyer, fixture.a, firstPayload);
        assert.equal(stale.status(), 422);
        assert.ok((await stale.text()).includes('Состав или цена корзины изменились'));
        assert.equal(count(), 0);
        await page.goto(origin + '/s/' + fixture.a.slug + '/cart');
        await page.locator('[name=customer_name]').fill('Покупатель QA');
        await page.locator('[name=customer_email]').fill('buyer@example.test');
        await page.locator('[name=customer_phone]').fill('+79990000000');
        await page.locator('[name=delivery_method]').selectOption('courier');
        await page.locator('[name=delivery_address]').fill('Пермь, тестовая улица 10');
        const form = { ...await payload(page), total_minor: '1', delivery_price_minor: '0' };
        const submitted = await post(buyer, fixture.a, form);
        assert.equal(submitted.status(), 303, await submitted.text());
        const orderId = idFrom(submitted);
        assert.equal(count(), 1);
        assert.equal(row(orderId).total_minor, 295000);
        assert.equal(row(orderId).items_total_minor, 260000);
        assert.equal(row(orderId).delivery_price_minor, 35000);
        const retry = await post(buyer, fixture.a, form);
        assert.equal(retry.status(), 303);
        assert.equal(idFrom(retry), orderId);
        assert.equal(count(), 1);
        assert.equal((await post(buyer, fixture.a, { ...form, customer_name: 'Подмена' })).status(), 422);
        assert.equal(count(), 1);
        await cart(buyer, fixture.a, 1);
        assert.equal(idFrom(await post(buyer, fixture.a, form)), orderId);
        assert.ok((await (await buyer.request.get(origin + '/s/' + fixture.a.slug + '/cart')).text()).includes('value="1"'));
        const receiptUrl = origin + submitted.headers().location;
        assert.equal((await guest.request.get(receiptUrl)).status(), 404);
        assert.equal((await buyer.request.get(origin + '/s/' + fixture.b.slug + '/orders/' + orderId)).status(), 404);
        assert.ok((await buyer.request.get(receiptUrl)).headers()['cache-control'].includes('no-store'));
        sql("UPDATE products SET price=9999.00, name='Changed product' WHERE id='" + fixture.a.product + "'");
        sql("UPDATE product_variants SET price_adjustment=5000.00, name='Changed variant' WHERE id='" + fixture.a.variant + "'");
        assert.equal((await aOwner.c.request.post(origin + '/owner/store/delivery', { form: { ...settings, courierPrice: '900.00' }, maxRedirects: 0 })).status(), 303);
        await page.goto(receiptUrl);
        assert.ok((await page.locator('main').innerText()).includes('Тестовый товар'));
        assert.ok((await page.locator('main').innerText()).includes('Большой'));
        assert.equal(row(orderId).delivery_price_minor, 35000);
        assert.equal(row(orderId).total_minor, 295000);
        assert.equal(sql("SELECT unit_price_minor FROM customer_order_items WHERE order_id='" + orderId + "'"), '130000');
        sql("UPDATE stores SET default_currency='USD' WHERE id='" + fixture.a.store + "'");
        await page.goto(receiptUrl);
        assert.ok((await page.locator('.order-success').innerText()).includes('₽'));
        assert.ok(!(await page.locator('.order-success').innerText()).includes('USD'));
        sql("UPDATE stores SET default_currency='RUB' WHERE id='" + fixture.a.store + "'");

        const bBuyer = await context(browser);
        const freeCart = await cart(bBuyer, fixture.b, 3);
        await freeCart.locator('[name=delivery_method]').selectOption('courier');
        assert.equal((await post(bBuyer, fixture.b, await payload(freeCart))).status(), 422);
        await freeCart.locator('[name=delivery_address]').fill('Пермь, тестовая улица 20');
        const free = await post(bBuyer, fixture.b, await payload(freeCart));
        assert.equal(free.status(), 303);
        assert.equal(row(idFrom(free)).delivery_price_minor, 0);
        assert.equal(row(idFrom(free)).total_minor, 360000);
        const quoteCart = await cart(bBuyer, fixture.b, 1);
        await quoteCart.locator('[name=delivery_method]').selectOption('quote');
        const quote = await post(bBuyer, fixture.b, { ...await payload(quoteCart), delivery_price_minor: '0' });
        assert.equal(quote.status(), 303);
        assert.equal(row(idFrom(quote)).delivery_price_minor, null);
        assert.equal(row(idFrom(quote)).total_minor, 120000);
        await quoteCart.goto(origin + quote.headers().location);
        assert.ok((await quoteCart.locator('main').innerText()).includes('Стоимость товаров без доставки'));

        const parallelKey = crypto.randomBytes(32).toString('hex');
        const encoded = Buffer.from(JSON.stringify({ ...fixture.b, checkoutKey: parallelKey })).toString('base64');
        const workers = await Promise.all([1, 2].map(() => promisify(execFile)('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/checkout-concurrency-worker.php', encoded], { encoding: 'utf8' })));
        const parallel = workers.map(w => JSON.parse(w.stdout));
        assert.equal(parallel[0].id, parallel[1].id);
        assert.equal(sql("SELECT count(*) FROM customer_orders WHERE store_id='" + fixture.b.store + "' AND checkout_key='" + parallelKey + "'"), '1');
        assert.equal(row(parallel[0].id).delivery_price_minor, 0);
        assert.equal(row(parallel[0].id).delivery_address, 'Пермь, тестовый пункт 1');

        const hostBuyer = await context(browser);
        const hostPage = await hostBuyer.newPage();
        hostPage.on('pageerror', e => errors.push(e.message));
        const hostOrigin = 'http://' + fixture.b.slug + '.shopsbox.local:' + port;
        assert.equal((await hostPage.goto(hostOrigin + '/products/test-product')).status(), 200);
        await hostPage.locator('.add-to-cart [name=quantity]').fill('1');
        await hostPage.locator('.add-to-cart [name=variant_id]').selectOption(fixture.b.variant);
        await hostPage.locator('.add-to-cart button[type=submit]').click();
        await hostPage.waitForURL(hostOrigin + '/cart');
        await hostPage.locator('[name=customer_name]').fill('Host buyer');
        await hostPage.locator('[name=customer_email]').fill('buyer@example.test');
        await hostPage.locator('[name=customer_phone]').fill('+79990000000');
        await hostPage.locator('[name=delivery_method]').selectOption('pickup');
        await hostPage.locator('.checkout-form button[type=submit]').click();
        await hostPage.waitForURL(hostOrigin + '/orders/**');
        assert.ok((await hostPage.locator('main').innerText()).includes('Заказ принят'));
        assert.equal(row(hostPage.url().split('/').pop()).delivery_method, 'pickup');
        assert.equal(await hostPage.locator('script[src^="https://"]').count(), 0);

        const preview = await cart(await context(browser), fixture.b, 1);
        preview.on('pageerror', e => errors.push(e.message));
        for (const width of [1440, 390, 320]) {
            await preview.setViewportSize({ width, height: 950 });
            await preview.evaluate(() => { document.activeElement?.blur(); scrollTo(0, 0); });
            const accept = preview.locator('[data-cookie-accept]');
            if (await accept.isVisible()) await accept.click();
            assert.ok(await preview.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Cart overflow at ' + width);
            await preview.screenshot({ path: path.join(qaRoot, 'checkout-delivery-' + width + '.png'), fullPage: true });
            await aOwner.p.setViewportSize({ width, height: 950 });
            await aOwner.p.goto(origin + '/owner/store/delivery');
            await aOwner.p.locator('.delivery-provider-guide summary').first().click();
            assert.equal(await aOwner.p.locator('.delivery-provider-guide[open]').count(), 1);
            const ownerAccept = aOwner.p.locator('[data-cookie-accept]');
            if (await ownerAccept.isVisible()) await ownerAccept.click();
            await aOwner.p.evaluate(() => { document.activeElement?.blur(); scrollTo(0, 0); });
            assert.ok(await aOwner.p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Settings overflow at ' + width);
            await aOwner.p.screenshot({ path: path.join(qaRoot, 'owner-delivery-' + width + '.png'), fullPage: true });
        }
        sql("DELETE FROM products WHERE id='" + fixture.a.product + "'");
        assert.equal((await buyer.request.get(receiptUrl)).status(), 200);
        assert.equal(idFrom(await post(buyer, fixture.a, form)), orderId);
        assert.deepEqual(errors, []);
        console.log('PASS checkout replay/concurrent persistence, frozen variant prices and delivery, changed-price confirmation, server totals, private receipts, preserved new cart, free threshold, unresolved quotes, scoped owner settings and CSRF.');
        console.log('PASS subdomain checkout/receipt and 1440/390/320px cart and delivery settings. Local owner: ' + fixture.a.email);
    } finally {
        await browser.close();
    }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
