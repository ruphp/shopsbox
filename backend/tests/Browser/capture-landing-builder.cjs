const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const tree = path.resolve(__dirname, '../../..');
const fixture = JSON.parse(execFileSync('docker', ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml', 'exec', '-T', 'backend', 'php', 'tests/Support/landing-builder-fixture.php'], { encoding: 'utf8' }));
const output = path.join(tree, 'backend/public/assets/site');
const origin = 'http://127.0.0.1:18102';
(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    let debugPage;
    try {
        const context = await browser.newContext({ viewport: { width: 1600, height: 1000 }, deviceScaleFactor: 1 });
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        await context.addInitScript(id => localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off'), fixture.store);
        const page = await context.newPage(), errors = []; debugPage = page; page.on('pageerror', error => errors.push(error.message));
        page.on('response', async response => { if (response.url().includes('/canvas') && response.status() >= 400) console.log('Preview error', response.status(), (await response.text()).slice(0, 1000)); });
        await page.goto(origin + '/auth/login'); await page.locator('[name=email]').fill(fixture.email);
        await page.locator('[name=password]').fill('Workflow-local-2026!'); await page.getByRole('button', { name: 'Войти', exact: true }).click(); await page.waitForURL(origin + '/owner');
        if (await page.locator('[data-cookie-accept]').isVisible()) await page.locator('[data-cookie-accept]').click();
        await page.goto(origin + '/owner/store/appearance');
        const ready = async () => { await page.locator('[data-appearance-frame].is-ready').waitFor(); await page.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent)); await page.waitForTimeout(350); };
        await ready();
        await page.locator('[data-help="editor.menu.pages"]').click(); await page.locator('[data-help="editor.pages.home"]').click();
        await page.locator('[data-navigation-section="layout:our-story"]').waitFor(); await ready();
        const frame = page.frameLocator('[data-appearance-frame]');
        await frame.locator('[data-layout-section="our-story"]').scrollIntoViewIfNeeded();
        const plusButtons = page.locator('.navigation-tree-column > .icon-button:visible');
        assert.ok(await plusButtons.count() >= 2, 'column add buttons visible in the screenshot');
        for (const button of await plusButtons.all()) {
            assert.ok(await button.evaluate(node => {
                const box=node.getBoundingClientRect(),image=node.querySelector('img').getBoundingClientRect();
                return Math.abs(box.x+box.width/2-image.x-image.width/2)<0.6 && Math.abs(box.y+box.height/2-image.y-image.height/2)<0.6;
            }), 'plus icon centered horizontally and vertically');
        }
        await page.mouse.move(1590, 990); await page.waitForTimeout(350);
        await page.screenshot({ path: path.join(output, 'shopsbox-builder-structure-20261205.jpg'), type: 'jpeg', quality: 94 });
        await page.reload(); await ready();
        await page.locator('[data-help="editor.menu.templates"]').click(); await page.locator('[data-help="editor.templates.catalog"]').click(); await ready();
        await page.locator('[data-navigation-back]').click(); await page.locator('[data-navigation-back]').click();
        await page.locator('[data-help="editor.menu.style"]').click();
        await page.locator('[data-navigation-screen]').getByRole('button', { name: 'Скругления', exact: true }).click();
        await page.locator('[data-design-field="card_radius"] [data-design-inherit]').uncheck();
        await page.locator('[data-design-field="card_radius"] [data-design-value]').fill('12'); await ready();
        await frame.locator('[data-catalog-component]').scrollIntoViewIfNeeded();
        await page.mouse.move(1590, 990); await page.waitForTimeout(350);
        await page.screenshot({ path: path.join(output, 'shopsbox-builder-style-20261205.jpg'), type: 'jpeg', quality: 94 });
        assert.deepEqual(errors, []);
        fs.mkdirSync(path.join(tree, 'backend/var/landing-builder-qa'), { recursive: true });
        fs.writeFileSync(path.join(tree, 'backend/var/landing-builder-qa/capture.json'), JSON.stringify({ viewport: [1600, 1000], source: 'real local editor, isolated demo fixture', personalData: false, errors }, null, 2));
        console.log('PASS real constructor captures, no external assets/identity or production data');
    } catch (error) {
        if (debugPage) {
            fs.mkdirSync(path.join(tree, 'backend/var/landing-builder-qa'), { recursive: true });
            await debugPage.screenshot({ path: path.join(tree, 'backend/var/landing-builder-qa/capture-error.png') });
            console.log('Preview status', await debugPage.locator('[data-preview-status]').textContent());
        }
        throw error;
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
