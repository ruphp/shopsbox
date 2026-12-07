const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium, firefox} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const docker = 'C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const origin = 'http://127.0.0.1:18102';
const out = path.resolve(__dirname, '../../var/pricing-modes');
fs.mkdirSync(out, {recursive: true});
const sql = query => execFileSync(docker, [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-v', 'ON_ERROR_STOP=1', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', query], {encoding: 'utf8'}).trim();
const payload = form => form.evaluate(node => new URLSearchParams(new FormData(node)).toString());
async function save(context, form) {
    const response = await context.request.post(await form.getAttribute('action'), {data: await payload(form), headers: {'Content-Type': 'application/x-www-form-urlencoded'}, maxRedirects: 0});
    assert.equal(response.status(), 302, await response.text());
    return response.headers().location;
}
(async () => {
    for (const engine of ['chrome', 'firefox']) {
        const browser = await (engine === 'chrome' ? chromium : firefox).launch({headless: true, executablePath: engine === 'chrome' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : path.resolve(__dirname, '../../var/firefox-1495-qa/firefox/firefox.exe')});
        try {
            for (const width of engine === 'chrome' ? [1440, 390, 320] : [390]) {
                const fixture = JSON.parse(execFileSync(docker, [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/variant-picker-fixture.php'], {encoding: 'utf8'})).a;
                const context = await browser.newContext({baseURL: origin, viewport: {width, height: 900}});
                await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
                const page = await context.newPage();
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                await page.goto('/auth/login');
                if (await page.locator('[data-cookie-accept]').isVisible()) await page.locator('[data-cookie-accept]').click();
                await page.locator('[name=email]').fill(fixture.email);
                await page.locator('[name=password]').fill('Workflow-local-2026!');
                await page.getByRole('button', {name: 'Войти', exact: true}).click();
                await page.waitForURL(origin + '/owner');
                await page.goto('/owner/products/new');
                await page.locator('#product-name').fill('Рыба сушёная');
                await page.locator('#product-slug').fill('fish-' + engine + '-' + width);
                await page.locator('#product-pricing-mode').selectOption('individual');
                assert.equal(await page.locator('#product-price').isVisible(), false);
                assert.equal(await page.locator('#product-price').isDisabled(), true);
                assert.equal(await page.locator('#product-price').getAttribute('required'), null);
                await page.locator('#product-sku').fill('FISH-' + engine + '-' + width);
                const created = await save(context, page.locator('form.owner-form'));
                await page.goto(created);
                assert.match(await page.locator('h1').innerText(), /Рыба/);
                assert.equal(await page.locator('#product-pricing-mode').inputValue(), 'individual');
                assert.equal(await page.getByLabel('Новое свойство варианта', {exact: true}).count(), 1);
                const edit = '/owner/products/' + fixture.product;
                await page.goto(edit);
                assert.equal(await page.locator('#product-price').isVisible(), false);
                assert.equal(await page.getByText('Название группы', {exact: true}).count(), 0);
                await page.locator('#product-pricing-mode').selectOption('shared');
                await page.locator('#product-price').fill('100');
                await save(context, page.locator('form.owner-form'));
                await page.goto(edit);
                const variant = () => page.locator('form[action$="/variants/' + fixture.variant + '"]');
                assert.equal(await variant().locator('[name=price]').inputValue(), '350.00');
                await variant().locator('[name=use_common_price]').check();
                assert.equal(await variant().locator('[name=price]').isDisabled(), true);
                await save(context, variant());
                assert.equal(sql("SELECT COALESCE(price::text,'inherit') FROM product_variants WHERE id='" + fixture.variant + "'"), 'inherit');
                await page.goto(edit);
                await page.locator('#product-price').fill('120');
                await save(context, page.locator('form.owner-form'));
                await page.goto('/s/' + fixture.slug + '/products/test-product');
                await page.locator('[data-variant-choice="' + fixture.variant + '"]').click();
                assert.match(await page.locator('[data-variant-price]').innerText(), /120,00/);
                await page.goto(edit);
                const other = page.locator('form[action$="/variants/' + fixture.gift + '"]');
                await other.locator('[name=price]').fill('0');
                await save(context, other);
                await page.goto(edit);
                await page.locator('#product-pricing-mode').selectOption('individual');
                assert.equal(await page.locator('#product-price').isVisible(), false);
                await save(context, page.locator('form.owner-form'));
                assert.equal(sql("SELECT price FROM product_variants WHERE id='" + fixture.variant + "'"), '120.00');
                assert.equal(sql("SELECT price FROM product_variants WHERE id='" + fixture.gift + "'"), '0.00');
                await page.goto(edit);
                assert.equal(await page.locator('[name=use_common_price]').count(), 0);
                assert.equal(await variant().locator('[name=price]').inputValue(), '120.00');
                await page.locator('#variants').scrollIntoViewIfNeeded();
                await page.screenshot({path: path.join(out, engine + '-' + width + '.png')});
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                sql("UPDATE product_variants SET active=FALSE WHERE product_id='" + fixture.product + "'");
                await page.goto('/s/' + fixture.slug + '/products/test-product');
                assert.match(await page.locator('[data-variant-price]').innerText(), /Нет доступных вариантов/);
                assert.equal(await page.getByRole('button', {name: 'Добавить в корзину', exact: true}).count(), 0);
                assert.deepEqual(errors, []);
                await context.close();
                console.log('PASS pricing modes/property labels/new individual/shared inheritance/zero/materialization/unavailable', engine, width);
            }
        } finally { await browser.close(); }
    }
})().catch(error => {console.error(error); process.exitCode = 1;});
