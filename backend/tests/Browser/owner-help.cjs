const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const tree = path.resolve(__dirname, '../../..');
const manifest = JSON.parse(fs.readFileSync(path.join(tree, 'backend/public/assets/vendor/sitewidget-help-v1.manifest.json'), 'utf8'));
assert.equal(crypto.createHash('sha256').update(fs.readFileSync(path.join(tree, 'backend/public/assets/vendor', manifest.filename))).digest('hex'), manifest.sha256);
const minimal = JSON.parse(fs.readFileSync(path.join(__dirname, '../Support/owner-help-minimal.json'), 'utf8'));
const { fixture, targets } = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/owner-help-fixture.php'], { encoding: 'utf8' }));
const catalog = pathname => {
    const result = structuredClone(minimal); result.pathname = pathname;
    if (pathname !== '/owner') {
        result.tours[0].screen = pathname === '/owner/store/appearance' ? 'home' : null;
        for (const step of result.tours[0].steps) step.selector = '[data-help="' + targets[pathname][0] + '"]';
        result.hints[0].selector = result.tours[0].steps[0].selector;
    }
    return result;
};
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } }), network = [], errors = [];
        let fail = false, corrupt = false, delay = 0;
        await context.route('**/*', async route => {
            const request = route.request(), url = new URL(request.url());
            if (url.pathname === '/owner/help/catalog') {
                network.push({ url: request.url(), method: request.method(), headers: request.headers(), body: request.postData() });
                if (delay) await new Promise(resolve => setTimeout(resolve, delay));
                const data = catalog(url.searchParams.get('pathname'));
                if (corrupt) data.articles[0].html = '<img src="https://bad.test/private" onerror="window.__xss=1">';
                try { return await route.fulfill({ status: fail ? 503 : 200, contentType: 'application/json', body: JSON.stringify(data) }); } catch { return; }
            }
            network.push({ url: request.url(), method: request.method() });
            return url.origin === origin ? route.continue() : route.abort();
        });
        const page = await context.newPage(); page.on('pageerror', error => errors.push(error.message));
        await page.goto(origin + '/auth/login'); await page.locator('[name=email]').fill(fixture.a.email); await page.locator('[name=password]').fill('Workflow-local-2026!');
        await page.getByRole('button', { name: 'Войти', exact: true }).click(); await page.waitForURL(origin + '/owner');
        if (await page.locator('[data-cookie-accept]').isVisible()) await page.locator('[data-cookie-accept]').click();
        network.length = 0;
        const output = path.join(tree, 'backend/var/owner-help-qa'); fs.mkdirSync(output, { recursive: true });
        const open = async () => {
            await page.locator('[data-owner-help-open]:visible').first().click();
            await page.getByRole('button', { name: 'Закрыть справку', exact: true }).waitFor();
        };
        for (const width of [1440, 390, 320]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(origin + '/owner?private=SECRET-QUERY#SECRET-HASH');
            const count = network.filter(request => new URL(request.url).pathname === '/owner/help/catalog').length;
            await page.waitForTimeout(100);
            assert.equal(network.filter(request => new URL(request.url).pathname === '/owner/help/catalog').length, count, 'No automatic requests');
            await open();
            await page.getByRole('button', { name: 'Как начать работу', exact: true }).click();
            await page.getByText('Сначала проверьте').waitFor();
            await page.keyboard.press('Escape');
            assert.equal(await page.getByRole('button', { name: 'Закрыть справку', exact: true }).count(), 0);
            assert.equal(await page.locator('[data-owner-help-open]:visible').first().evaluate(node => node === document.activeElement), true);
            await open(); await page.getByRole('button', { name: 'Запуск магазина', exact: true }).click();
            const step = page.locator('[data-sitewidget-onboarding-step]'); await step.waitFor();
            await page.waitForTimeout(300);
            let box = await step.boundingBox(); assert.ok(box.x >= -1 && box.x + box.width <= width + 1);
            await page.screenshot({ path: path.join(output, 'tour-' + width + '.png') });
            await page.getByRole('button', { name: 'Далее', exact: true }).click(); await page.getByRole('button', { name: 'Завершить', exact: true }).click();
            await step.waitFor({ state: 'detached' });
            assert.equal(await page.evaluate(() => JSON.parse(localStorage.getItem('sitewidget:help-progress:v1:31:3')).completed), true);
            await open(); await page.getByRole('button', { name: 'Запуск магазина', exact: true }).click(); await step.waitFor();
            await page.keyboard.press('Escape'); await step.waitFor({ state: 'detached' });
            if (width < 1000) {
                await page.locator('[data-owner-menu-toggle]').click();
                await page.locator('[data-owner-sidebar] [data-owner-help-open]').click();
                await page.getByRole('button', { name: 'Закрыть справку', exact: true }).waitFor();
                assert.equal(await page.locator('[data-owner-shell]').evaluate(node => node.classList.contains('is-menu-open')), false);
                await page.keyboard.press('Escape');
            }
        }
        await page.goto(origin + '/owner/products/' + fixture.a.product + '?token=SECRET-PRODUCT'); await open();
        assert.ok(network.filter(request => new URL(request.url).pathname === '/owner/help/catalog').at(-1).url.endsWith('pathname=%2Fowner%2Fproducts%2Fedit'));
        await page.keyboard.press('Escape');
        await page.goto(origin + '/owner/store/appearance');
        await page.waitForFunction(() => document.querySelector('[data-appearance-editor]')?.dataset.helpScreen === 'home');
        await page.locator('[data-draft-autosave]').uncheck();
        await open(); await page.getByRole('button', { name: 'Запуск магазина', exact: true }).click();
        await page.locator('[data-sitewidget-onboarding-step]').waitFor();
        await page.locator('[data-help="editor.menu.style"]').dispatchEvent('click');
        await page.waitForFunction(() => document.querySelector('[data-appearance-editor]').dataset.helpScreen === 'style');
        assert.equal(await page.locator('[data-sitewidget-onboarding-step]').count(), 0);
        await open(); await page.getByRole('button', { name: 'Запуск магазина', exact: true }).click();
        await page.getByText('Вернитесь на начальный экран конструктора, чтобы пройти тур.').waitFor();
        await page.getByRole('button', { name: 'Как начать работу', exact: true }).click(); await page.getByText('Сначала проверьте').waitFor();
        await page.screenshot({ path: path.join(output, 'editor-article-320.png') });
        await page.keyboard.press('Escape');
        const frame = page.locator('[data-appearance-frame]');
        assert.equal(await frame.evaluate(node => node.contentDocument.querySelectorAll('[data-sitewidget-help-root],[data-owner-help-config]').length), 0);
        fail = true; await page.goto(origin + '/owner'); await open(); await page.getByText('Не удалось загрузить справку. Попробуйте ещё раз.').waitFor();
        await page.keyboard.press('Escape'); fail = false; await open(); await page.getByRole('button', { name: 'Запуск магазина', exact: true }).waitFor();
        await page.keyboard.press('Escape'); corrupt = true; await page.reload(); await open(); await page.getByText('Не удалось загрузить справку. Попробуйте ещё раз.').waitFor();
        assert.equal(await page.evaluate(() => window.__xss), undefined);
        await page.keyboard.press('Escape'); corrupt = false; delay = 500; await page.reload();
        await page.locator('[data-owner-help-open]:visible').first().click();
        await page.locator('[data-help="overview.details"] a').click(); await page.waitForURL(origin + '/owner/store/settings');
        await page.waitForTimeout(600); assert.equal(await page.locator('[data-sitewidget-help-root]').count(), 0);
        for (const request of network.filter(request => new URL(request.url).pathname === '/owner/help/catalog')) {
            assert.equal(request.method, 'GET'); assert.equal(request.body, null); assert.equal(request.headers.referer, undefined);
            assert.deepEqual([...new URL(request.url).searchParams.keys()], ['pathname']);
            assert.ok(!JSON.stringify({ url: request.url, body: request.body }).includes('SECRET-'));
        }
        assert.ok(network.every(request => new URL(request.url).origin === origin));
        assert.deepEqual(errors, []);
        assert.equal(await page.evaluate(() => localStorage.getItem('sitewidget:visitor-id')), null);
        console.log('PASS real owner launcher + pinned SiteWidget bundle: articles, tour steps/replay/local progress, focus/Escape, mobile drawer, 320/390/1440px');
        console.log('PASS canonical product context, editor state stop/article access, iframe isolation, failures/retry/XSS/abort, lazy same-origin GET only without query/hash/referrer/form values or visitor ID');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
