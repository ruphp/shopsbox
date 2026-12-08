const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium, firefox} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const docker = 'C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const origin = 'http://127.0.0.1:18102';
const out = path.resolve(__dirname, '../../var/starter-content');
fs.mkdirSync(out, {recursive: true});
const sql = query => execFileSync(docker, ['exec', 'shopsbox-catalog-verify-postgres-1', 'psql', '-XAtq', '-v', 'ON_ERROR_STOP=1', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', query], {encoding: 'utf8'}).trim();
const fixture = () => JSON.parse(execFileSync(docker, ['exec', 'shopsbox-catalog-verify-backend-1', 'php', 'tests/Support/starter-content-fixture.php'], {encoding: 'utf8'}));
async function login(browser, account, width) {
    const context = await browser.newContext({baseURL: origin, viewport: {width, height: 1000}});
    await context.addInitScript(id => localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off'), account.store);
    await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    const page = await context.newPage();
    await page.goto('/auth/login');
    if (await page.locator('[data-cookie-accept]').isVisible()) await page.locator('[data-cookie-accept]').click();
    await page.locator('[name=email]').fill(account.email);
    await page.locator('[name=password]').fill('Workflow-local-2026!');
    await page.getByRole('button', {name: 'Войти', exact: true}).click();
    await page.waitForURL('**/owner');
    return {context, page};
}
(async () => {
    for (const engine of ['chrome', 'firefox']) {
        const browser = await (engine === 'chrome' ? chromium : firefox).launch({headless: true, executablePath: engine === 'chrome' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : path.resolve(__dirname, '../../var/firefox-1495-qa/firefox/firefox.exe')});
        try {
            for (const width of engine === 'chrome' ? [1440, 390, 320] : [390]) {
                const f = fixture(), {context, page} = await login(browser, f.new, width), errors = [];
                page.on('pageerror', error => errors.push(error.message));
                const initial = sql(`SELECT theme_settings::text FROM stores WHERE id='${f.new.store}'`);
                assert.equal(await page.locator('.launch-step.is-done').count(), 0);
                assert.deepEqual(await page.locator('.launch-step').evaluateAll(nodes => nodes.map(node => node.id)), ['launch-details', 'launch-appearance', 'launch-products', 'launch-publication']);
                assert.ok((await page.locator('.launch-guide-heading').innerText()).includes('0 из 4'));
                await page.screenshot({path: path.join(out, `${engine}-${width}-steps.png`), fullPage: true});
                await page.goto('/owner/products');
                assert.equal(await page.locator('.owner-row').count(), 4);
                assert.equal(await page.getByText('Пример', {exact: true}).count(), 4);
                await page.goto('/s/' + f.new.slug + '/preview');
                assert.equal(await page.locator('section[data-storefront-section]').count(), 5);
                assert.equal(await page.locator('[data-card-purchase]').count(), 4);
                for (const image of await page.locator('img[src^="/assets/demo/"]').all()) await image.scrollIntoViewIfNeeded();
                await page.waitForFunction(() => [...document.querySelectorAll('img[src^="/assets/demo/"]')].every(image => image.complete && image.naturalWidth > 0));
                assert.ok(await page.locator('img[src^="/assets/demo/"]').evaluateAll(images => images.length === 4 && images.every(image => image.complete && image.naturalWidth > 0)));
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                assert.ok((await page.locator('head meta[name=robots]').getAttribute('content')).includes('noindex'));
                await page.evaluate(() => scrollTo(0, 0));
                await page.screenshot({path: path.join(out, `${engine}-${width}-preview.png`), fullPage: true});
                const product = f.new.products.find(item => item.pricing_mode === 'individual');
                await page.goto(`/s/${f.new.slug}/preview/products/${product.slug}`);
                assert.equal(await page.locator('.add-to-cart').count(), 1);
                assert.equal(await page.locator('.add-to-cart option').count(), 3);
                await page.goto('/owner/store/appearance');
                await page.waitForFunction(() => document.querySelector('[data-appearance-editor]')?.dataset.navigationReady === '1');
                const canvas = page.frameLocator('[data-appearance-frame]');
                await canvas.locator('[data-card-purchase]').first().waitFor();
                assert.equal(await canvas.locator('[data-card-purchase]').count(), 4);
                assert.ok(await canvas.locator('.storefront-shell').evaluate(el => el.ownerDocument.documentElement.scrollWidth <= el.ownerDocument.defaultView.innerWidth + 1));
                assert.equal(sql(`SELECT theme_settings::text FROM stores WHERE id='${f.new.store}'`), initial, 'Read-only visits mutated new shop');
                await page.locator('button[name=appearance_action][value=publish]').first().click();
                await page.waitForURL(/\/owner(?:#launch-details)?$/);
                assert.equal(await page.locator('#launch-appearance.is-done').count(), 1);
                assert.equal(await page.locator('#launch-products.is-done').count(), 0);
                assert.equal(await page.locator('#launch-details.is-done').count(), 0);
                const saved = JSON.parse(sql(`SELECT theme_settings::text FROM stores WHERE id='${f.new.store}'`));
                assert.equal(saved.starter_product_ids.length, 4, 'Appearance save lost sample ownership metadata');
                await page.goto('/owner/products/' + f.new.products[0].id);
                await page.locator('#product-name').fill('Мой настоящий товар');
                await page.locator('.owner-form').getByRole('button', {name: 'Сохранить', exact: true}).click();
                await page.waitForURL(/notice=saved/);
                await page.goto('/owner');
                assert.equal(await page.locator('#launch-products.is-done').count(), 0, 'Draft edit completed catalog step');
                await page.goto('/owner/products/' + f.new.products[0].id);
                await page.getByRole('button', {name: 'Опубликовать', exact: true}).click();
                await page.waitForURL(/\/owner(?:#launch-details)?$/);
                assert.equal(await page.locator('#launch-products.is-done').count(), 1, 'Explicit product publication did not complete step');
                assert.equal(sql(`SELECT count(*) FROM customer_orders WHERE store_id='${f.new.store}'`), '0');
                assert.deepEqual(errors, []);
                await context.close();
                console.log('PASS new store: 4 private editable samples, 5 home blocks, 0/4 initial steps, reordered flow, explicit-only completion, persisted photo folders', engine, width);
            }
        } finally { await browser.close(); }
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
