const fs = require('node:fs'), path = require('node:path'), assert = require('node:assert/strict'), {execFileSync} = require('node:child_process');
const {chromium, firefox} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml', 'exec', '-T', 'backend'];
const fixture = JSON.parse(execFileSync('C:/Program Files/Docker/Docker/resources/bin/docker.exe', [...compose, 'php', 'tests/Support/interactive-launch-fixture.php'], {encoding: 'utf8'}));
const out = path.resolve(__dirname, '../../var/interactive-launch');
fs.mkdirSync(out, {recursive: true});
(async () => {
    const browserName = process.env.SHOPSBOX_TEST_BROWSER === 'firefox' ? 'firefox' : 'chrome';
    const browser = browserName === 'firefox' ? await firefox.launch({headless: true, executablePath: process.env.SHOPSBOX_FIREFOX_EXECUTABLE}) : await chromium.launch({executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true});
    try {
        const results = [];
        for (const width of [1440, 390, 320]) {
            const context = await browser.newContext({viewport: {width, height: 1000}});
            await context.route('https://sitewidget.ru/**', route => route.abort());
            const page = await context.newPage(), errors = [];
            page.on('pageerror', error => errors.push(error.stack));
            await page.goto('http://127.0.0.1:18102/auth/login');
            const cookie = page.locator('[data-cookie-accept]');
            if (await cookie.isVisible()) await cookie.click();
            await page.locator('[name=email]').fill(fixture.a.email);
            await page.locator('[name=password]').fill('Workflow-local-2026!');
            await page.getByRole('button', {name: 'Войти', exact: true}).click();
            await page.waitForURL('http://127.0.0.1:18102/owner');
            await page.goto('http://127.0.0.1:18102/owner/store/appearance');
            await page.waitForFunction(() => document.querySelector('[data-appearance-frame]')?.contentDocument?.querySelector('.builder-section-tools'));
            await page.waitForFunction(() => {const frame = document.querySelector('[data-appearance-frame]'); return frame?.srcdoc && frame.contentDocument?.readyState === 'complete' && frame.contentDocument.querySelector('.builder-section-tools');});
            assert.equal(await page.locator('[name="show_store_name_with_logo"]').count(), 0, 'Fixture must have no media/logo controls');
            const canvas = await page.locator('[data-appearance-frame]').evaluate(frame => {
                const doc = frame.contentDocument;
                const toolbar = doc.querySelector('.builder-section-tools'), button = toolbar.querySelector('button');
                return {stylesLoaded: [...doc.querySelectorAll('link[rel=stylesheet]')].every(link => Boolean(link.sheet)), sortableType: typeof doc.defaultView.Sortable, toolbarPosition: doc.defaultView.getComputedStyle(toolbar).position, buttonWidth: doc.defaultView.getComputedStyle(button).width, buttonHeight: doc.defaultView.getComputedStyle(button).height, closeVisible: doc.querySelector('.chrome-menu-close').checkVisibility({checkOpacity: true, checkVisibilityCSS: true}), widgetCount: doc.querySelectorAll('#smartius-widget,script[src*="sitewidget"]').length};
            });
            assert.equal(canvas.stylesLoaded, true);
            assert.equal(canvas.sortableType, 'function');
            assert.equal(canvas.toolbarPosition, 'absolute');
            assert.equal(canvas.buttonWidth, '30px');
            assert.equal(canvas.buttonHeight, '30px');
            assert.equal(canvas.closeVisible, false);
            assert.equal(canvas.widgetCount, 0);
            assert.deepEqual(errors, []);
            await page.screenshot({path: path.join(out, 'empty-media-editor-' + width + '.png')});
            results.push({width, canvas, errors});
            await context.close();
        }
        fs.writeFileSync(path.join(out, 'empty-media-' + browserName + '-result.json'), JSON.stringify(results, null, 2));
        console.log('PASS ' + browserName + ' empty-media editor initialization and styled srcdoc canvas on 1440/390/320');
    } finally {await browser.close();}
})().catch(error => {console.error(error); process.exitCode = 1;});
