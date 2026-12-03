const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/appearance-preview-fixture.php'], { encoding: 'utf8' }));
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const p = await context.newPage(), errors = []; p.on('pageerror', error => errors.push(error.message));
        await p.goto(origin + '/auth/login'); if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
        await p.locator('[name=email]').fill(fixture.a.email); await p.locator('[name=password]').fill('Workflow-local-2026!'); await p.getByRole('button', { name: 'Войти', exact: true }).click(); await p.waitForURL(origin + '/owner');
        const sidebar = p.locator('[data-owner-sidebar]'), nav = sidebar.locator('.owner-navigation'), toggle = p.locator('[data-owner-menu-toggle]');
        assert.deepEqual(await nav.locator('h2').allTextContents(), ['Продажи', 'Витрина', 'Настройки']);
        const links = await nav.locator('a').evaluateAll(nodes => nodes.map(node => ({ label: node.textContent, href: node.getAttribute('href') })));
        assert.equal(links.length, 10); assert.equal(new Set(links.map(link => link.href)).size, 10);
        for (const link of links) {
            const response = await p.goto(origin + link.href); assert.equal(response.status(), 200, link.href);
            if (link.href === '/owner/store/publication' && new URL(p.url()).pathname === '/auth/code') { assert.equal(new URL(p.url()).searchParams.get('phone_required'), '1'); assert.equal(await nav.locator('[aria-current=page]').textContent(), 'Публикация'); continue; }
            if (link.href.includes('/appearance')) { assert.equal(await sidebar.isVisible(), false); assert.equal(await p.locator('[data-owner-topbar]').isVisible(), false); continue; }
            assert.equal(await nav.locator('[aria-current=page]').count(), 1, link.href + ' current route at ' + p.url()); assert.equal(await nav.locator('[aria-current=page]').textContent(), link.label);
            assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), link.href + ' overflow');
        }
        await p.goto(origin + '/owner/products/new'); assert.equal(await nav.locator('[aria-current=page]').textContent(), 'Товары');
        await p.goto(origin + '/owner');
        const bands = await nav.locator('h2').evaluateAll(nodes => nodes.map(node => { const rect = node.getBoundingClientRect(), sidebar = node.closest('[data-owner-sidebar]').getBoundingClientRect(); return { left: rect.left - sidebar.left, right: sidebar.right - rect.right, color: getComputedStyle(node).backgroundColor }; }));
        assert.ok(bands.every(band => Math.abs(band.left) < 2 && Math.abs(band.right) < 2 && band.color !== 'rgba(0, 0, 0, 0)'));
        for (const url of ['/service', '/service/terms', '/service/details', '/auth/code?phone_required=1']) { await p.goto(origin + url); assert.equal(await sidebar.isVisible(), true); }
        const phoneToken = await p.locator('[action="/auth/code/request"] [name=_token]').inputValue();
        const invalidPhone = await context.request.post(origin + '/auth/code/request', { form: { _token: phoneToken, phone_required: '1', channel: 'phone', recipient: 'bad-number' } }); assert.equal(invalidPhone.status(), 422); assert.ok((await invalidPhone.text()).includes('data-owner-sidebar'));
        const guest = await browser.newContext(); await guest.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort()); const guestPhone = await guest.newPage(); await guestPhone.goto(origin + '/auth/code?phone_required=1'); assert.equal(await guestPhone.locator('[data-owner-sidebar]').count(), 0); assert.equal((await guest.request.get(origin + '/service', { maxRedirects: 0 })).status(), 302); await guest.close();
        await p.goto(origin + '/owner');
        const storefront = sidebar.locator('.owner-storefront-link'); assert.equal(await storefront.getAttribute('href'), '/s/' + fixture.a.slug); assert.equal(await storefront.getAttribute('target'), '_blank');
        const output = path.resolve(__dirname, '../../var/owner-navigation-qa'); fs.mkdirSync(output, { recursive: true });
        for (const width of [1440, 1280, 1078, 1024, 1000, 999, 768, 390, 320]) {
            await p.setViewportSize({ width, height: 1000 }); assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'viewport ' + width);
            if (width >= 1000) { assert.equal(await sidebar.isVisible(), true); const left = await sidebar.boundingBox(), main = await p.locator('[data-owner-main]').boundingBox(); assert.ok(main.x >= left.x + left.width); assert.equal(await sidebar.locator('[data-owner-menu-close]').isVisible(), false); }
            else {
                assert.equal(await sidebar.isVisible(), false); await toggle.click(); assert.equal(await toggle.getAttribute('aria-expanded'), 'true'); assert.equal(await sidebar.getAttribute('role'), 'dialog'); assert.equal(await p.locator('[data-owner-main]').evaluate(node => node.inert), true);
                assert.ok(await nav.locator('a').evaluateAll(nodes => nodes.every(node => node.scrollWidth <= node.clientWidth)));
                await p.screenshot({ path: path.join(output, 'menu-' + width + '.png') });
                await sidebar.locator('form button').focus(); await p.keyboard.press('Tab'); assert.equal(await sidebar.locator('.owner-sidebar-brand').evaluate(node => node === document.activeElement), true);
                await p.keyboard.press('Escape'); assert.equal(await sidebar.isVisible(), false); assert.equal(await toggle.evaluate(node => node === document.activeElement), true); assert.equal(await p.locator('[data-owner-main]').evaluate(node => node.inert), false);
            }
            await p.screenshot({ path: path.join(output, 'dashboard-' + width + '.png') });
        }
        await toggle.click(); await sidebar.getByRole('link', { name: 'Товары', exact: true }).click(); await p.waitForURL(origin + '/owner/products'); await p.waitForLoadState('load'); await p.locator('[data-owner-shell].is-enhanced').waitFor(); assert.equal(await sidebar.isVisible(), false, JSON.stringify(await p.locator('[data-owner-shell]').evaluate(node => ({ shell: node.className, width: innerWidth, display: getComputedStyle(node.querySelector('[data-owner-sidebar]')).display }))));
        await toggle.click(); await p.locator('[data-owner-menu-backdrop]').click({ position: { x: 310, y: 500 } }); assert.equal(await sidebar.isVisible(), false);
        await toggle.click(); await p.setViewportSize({ width: 1440, height: 600 }); await p.waitForFunction(() => !document.querySelector('[data-owner-sidebar]').hasAttribute('aria-modal')); assert.equal(await sidebar.isVisible(), true); assert.equal(await sidebar.getAttribute('aria-modal'), null); assert.notEqual(await p.locator('body').evaluate(node => node.style.overflow), 'hidden');
        await nav.getByRole('link', { name: 'Тариф и оплата', exact: true }).scrollIntoViewIfNeeded(); assert.equal(await sidebar.locator('form button').isVisible(), true);
        const plainContext = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 1000 }, storageState: await context.storageState() }), plain = await plainContext.newPage();
        await plainContext.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        await plain.goto(origin + '/owner'); assert.equal(await plain.locator('[data-owner-sidebar]').isVisible(), true); await plain.locator('[data-owner-sidebar]').getByRole('link', { name: 'Заказы', exact: true }).click(); await plain.waitForURL(origin + '/owner/orders'); await plainContext.close();
        const logout = sidebar.locator('form'); assert.ok(await logout.locator('[name=_token]').inputValue()); await logout.getByRole('button', { name: 'Выйти', exact: true }).click(); await p.waitForURL(origin + '/auth/login');
        assert.deepEqual(errors, []);
        console.log('PASS grouped owner navigation, all routes/deep links/current states, unchanged store/logout targets and fullscreen editor isolation');
        console.log('PASS desktop/sidebar and mobile drawer at 320-1440px, keyboard/focus/Escape/backdrop/resize, scroll access and no-JS navigation');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
