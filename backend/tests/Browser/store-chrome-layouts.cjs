const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_HEADER_QA_ORIGIN || 'http://127.0.0.1:18103';
assert.ok(/^http:\/\/127\.0\.0\.1:\d+$/.test(origin), 'Local read-only QA only');
const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/store-chrome-layout-fixture.php'], { encoding: 'utf8' }));
const output = path.resolve(__dirname, '../../var/store-chrome-layouts');
fs.mkdirSync(output, { recursive: true });
const baseStyles = fs.readFileSync(path.resolve(__dirname, '../../templates/base.html.twig'), 'utf8').match(/<style>([\s\S]*?)<\/style>/)[1];
const styles = ['storefront', 'store-chrome', 'storefront-tools', 'storefront-favorites', 'store-design'];

(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext();
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        let header = fixture.centered;
        // Use the real base/storefront CSS and rendered partial, without a live catalog or DB.
        await context.route('**/*', async route => {
            const request = route.request(), url = new URL(request.url());
            if (url.origin !== origin || request.method() !== 'GET') return route.abort();
            if (url.pathname === '/s/fixture/products') return route.fulfill({ contentType: 'text/html', body: '<p>Search request received</p>' });
            if (url.pathname === '/chrome-layout-fixture') {
                const body = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>' + baseStyles + '</style>' + styles.map(name => '<link rel="stylesheet" href="/assets/' + name + '.css">').join('') + '</head><body><div class="storefront-shell">' + header + '<main style="min-height:1200px"></main></div><script src="/assets/responsive-menu.js"></script><script src="/assets/store-chrome.js"></script></body></html>';
                return route.fulfill({ contentType: 'text/html', body });
            }
            if (url.pathname.startsWith('/assets/')) {
                const file = path.resolve(__dirname, '../../public', '.' + url.pathname);
                assert.ok(file.startsWith(path.resolve(__dirname, '../../public/assets') + path.sep));
                return route.fulfill({ path: file });
            }
            return route.abort();
        });
        for (const layout of ['inline', 'stacked', 'centered', 'search', 'drawer']) {
            header = fixture[layout];
            for (const width of [1440, 1024, 390, 320]) {
                await page.setViewportSize({ width, height: 900 });
                await page.goto(origin + '/chrome-layout-fixture', { waitUntil: 'networkidle' });
                await page.waitForFunction(() => document.querySelector('.storefront-header').classList.contains('is-collapsed-menu') || innerWidth > 900);
                await page.evaluate(() => document.fonts.ready);
                const failures = await page.locator('.storefront-header-row').evaluate(row => {
                    const boxes = [...row.querySelectorAll(':scope > [data-header-module], :scope > [data-responsive-menu-toggle]')]
                        .filter(node => node.getClientRects().length)
                        .map(node => ({ name: node.dataset.headerModule || 'toggle', box: node.getBoundingClientRect() }));
                    const failures = [];
                    for (let i = 0; i < boxes.length; i++) {
                        const a = boxes[i];
                        if (a.box.left < -1 || a.box.right > innerWidth + 1) failures.push('outside: ' + a.name);
                        for (const b of boxes.slice(i + 1)) {
                            if (Math.min(a.box.right, b.box.right) - Math.max(a.box.left, b.box.left) > 1 && Math.min(a.box.bottom, b.box.bottom) - Math.max(a.box.top, b.box.top) > 1) failures.push(a.name + '/' + b.name);
                        }
                    }
                    return failures;
                });
                assert.deepEqual(failures, [], layout + '/' + width);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), layout + ' overflow ' + width);
                assert.equal(await page.locator('.storefront-menu .chrome-phone').count(), 0);
                assert.equal(await page.locator('.chrome-header-contacts a[href^="tel:"]').count(), 1);
                assert.equal(await page.locator('[data-header-cart-count]').innerText(), '3');
                assert.equal(await page.locator('[data-header-cart] > summary').getAttribute('title'), 'Корзина');
                const buyer = page.locator('[data-buyer-header]');
                await buyer.locator('summary').click();
                await page.waitForFunction(() => { const box = document.querySelector('.buyer-header-menu').getBoundingClientRect(); return box.left >= 15 && box.right <= innerWidth - 15; });
                await page.keyboard.press('Escape');
                assert.equal(await buyer.getAttribute('open'), null);
                const toggle = page.locator('[data-responsive-menu-toggle]');
                if (layout === 'drawer' || width <= 900) assert.ok(await toggle.isVisible());
                if (await toggle.isVisible()) {
                    await toggle.click();
                    await page.locator('.chrome-menu-close').waitFor({ state: 'visible' });
                    await page.waitForFunction(() => document.activeElement?.classList.contains('chrome-menu-close'));
                    assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
                    await page.keyboard.press('Shift+Tab');
                    assert.ok(await page.locator('.storefront-menu > a').last().evaluate(node => node === document.activeElement));
                    await page.keyboard.press('Tab');
                    assert.ok(await page.locator('.chrome-menu-close').evaluate(node => node === document.activeElement));
                    await page.keyboard.press('Escape');
                    await page.waitForFunction(() => document.activeElement?.hasAttribute('data-responsive-menu-toggle'));
                    assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
                    await toggle.click();
                    await page.locator('[data-chrome-backdrop]').click({ position: { x: 2, y: 450 } });
                    assert.equal(await page.locator('[data-responsive-menu]').isVisible(), false);
                    await page.waitForFunction(() => document.activeElement?.hasAttribute('data-responsive-menu-toggle'));
                    assert.ok(!await page.locator('html').evaluate(node => node.classList.contains('has-store-menu-open')));
                }
                await page.screenshot({ path: path.join(output, layout + '-' + width + '.png') });
                if (layout === 'search') {
                    const form = page.getByRole('search');
                    assert.equal(await form.getAttribute('method'), 'get');
                    await form.getByRole('searchbox').fill('Rose 42');
                    await form.getByRole('button', { name: 'Найти товары' }).click();
                    await page.waitForURL(origin + '/s/fixture/products?q=Rose+42');
                }
            }
            console.log('PASS ' + layout + ': 1440/1024/390/320, modules, no overlap, buyer and drawer keyboard/backdrop');
        }
        for (const layout of ['centered', 'search', 'drawer']) {
            header = fixture[layout].replace(/<a href="\/s\/fixture\/categories\/[\s\S]*?<\/a>/g, '');
            await page.setViewportSize({ width: 320, height: 900 });
            await page.goto(origin + '/chrome-layout-fixture', { waitUntil: 'networkidle' });
            assert.equal(await page.locator('[data-responsive-menu-toggle]').isVisible(), false);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        }
        console.log('PASS empty menus stay hidden at 320px for all new layouts');
        assert.deepEqual(errors, []);
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
