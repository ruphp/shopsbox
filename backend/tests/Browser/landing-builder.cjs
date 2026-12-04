const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.argv[2] || 'http://127.0.0.1:18102';
assert.ok(['http://127.0.0.1:18102', 'https://shopsbox.ru'].includes(origin));
const output = path.resolve(__dirname, '../../var/landing-builder-qa', origin.startsWith('https:') ? 'production' : 'local');
fs.mkdirSync(output, { recursive: true });
(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, userAgent: 'ShopsBox-landing-verifier-bot/1.0' });
        await context.route('**/*', route => new URL(route.request().url()).origin === origin && ['GET', 'HEAD'].includes(route.request().method()) ? route.continue() : route.abort());
        const page = await context.newPage(), errors = []; page.on('pageerror', error => errors.push(error.message));
        const results = [];
        for (const width of [1440, 768, 390, 320]) {
            await page.setViewportSize({ width, height: 1000 });
            const response = await page.goto(origin + '/', { waitUntil: 'load', timeout: 60000 }); assert.equal(response.status(), 200);
            if (await page.locator('[data-cookie-accept]').isVisible()) await page.locator('[data-cookie-accept]').click();
            assert.equal(await page.title(), 'Создать интернет-магазин бесплатно - конструктор ShopsBox');
            assert.equal(await page.locator('h1').innerText(), 'Создайте интернет-магазин бесплатно');
            assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'), origin + '/');
            assert.ok((await page.locator('.shop-launch').evaluate(node => getComputedStyle(node).backgroundImage)).includes('shopsbox-hero-order-workspace.jpg'));
            const section = page.locator('#launch'); await section.scrollIntoViewIfNeeded();
            assert.equal(await section.locator('h2').innerText(), 'Визуальный конструктор интернет-магазина');
            assert.equal(await section.locator('.shop-preview,.builder-preview').count(), 0);
            assert.equal(await section.locator('.shop-builder-shot').count(), 2);
            assert.ok(!(await section.innerText()).includes('Развиваем общие настройки'));
            assert.equal(await page.locator('[data-owner-help-config]').count(), 0);
            assert.deepEqual(await page.locator('.shop-operations-features h3').allTextContents(), ['Товарный учёт и склады','Личный кабинет покупателя','Импорт, экспорт и обмен с 1С']);
            assert.match(await page.locator('#builder').innerText(), /email-уведомлений/);
            assert.match(await page.locator('.shop-operations-features').innerText(), /существующих товаров/);
            const images = section.locator('.shop-builder-shot__image > img');
            for (const image of await images.all()) {
                await image.scrollIntoViewIfNeeded();
                await image.evaluate(node => node.decode());
                assert.equal(await image.evaluate(node => node.naturalWidth), 1600);
                assert.equal(await image.evaluate(node => node.naturalHeight), 1000);
            }
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            assert.ok(await section.locator('h2,p,strong,figcaption').evaluateAll(nodes => nodes.every(node => node.clientWidth === 0 || node.scrollWidth <= node.clientWidth + 1)));
            await section.screenshot({ path: path.join(output, 'builder-' + width + '.png') });
            assert.ok(await page.locator('.shop-operations-features h3,.shop-operations-features p').evaluateAll(nodes => nodes.every(node => node.scrollWidth <= node.clientWidth + 1)));
            await page.locator('.shop-operations-features').screenshot({ path: path.join(output, 'operations-' + width + '.png') });
            results.push({ width, status: response.status(), screenshotsLoaded: 2 });
        }
        const link = page.locator('#launch .shop-builder-shot__image').first();
        const popup = context.waitForEvent('page'); await link.click(); const imagePage = await popup; await imagePage.waitForLoadState('load');
        assert.ok(imagePage.url().endsWith('shopsbox-builder-structure-20261205.jpg'));
        assert.equal(await imagePage.locator('img').evaluate(node => node.naturalWidth), 1600); await imagePage.close();
        assert.deepEqual(errors, []);
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({ results, fullSizeLink: true, heroAndSeoPreserved: true, errors }, null, 2));
        console.log('PASS landing constructor text and two actual screenshots at 320/390/768/1440px; full-size link, no overflow/errors, title/H1/canonical/hero preserved');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
