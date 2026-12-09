const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.QA_ORIGIN || 'http://127.0.0.1:18103';
const output = path.resolve(__dirname, '../../var/template-gallery');
fs.mkdirSync(output, {recursive: true});
(async () => {
    const browser = await chromium.launch({executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true});
    try {
        for (const width of [1440, 390, 320]) {
            const context = await browser.newContext({viewport: {width, height: 900}});
            const errors = [], writes = [];
            await context.route('**/*', route => {
                const request = route.request();
                if (request.method() !== 'GET') writes.push(request.url());
                return new URL(request.url()).origin === origin && request.method() === 'GET' ? route.continue() : route.abort();
            });
            const page = await context.newPage();
            page.on('pageerror', error => errors.push(error.message));
            assert.equal((await page.goto(origin + '/templates')).status(), 200);
            assert.equal(await page.locator('[data-template-card]').count(), 3);
            if (await page.locator('[data-cookie-accept]').isVisible()) await page.locator('[data-cookie-accept]').click();
            await page.locator('[data-template-theme]').selectOption('gifts');
            const card = page.locator('[data-template-card="gifts"]');
            await card.locator('[data-template-style]').selectOption('workshop');
            assert.match(await card.locator('[data-template-demo]').first().getAttribute('href'), /gifts--workshop$/);
            await page.reload();
            assert.equal(await card.locator('[data-template-style]').inputValue(), 'workshop');
            assert.equal(await page.locator('[data-template-card]:visible').count(), 1);
            await page.screenshot({path: path.join(output, `gallery-${width}.png`), fullPage: true});
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            for (const theme of ['flowers', 'gifts', 'cosmetics']) {
                const styles = Object.keys(require(`../../resources/storefront-kits/${theme}/styles.json`).styles);
                for (const style of styles) {
                    const response = await page.goto(`${origin}/templates/demo/${theme}--${style}`);
                    assert.equal(response.status(), 200);
                    assert.match(response.headers()['x-robots-tag'], /noindex/);
                    assert.equal(await page.locator('.product-card').count(), 10);
                    assert.equal(await page.locator('[data-hero-slide]').count(), 3);
                    assert.equal(await page.locator('.storefront-menu a').filter({hasText:/^Каталог$/}).count(),1);
                    assert.equal(await page.locator('.storefront-header .chrome-phone').innerText(),'+777777777');
                    assert.equal(await page.locator('.storefront-header a.chrome-phone').count(),0);
                    assert.equal(await page.locator('.storefront-reviews blockquote').count(),3);
                    assert.equal(await page.locator('.storefront-reviews h2').innerText(),'Примеры отзывов');
                    assert.equal(await page.locator('script[src*="sitewidget"],script[src*="yandex"],script[data-analytics-counter]').count(), 0);
                    assert.equal(await page.locator('form[action]:not([action=""]):not([action="#"])').count(), 0);
                    await page.locator('img').evaluateAll(nodes => nodes.forEach(image => { image.loading = 'eager'; }));
                    await page.waitForFunction(() => [...document.images].every(image => !image.getAttribute('src') || image.complete && image.naturalWidth > 0));
                    assert.equal(await page.locator('.storefront-category-grid a.has-image').count(), 3);
                    assert.equal(await page.getByText('Предложение недоступно.', {exact: true}).count(), 0);
                    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${theme}/${style}/${width}`);
                    if (style === 'workshop' || style === 'botanical') await page.screenshot({path: path.join(output, `${theme}-${style}-${width}.png`), fullPage: true});
                }
            }
            assert.equal((await page.goto(origin + '/templates/demo/gifts--daylight/products')).status(), 200);
            assert.equal(await page.locator('.product-card').count(), 10);
            assert.equal((await page.goto(origin + '/templates/demo/gifts--daylight/products/nabor-upakovki-lenta')).status(), 200);
            assert.equal(await page.locator('h1').innerText(), 'Набор для упаковки «Лента»');
            assert.equal((await page.goto(origin + '/templates/demo/gifts--missing')).status(), 404);
            await page.goto(origin);
            assert.equal(await page.locator('.template-sample').count(), 3);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            assert.deepEqual(errors, []);
            assert.deepEqual(writes, []);
            await context.close();
            console.log('PASS public gallery, style URLs, 15 read-only demos, catalog, product, mobile', width);
        }
    } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exitCode = 1;});
