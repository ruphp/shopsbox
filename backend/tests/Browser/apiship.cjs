const assert = require('node:assert/strict');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const qaRoot = 'C:/Users/perms/AppData/Local/ShopsBox/browser-qa';
const { chromium } = require(path.join(qaRoot, 'node_modules/playwright-core'));
const origin = 'http://127.0.0.1:18084';
const endpoint = origin + '/owner/store/delivery/apiship';
const compose = ['compose', '-p', 'shopsbox-crm-preview', '-f', 'backend/var/crm-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/checkout-fixture.php'], { encoding: 'utf8' }));
const sql = q => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-v', 'ON_ERROR_STOP=1', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', q], { encoding: 'utf8' }).trim();
async function login(browser, account) {
    const context = await browser.newContext();
    context.setDefaultTimeout(60000);
    await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    const page = await context.newPage();
    await page.goto(origin + '/auth/login');
    await page.locator('[name=email]').fill(account.email);
    await page.locator('[name=password]').fill('Workflow-local-2026!');
    await page.getByRole('button', { name: 'Войти', exact: true }).click();
    await page.waitForURL(origin + '/owner');
    return { context, page };
}
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const owner = await login(browser, fixture.a);
        const second = await login(browser, fixture.b);
        const page = owner.page;
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        const guest = await browser.newContext();
        assert.equal((await guest.request.get(endpoint, { maxRedirects: 0 })).status(), 302);
        assert.equal((await owner.context.request.get(endpoint + '?mode=invalid')).status(), 400);
        assert.equal((await page.goto(endpoint)).status(), 200);
        assert.equal(await page.locator('script[src^="https://"]').count(), 0);
        let token = await page.locator('.delivery-settings form [name=_token]').first().inputValue();
        const sentry = 'DO-NOT-LEAK-TEST-LIVE-SECRET';
        assert.equal((await owner.context.request.post(endpoint, { form: { _token: 'invalid', mode: 'test', action: 'connect' } })).status(), 403);
        const rejected = await owner.context.request.post(endpoint, { form: { _token: token, mode: 'test', action: 'connect', token: sentry, revision: '' } });
        assert.equal(rejected.status(), 422);
        assert.ok(!(await rejected.text()).includes(sentry));
        await new Promise(resolve => setTimeout(resolve, 5100));
        const connect = await owner.context.request.post(endpoint, { form: { _token: token, mode: 'test', action: 'connect', revision: '' }, maxRedirects: 0, timeout: 60000 });
        assert.equal(connect.status(), 303, await connect.text());
        assert.equal(sql("SELECT count(*) FROM store_shipping_connections WHERE store_id='" + fixture.a.store + "' AND mode='test' AND status='verified'"), '1');
        assert.equal(sql("SELECT count(*) FROM store_shipping_connections WHERE store_id='" + fixture.a.store + "' AND mode='live'"), '0');
        await page.goto(endpoint + '?mode=test');
        assert.ok((await page.locator('main').innerText()).includes('Доступ подтвержден'));
        const revision = await page.locator('[name=revision]').inputValue();
        assert.ok(sql("SELECT encrypted_token FROM store_shipping_connections WHERE store_id='" + fixture.a.store + "'").startsWith('v1:'));
        execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/shipping-storage-check.php', Buffer.from(JSON.stringify(fixture)).toString('base64')], { encoding: 'utf8' });
        assert.equal((await owner.context.request.post(endpoint, { form: { _token: token, mode: 'test', action: 'connect', revision: '' }, maxRedirects: 0 })).status(), 409);
        assert.equal((await second.context.request.get(endpoint + '?store_id=' + fixture.a.store)).status(), 200);
        assert.ok(!(await (await second.context.request.get(endpoint)).text()).includes(revision));
        const secondRole = sql("SELECT role_id FROM user_roles WHERE user_id='" + fixture.b.actor + "'");
        sql("UPDATE user_roles SET role_id=(SELECT id FROM roles WHERE code='platform_moderator' LIMIT 1) WHERE user_id='" + fixture.b.actor + "'");
        assert.equal((await second.context.request.get(endpoint)).status(), 403);
        sql("UPDATE user_roles SET role_id='" + secondRole + "' WHERE user_id='" + fixture.b.actor + "'");
        sql("UPDATE users SET status='blocked' WHERE id='" + fixture.b.actor + "'");
        assert.equal((await second.context.request.get(endpoint)).status(), 403);
        sql("UPDATE users SET status='active' WHERE id='" + fixture.b.actor + "'");

        const calcForm = page.locator('form').filter({ has: page.locator('[name=action][value=calculate]') });
        await calcForm.locator('[name=weightGrams]').fill('1000');
        await calcForm.locator('[name=lengthCm]').fill('20');
        await calcForm.locator('[name=widthCm]').fill('15');
        await calcForm.locator('[name=heightCm]').fill('10');
        await calcForm.locator('[name=assessedCost]').fill('100,00');
        const values = await calcForm.evaluate(f => Object.fromEntries(new FormData(f).entries()));
        assert.equal((await owner.context.request.post(endpoint, { form: { ...values, fromAddress: 'Private address must not be sent' } })).status(), 422);
        await calcForm.getByRole('button', { name: 'Рассчитать', exact: true }).click();
        await page.waitForLoadState('load');
        assert.ok(await page.locator('.apiship-rates article').count() > 0);
        assert.equal(await page.locator('script[src^="https://"]').count(), 0);
        await page.locator('.apiship-rates').scrollIntoViewIfNeeded();
        await page.screenshot({ path: path.join(qaRoot, 'apiship-rates.png') });
        sql("UPDATE store_shipping_connections SET last_requested_at=CURRENT_TIMESTAMP WHERE store_id='" + fixture.a.store + "'");
        const provider = await page.locator('select[name=provider] option').first().getAttribute('value');
        assert.equal((await owner.context.request.post(endpoint, { form: { _token: token, mode: 'test', action: 'points', city: 'Москва', provider } })).status(), 409);
        sql("UPDATE store_shipping_connections SET last_requested_at=CURRENT_TIMESTAMP - INTERVAL '4 seconds' WHERE store_id='" + fixture.a.store + "'");
        const points = await owner.context.request.post(endpoint, { form: { _token: token, mode: 'test', action: 'points', city: 'Москва', provider }, timeout: 60000 });
        assert.equal(points.status(), 200);
        assert.ok((await points.text()).includes('Пункты выдачи'));

        for (const width of [1440, 390, 320]) {
            await page.setViewportSize({ width, height: 950 });
            const response = await page.goto(endpoint + '?mode=live');
            assert.ok(response.headers()['cache-control'].includes('no-store'));
            assert.ok(response.headers()['content-security-policy'].includes("connect-src 'none'"));
            assert.equal(await page.locator('input[name=token]').inputValue(), '');
            const accept = page.locator('[data-cookie-accept]');
            if (await accept.isVisible()) await accept.click();
            await page.evaluate(() => { document.activeElement?.blur(); scrollTo(0, 0); });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Live form overflow at ' + width);
            await page.screenshot({ path: path.join(qaRoot, 'apiship-live-' + width + '.png'), fullPage: true });
            await page.goto(endpoint + '?mode=test');
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Test form overflow at ' + width);
            await page.screenshot({ path: path.join(qaRoot, 'apiship-test-' + width + '.png'), fullPage: true });
        }
        assert.equal((await owner.context.request.post(endpoint, { form: { _token: token, mode: 'live', action: 'connect', token: '', revision: '' } })).status(), 422);
        assert.equal((await owner.context.request.post(endpoint, { form: { _token: token, mode: 'test', action: 'disconnect', revision: 'invalid' } })).status(), 409);
        const disconnect = await owner.context.request.post(endpoint, { form: { _token: token, mode: 'test', action: 'disconnect', revision }, maxRedirects: 0 });
        assert.equal(disconnect.status(), 303);
        assert.equal(sql("SELECT count(*) FROM store_shipping_connections WHERE store_id='" + fixture.a.store + "'"), '0');
        assert.equal(sql("SELECT count(*) FROM customer_orders WHERE store_id='" + fixture.a.store + "'"), '0');
        assert.deepEqual(errors, []);
        console.log('PASS real HTTPS sandbox connect, calculator, points, encrypted database persistence, store and role isolation, mode separation, stale forms, throttle, disconnect and 320/390/1440px UI. No live credentials, orders or shipments created.');
    } finally {
        await browser.close();
    }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
