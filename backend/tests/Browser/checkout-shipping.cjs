const assert = require('node:assert/strict');
const path = require('node:path');
const { execFileSync, execFile } = require('node:child_process');
const { promisify } = require('node:util');
const qaRoot = 'C:/Users/perms/AppData/Local/ShopsBox/browser-qa';
const { chromium } = require(path.join(qaRoot, 'node_modules/playwright-core'));
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18085';
const compose = ['compose', '-p', process.env.SHOPSBOX_QA_PROJECT || 'shopsbox-crm-preview', '-f', process.env.SHOPSBOX_QA_COMPOSE || 'backend/var/crm-preview.compose.yaml'];
const qaContainer = process.env.SHOPSBOX_QA_CONTAINER || 'shopsbox-shipping-checkout-qa';
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', '-e', 'DATABASE_URL=postgresql://shopsbox:workflow-local-only@postgres:5432/shopsbox_workflow_test?serverVersion=16&charset=utf8', 'backend', 'php', 'tests/Support/checkout-shipping-fixture.php'], { encoding: 'utf8' }));
const sql = q => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-v', 'ON_ERROR_STOP=1', '-U', 'shopsbox', '-d', 'shopsbox_workflow_test', '-c', q], { encoding: 'utf8' }).trim();
const order = id => JSON.parse(sql("SELECT row_to_json(o) FROM customer_orders o WHERE id='" + id + "'"));
const root = origin + '/s/' + fixture.a.slug;
const parcelUrl = origin + '/owner/store/delivery/parcels';
const wait = () => new Promise(resolve => setTimeout(resolve, 3200));
const formData = locator => locator.evaluate(f => Object.fromEntries(new FormData(f).entries()));
async function context(browser) {
    const c = await browser.newContext();
    c.setDefaultTimeout(30000);
    await c.route('**/*', route => {
        const u = new URL(route.request().url());
        return u.origin === origin || u.hostname.endsWith('.shopsbox.local') ? route.continue() : route.abort();
    });
    return c;
}
async function login(browser, account) {
    const c = await context(browser);
    const p = await c.newPage();
    await p.goto(origin + '/auth/login');
    const accept = p.locator('[data-cookie-accept]');
    if (await accept.isVisible()) await accept.click();
    await p.locator('[name=email]').fill(account.email);
    await p.locator('[name=password]').fill('Workflow-local-2026!');
    await p.getByRole('button', { name: 'Войти', exact: true }).click();
    await p.waitForURL(origin + '/owner');
    return { c, p };
}
async function cart(c, base = root) {
    const p = await c.newPage();
    assert.equal((await p.goto(base + '/products/test-product')).status(), 200);
    const token = await p.locator('.add-to-cart [name=_token]').inputValue();
    if (new URL(base).hostname === '127.0.0.1') {
        await c.request.post(base + '/cart/add', { form: { _token: token, product_id: fixture.a.product, variant_id: fixture.a.variant, quantity: 2 } });
    } else {
        const accept = p.locator('[data-cookie-accept]');
        if (await accept.isVisible()) await accept.click();
        await p.locator('.add-to-cart [name=quantity]').fill('2');
        await p.locator('.add-to-cart [name=variant_id]').selectOption(fixture.a.variant);
        await p.locator('.add-to-cart button[type=submit]').click();
        await p.waitForURL(base + '/cart');
    }
    assert.equal((await p.goto(base + '/cart')).status(), 200);
    const accept = p.locator('[data-cookie-accept]');
    if (await accept.isVisible()) await accept.click();
    return p;
}
async function buyerData(p) {
    await p.locator('[name=customer_name]').fill('Покупатель QA');
    await p.locator('[name=customer_email]').fill('buyer@example.test');
    await p.locator('[name=customer_phone]').fill('+79990000000');
}
async function choose(p) {
    const value = await p.locator('[name=delivery_method] option[value^="apiship:"]').first().getAttribute('value');
    assert.ok(value);
    await p.locator('[name=delivery_method]').selectOption(value);
    await buyerData(p);
    return { value, id: value.slice(8), form: await formData(p.locator('.checkout-form')) };
}
async function calculateDoor(p, address = 'Пермь, Тестовая улица, 10') {
    await wait();
    await p.locator('.cart-shipping-form [name=target]').selectOption('door');
    await p.locator('.cart-shipping-form [name=address]').fill(address);
    await p.getByRole('button', { name: 'Рассчитать доставку', exact: true }).click();
    await p.waitForLoadState('load');
}
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true, args: ['--host-resolver-rules=MAP *.shopsbox.local 127.0.0.1'] });
    const errors = [];
    try {
        const guest = await context(browser);
        assert.equal((await guest.request.get(parcelUrl, { maxRedirects: 0 })).status(), 302);
        const owner = await login(browser, fixture.a);
        const second = await login(browser, fixture.b);
        console.log('PASS authenticated test accounts');
        const p = owner.p;
        p.on('pageerror', e => errors.push(e.message));
        assert.equal((await p.goto(parcelUrl)).status(), 200);
        const settingsForm = () => p.locator('form').filter({ has: p.locator('[name=action][value=settings]') });
        const old = await formData(settingsForm());
        assert.equal((await owner.c.request.post(parcelUrl, { form: { ...old, _token: 'invalid' } })).status(), 403);
        await settingsForm().locator('[name=fromAddress]').fill('Москва, Тестовая улица, 1');
        await settingsForm().locator('[name=enabled]').check();
        await settingsForm().getByRole('button', { name: 'Сохранить', exact: true }).click();
        await p.waitForLoadState('load');
        const stale = await owner.c.request.post(parcelUrl, { form: { ...old, enabled: '1', fromAddress: 'Москва, старый адрес 1' } });
        assert.equal(stale.status(), 422);
        const buyer = await context(browser);
        const checkoutPage = await cart(buyer);
        checkoutPage.on('pageerror', e => errors.push(e.message));
        assert.ok((await checkoutPage.locator('main').innerText()).includes('не указал упаковку'));
        await p.locator('.parcel-product summary').first().click();
        const profile = p.locator('.parcel-product form').first();
        await profile.locator('[name=kind]').selectOption('physical');
        for (const [name, value] of Object.entries({ weightGrams: '1000', lengthCm: '20', widthCm: '15', heightCm: '10' })) await profile.locator('[name=' + name + ']').fill(value);
        const profileData = await formData(profile);
        assert.equal((await owner.c.request.post(parcelUrl, { form: { ...profileData, weightGrams: '1.5' } })).status(), 422);
        await profile.getByRole('button', { name: 'Сохранить товар', exact: true }).click();
        await p.waitForLoadState('load');
        console.log('PASS package configuration UI');
        await second.p.goto(parcelUrl + '?store_id=' + fixture.a.store);
        assert.equal(await second.p.locator('[name=fromAddress]').inputValue(), '');
        const secondForm = await formData(second.p.locator('form').filter({ has: second.p.locator('[name=action][value=settings]') }));
        assert.equal((await second.c.request.post(parcelUrl, { form: { ...secondForm, action: 'profile', item_key: fixture.a.product + ':' + fixture.a.variant, kind: 'digital' } })).status(), 422);
        sql("UPDATE users SET status='blocked' WHERE id='" + fixture.b.actor + "'");
        assert.equal((await second.c.request.get(parcelUrl)).status(), 403);
        sql("UPDATE users SET status='active' WHERE id='" + fixture.b.actor + "'");
        await checkoutPage.goto(root + '/cart');
        assert.equal(await checkoutPage.locator('script[src^="https://"]').count(), 0);
        assert.equal((await buyer.request.post(root + '/cart/shipping', { form: { _token: 'invalid', action: 'calculate' } })).status(), 403);
        await calculateDoor(checkoutPage);
        const selected = await choose(checkoutPage);
        console.log('PASS door tariff calculation UI');
        assert.equal((await checkoutPage.locator('[data-checkout-total]').innerText()).replace(/\s/g, ''), '2750,50₽');
        const stranger = await context(browser);
        const strangeCart = await cart(stranger);
        await buyerData(strangeCart);
        const stolen = await stranger.request.post(root + '/checkout', { form: { ...await formData(strangeCart.locator('.checkout-form')), delivery_method: selected.value }, maxRedirects: 0 });
        assert.equal(stolen.status(), 422);
        assert.ok((await stolen.text()).includes('Расчет доставки устарел'));
        sql("UPDATE store_shipping_offers SET expires_at=CURRENT_TIMESTAMP - INTERVAL '1 second' WHERE id='" + selected.id + "'");
        const expired = await buyer.request.post(root + '/checkout', { form: selected.form, maxRedirects: 0 });
        assert.equal(expired.status(), 422);
        sql("UPDATE store_shipping_offers SET expires_at=CURRENT_TIMESTAMP + INTERVAL '15 minutes' WHERE id='" + selected.id + "'");
        const submit = await buyer.request.post(root + '/checkout', { form: { ...selected.form, delivery_price_minor: '0', total_minor: '1', delivery_address: 'Подмененный адрес' }, maxRedirects: 0 });
        assert.equal(submit.status(), 303, await submit.text());
        const id = submit.headers().location.split('/').pop();
        const saved = order(id);
        assert.equal(saved.total_minor, 275050);
        assert.equal(saved.delivery_price_minor, 35050);
        assert.equal(saved.delivery_address, 'Пермь, Тестовая улица, 10');
        assert.equal(saved.shipping_snapshot.tariffId, '123');
        assert.equal(saved.shipping_snapshot.carrier, 'cdek');
        assert.equal(saved.shipping_snapshot.places.length, 2);
        assert.ok(!JSON.stringify(saved.shipping_snapshot).includes('qa-checkout-only-live-token'));
        assert.equal((await guest.request.get(origin + submit.headers().location)).status(), 404);
        sql("UPDATE store_shipping_offers SET expires_at=CURRENT_TIMESTAMP - INTERVAL '1 second' WHERE id='" + selected.id + "'");
        const retry = await buyer.request.post(root + '/checkout', { form: selected.form, maxRedirects: 0 });
        assert.equal(retry.status(), 303);
        assert.equal(retry.headers().location, submit.headers().location);
        assert.equal(sql("SELECT count(*) FROM customer_orders WHERE store_id='" + fixture.a.store + "'"), '1');
        await checkoutPage.goto(origin + submit.headers().location);
        assert.ok((await checkoutPage.locator('main').innerText()).includes('2-4 календарных дней'));

        const pointBuyer = await context(browser);
        const pointPage = await cart(pointBuyer);
        await wait();
        await pointPage.locator('[name=target]').selectOption('point');
        await pointPage.locator('[name=city]').fill('Пермь');
        await pointPage.getByRole('button', { name: 'Найти пункты', exact: true }).click();
        await pointPage.waitForLoadState('load');
        await pointPage.locator('[name=point_id]').selectOption('42');
        await wait();
        await pointPage.getByRole('button', { name: 'Рассчитать доставку', exact: true }).click();
        await pointPage.waitForLoadState('load');
        const pointChoice = await choose(pointPage);
        const pointSubmit = await pointBuyer.request.post(root + '/checkout', { form: { ...pointChoice.form, point_id: '999', delivery_address: 'Fake point address' }, maxRedirects: 0 });
        assert.equal(pointSubmit.status(), 303, await pointSubmit.text());
        const pointId = pointSubmit.headers().location.split('/').pop();
        assert.equal(order(pointId).shipping_snapshot.point.id, '42');
        assert.equal(order(pointId).delivery_price_minor, 25000);
        await pointPage.goto(origin + pointSubmit.headers().location);
        assert.ok((await pointPage.locator('main').innerText()).includes('ПВЗ Тестовый (42)'));
        await owner.p.goto(origin + '/owner/orders');
        assert.ok((await owner.p.locator('main').innerText()).includes('ПВЗ Тестовый (42)'));

        const parallelPage = await cart(await context(browser));
        await calculateDoor(parallelPage);
        const parallelChoice = await choose(parallelPage);
        const parallelInput = Buffer.from(JSON.stringify({ ...fixture.a, checkoutKey: parallelChoice.form.checkout_key,
            signature: sql("SELECT cart_signature FROM store_shipping_offers WHERE id='" + parallelChoice.id + "'"), offerId: parallelChoice.id,
            sessionHash: sql("SELECT session_hash FROM store_shipping_offers WHERE id='" + parallelChoice.id + "'") })).toString('base64');
        const workers = await Promise.all([1, 2].map(() => promisify(execFile)('docker', ['exec', '-w', '/app/backend', qaContainer, 'php', 'tests/Support/checkout-shipping-concurrency-worker.php', parallelInput], { encoding: 'utf8' })));
        const concurrent = workers.map(w => JSON.parse(w.stdout));
        assert.equal(concurrent[0].id, concurrent[1].id);
        assert.equal(concurrent[0].total, 275050);
        assert.equal(sql("SELECT count(*) FROM customer_orders WHERE store_id='" + fixture.a.store + "' AND checkout_key='" + parallelChoice.form.checkout_key + "'"), '1');

        const preview = await cart(await context(browser));
        await calculateDoor(preview);
        const previewChoice = await choose(preview);
        const previewContext = preview.context();
        const config = JSON.parse(sql("SELECT configuration FROM store_checkout_shipping WHERE store_id='" + fixture.a.store + "'"));
        sql("UPDATE store_checkout_shipping SET revision='11111111-1111-4111-8111-111111111111' WHERE store_id='" + fixture.a.store + "'");
        assert.equal((await previewContext.request.post(root + '/checkout', { form: previewChoice.form, maxRedirects: 0 })).status(), 422);
        await calculateDoor(preview, 'Пермь, сбой API 1');
        assert.ok((await preview.locator('main').innerText()).includes('ApiShip не смог выполнить запрос'));
        assert.ok(!(await preview.content()).includes('private provider error'));
        await calculateDoor(preview);
        await choose(preview);
        for (const width of [1440, 390, 320]) {
            await preview.setViewportSize({ width, height: 950 });
            const accept = preview.locator('[data-cookie-accept]');
            if (await accept.isVisible()) await accept.click();
            await preview.evaluate(() => { document.activeElement?.blur(); scrollTo(0, 0); });
            assert.ok(await preview.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Cart overflow at ' + width);
            await preview.screenshot({ path: path.join(qaRoot, 'checkout-shipping-' + width + '.png'), fullPage: true });
            await p.setViewportSize({ width, height: 950 });
            await p.goto(parcelUrl);
            await p.locator('.parcel-product summary').first().click();
            const ownerAccept = p.locator('[data-cookie-accept]');
            if (await ownerAccept.isVisible()) await ownerAccept.click();
            assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Parcel settings overflow at ' + width);
            await p.screenshot({ path: path.join(qaRoot, 'shipping-parcels-' + width + '.png'), fullPage: true });
        }
        const hostContext = await context(browser);
        const hostBase = 'http://' + fixture.a.slug + '.shopsbox.local:' + new URL(origin).port;
        const hostPage = await cart(hostContext, hostBase);
        await calculateDoor(hostPage);
        const hostChoice = await choose(hostPage);
        await hostPage.locator('.checkout-form button[type=submit]').click();
        await hostPage.waitForURL(hostBase + '/orders/**');
        assert.equal(order(hostPage.url().split('/').pop()).delivery_method, 'apiship');
        sql("DELETE FROM store_shipping_connections WHERE store_id='" + fixture.a.store + "'");
        const disconnected = await previewContext.request.post(root + '/checkout', { form: (await choose(preview)).form, maxRedirects: 0 });
        assert.equal(disconnected.status(), 422);
        assert.equal((await buyer.request.get(origin + submit.headers().location)).status(), 200);
        assert.equal(order(id).total_minor, 275050);
        assert.equal(order(pointId).shipping_snapshot.point.id, '42');
        sql("DELETE FROM products WHERE id='" + fixture.a.product + "'");
        assert.equal((await buyer.request.get(origin + submit.headers().location)).status(), 200);
        assert.equal(order(pointId).shipping_snapshot.point.id, '42');
        assert.deepEqual(errors, []);
        console.log('PASS owner packaging setup, stale forms, CSRF and role/store isolation; door and exact PVZ checkout; server pricing, private expiring offers, session isolation, immutable snapshots, retries, settings invalidation, disconnect, API failure, subdomain and 320/390/1440px. No real API calls or shipments.');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
