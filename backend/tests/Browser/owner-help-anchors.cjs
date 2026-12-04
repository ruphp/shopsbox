const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const { fixture, targets } = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/owner-help-fixture.php'], { encoding: 'utf8' }));
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } }), requests = [], errors = [];
        await context.route('**/*', route => { requests.push(route.request().url()); return new URL(route.request().url()).origin === origin ? route.continue() : route.abort(); });
        const page = await context.newPage(); page.on('pageerror', error => errors.push(error.message));
        assert.equal((await context.request.get(origin + '/owner/help/catalog?pathname=/owner')).status(), 401);
        await page.goto(origin + '/auth/login'); await page.locator('[name=email]').fill(fixture.a.email); await page.locator('[name=password]').fill('Workflow-local-2026!');
        await page.getByRole('button', { name: 'Войти', exact: true }).click(); await page.waitForURL(origin + '/owner');
        if (await page.locator('[data-cookie-accept]').isVisible()) await page.locator('[data-cookie-accept]').click();
        requests.length = 0;
        const output = path.resolve(__dirname, '../../var/owner-help-anchors-qa'); fs.mkdirSync(output, { recursive: true });
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 1000 });
            for (const [canonical, names] of Object.entries(targets)) {
                const url = canonical === '/owner/products/edit' ? '/owner/products/' + fixture.a.product : canonical;
                const response = await page.goto(origin + url); assert.equal(response.status(), 200, url);
                if (canonical === '/owner/store/appearance') await page.waitForFunction(() => document.querySelector('[data-appearance-editor]')?.dataset.helpScreen === 'home');
                for (const name of names) {
                    const anchor = page.locator('[data-help="' + name + '"]');
                    assert.equal(await anchor.count(), 1, name + ' must be unique');
                    assert.equal(await anchor.isVisible(), true, name + ' must be visible at ' + width);
                    assert.equal(await anchor.evaluate(node => node.matches('input,textarea,select')), false, name + ' cannot target field values');
                }
                assert.equal(await page.locator('[data-owner-help-config]').count(), 0, 'Disabled configuration must not load SDK');
                assert.equal(await page.locator('[data-owner-help-open]').count(), 0);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), canonical + ' overflow at ' + width);
                if (canonical === '/owner/store/appearance') {
                    await page.locator('[data-help="editor.menu.templates"]').click();
                    await page.waitForFunction(() => document.querySelector('[data-appearance-editor]').dataset.helpScreen === 'templates');
                    assert.equal(await page.locator('[data-help="editor.templates.catalog"]').isVisible(), true);
                    assert.equal(await page.locator('[data-help="editor.templates.product"]').isVisible(), true);
                    const frame = page.locator('[data-appearance-frame]');
                    await page.waitForFunction(() => document.querySelector('[data-appearance-frame]').contentDocument?.querySelector('.storefront-header'));
                    assert.equal(await frame.evaluate(node => node.contentDocument.querySelectorAll('[data-owner-help-config],[data-owner-help-open]').length), 0);
                }
            }
            await page.screenshot({ path: path.join(output, 'publication-' + width + '.png') });
        }
        const disabled = await context.request.get(origin + '/owner/help/catalog?pathname=/owner'); assert.equal(disabled.status(), 404);
        assert.ok(requests.every(url => new URL(url).origin === origin), 'Owner workspace cannot load ads, analytics or standard SiteWidget');
        assert.deepEqual(errors, []);
        console.log('PASS unique visible non-input help anchors on all nine canonical contexts at 1440/390px; dynamic editor roots and iframe exclusion');
        console.log('PASS disabled feature has no launcher/SDK/fetch, guest 401/owner 404, no owner ads/analytics/standard widget or JavaScript errors');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
