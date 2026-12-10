const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_HEADER_QA_ORIGIN || 'http://127.0.0.1:18103';
assert.ok(/^http:\/\/127\.0\.0\.1:\d+$/.test(origin), 'Local read-only QA only');
const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/store-chrome-mobile-fixture.php'], { encoding: 'utf8' }));
const output = path.resolve(__dirname, '../../var/store-chrome-mobile');
fs.mkdirSync(output, { recursive: true });
const baseStyles = fs.readFileSync(path.resolve(__dirname, '../../templates/base.html.twig'), 'utf8').match(/<style>([\s\S]*?)<\/style>/)[1];
const styles = ['storefront', 'store-chrome', 'storefront-tools', 'storefront-favorites', 'store-design'];

(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext();
        const page = await context.newPage();
        const errors = [], writes = [];
        let header;
        page.on('pageerror', error => errors.push(error.message));
        await context.route('**/*', route => {
            const request = route.request(), url = new URL(request.url());
            if (request.method() !== 'GET') writes.push(request.method() + ' ' + url.pathname);
            if (url.origin !== origin || request.method() !== 'GET') return route.abort();
            if (url.pathname === '/mobile-header-fixture') return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>' + baseStyles + '</style>' + styles.map(name => '<link rel="stylesheet" href="/assets/' + name + '.css">').join('') + '</head><body><div class="storefront-shell">' + header + '<main style="min-height:1200px"></main></div><script src="/assets/responsive-menu.js"></script><script src="/assets/store-chrome.js"></script><script src="/assets/storefront-tools.js"></script></body></html>' });
            if (url.pathname === '/s/fixture/cart/summary') return route.fulfill({ json: { count: 3, items: [], totalMinor: 1200, currency: 'RUB' } });
            if (url.pathname === '/s/fixture/products') return route.fulfill({ contentType: 'text/html', body: 'Search results' });
            if (url.pathname.startsWith('/assets/')) {
                const file = path.resolve(__dirname, '../../public', '.' + url.pathname);
                assert.ok(file.startsWith(path.resolve(__dirname, '../../public/assets') + path.sep));
                return route.fulfill({ path: file });
            }
            return route.abort();
        });
        const visit = async (name, width) => {
            header = fixture[name];
            await page.setViewportSize({ width, height: 700 });
            await page.goto(origin + '/mobile-header-fixture', { waitUntil: 'networkidle' });
            await page.evaluate(() => document.fonts.ready);
        };
        for (const layout of ['compact', 'centered', 'search', 'minimal', 'utility']) {
            for (const width of [1440, 390, 320]) {
                await visit(layout, width);
                const failures = await page.locator('.storefront-header-row').evaluate(row => {
                    const nodes = [...row.querySelectorAll(':scope > [data-header-module], :scope > [data-responsive-menu-toggle]')].filter(node => node.getClientRects().length);
                    const failures = [];
                    nodes.forEach((node, i) => {
                        const a = node.getBoundingClientRect();
                        if (a.left < -1 || a.right > innerWidth + 1) failures.push('outside ' + node.className);
                        nodes.slice(i + 1).forEach(other => {
                            const b = other.getBoundingClientRect();
                            if (Math.min(a.right, b.right) - Math.max(a.left, b.left) > 1 && Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) > 1) failures.push(node.className + '/' + other.className);
                        });
                    });
                    return failures;
                });
                assert.deepEqual(failures, [], layout + '/' + width);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), layout + '/' + width + ' overflow');
                assert.equal(await page.locator('[data-header-cart]').count(), 1);
                assert.equal(await page.locator('[data-buyer-header]').count(), 1);
                assert.equal(await page.locator('[data-favorites-link]').count(), 1);
                assert.equal(await page.locator('[data-header-cart-count]').innerText(), '3');
                const tool = await page.locator('[data-header-cart] > summary').evaluate(node => ({ border: getComputedStyle(node).borderTopColor, background: getComputedStyle(node).backgroundColor }));
                assert.equal(tool.border, 'rgba(0, 0, 0, 0)');
                assert.equal(tool.background === 'rgba(0, 0, 0, 0)', layout !== 'compact');
                const inDrawer = width <= 900 && ['compact', 'minimal'].includes(layout);
                assert.equal(await page.locator('[data-mobile-header-tools] [data-buyer-header]').count(), inDrawer ? 1 : 0);
                if (width <= 900) {
                    const geometry = await page.evaluate(() => {
                        const box = selector => { const r = document.querySelector(selector)?.getBoundingClientRect(); return r && { x: r.x, y: r.y, right: r.right, bottom: r.bottom, width: r.width }; };
                        return { brand: box('.brand'), toggle: box('[data-responsive-menu-toggle]'), tools: box('.chrome-header-tools'), contacts: box('.chrome-header-contacts'), search: box('.chrome-header-search') };
                    });
                    if (layout === 'compact') assert.ok(geometry.brand.right <= geometry.tools.x && geometry.tools.right <= geometry.toggle.x);
                    if (layout === 'minimal') assert.ok(geometry.toggle.right <= geometry.brand.x && geometry.brand.right <= geometry.tools.x);
                    if (layout === 'centered') assert.ok(geometry.tools.y >= geometry.brand.bottom && geometry.toggle.right <= geometry.brand.x);
                    if (layout === 'search') assert.ok(geometry.search.y >= geometry.brand.bottom && geometry.search.width > width * .8);
                    if (layout === 'utility') assert.ok(geometry.contacts.bottom <= geometry.brand.y && geometry.tools.y >= geometry.brand.bottom);
                    const toggle = page.locator('[data-responsive-menu-toggle]');
                    await toggle.click();
                    await page.waitForFunction(() => document.activeElement?.classList.contains('chrome-menu-close'));
                    assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
                    if (inDrawer) {
                        assert.ok(await page.locator('[data-mobile-header-tools] .favorite-header').isVisible());
                        const buyer = page.locator('[data-buyer-header]');
                        await buyer.locator('summary').click();
                        await page.waitForFunction(() => document.querySelector('[data-buyer-header]').open);
                        await page.keyboard.press('Escape');
                        assert.equal(await buyer.getAttribute('open'), null);
                        assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
                    }
                    await page.locator('.chrome-menu-close').focus();
                    await page.keyboard.press('Shift+Tab');
                    assert.ok(await page.locator('[data-responsive-menu]').evaluate(menu => menu.contains(document.activeElement) && !document.activeElement.classList.contains('chrome-menu-close')));
                    await page.keyboard.press('Tab');
                    assert.ok(await page.locator('.chrome-menu-close').evaluate(node => node === document.activeElement));
                    await page.keyboard.press('Escape');
                    await page.waitForFunction(() => document.activeElement?.hasAttribute('data-responsive-menu-toggle'));
                    assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
                    await page.locator('[data-header-cart] > summary').click();
                    assert.ok(await page.locator('.header-cart-panel').isVisible());
                    const cart = await page.locator('.header-cart-panel').boundingBox();
                    assert.ok(cart.x >= 0 && cart.x + cart.width <= width + 1 && cart.y + cart.height <= 700, layout + ' cart popup');
                    await page.keyboard.press('Escape');
                }
                await page.evaluate(() => document.activeElement?.blur());
                await page.waitForTimeout(300);
                await page.screenshot({ path: path.join(output, layout + '-' + width + '.png') });
            }
            await page.setViewportSize({ width: 1440, height: 700 });
            await page.waitForFunction(() => document.querySelectorAll('[data-mobile-header-tools] > *').length === 0);
            assert.equal(await page.locator('.chrome-header-tools [data-buyer-header]').count(), 1);
            assert.equal(await page.locator('.favorite-header-tools .favorite-header').count(), 1);
            await visit(layout + '-no-contacts', 320);
            assert.equal(await page.locator('.chrome-header-contacts').isVisible(), false);
            await visit(layout + '-no-tools', 320);
            assert.equal(await page.locator('[data-responsive-menu-toggle]').isVisible(), false);
            assert.equal(await page.locator('[data-header-cart], [data-buyer-header], [data-favorites-link]').count(), 0);
            await visit(layout + '-preview', 320);
            assert.equal(await page.locator('[data-header-cart]').getAttribute('data-summary-url'), '');
            assert.equal(await page.locator('[data-favorites-link]').getAttribute('aria-disabled'), 'true');
            assert.equal(await page.locator('form[method=post]').count(), 0);
            await page.locator('[data-header-cart] > summary').click();
            await page.keyboard.press('Escape');
            console.log('PASS ' + layout + ': native Twig 1440/390/320, long brand, geometry, cart, drawer, resize, flags, preview');
        }
        await visit('search', 320);
        await page.getByRole('searchbox').fill('Rose 42');
        await page.getByRole('button', { name: 'Найти товары' }).click();
        await page.waitForURL(origin + '/s/fixture/products?q=Rose+42');
        assert.deepEqual(writes, []);
        assert.deepEqual(errors, []);
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
