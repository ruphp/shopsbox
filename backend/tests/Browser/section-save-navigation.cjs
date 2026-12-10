const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/manual-appearance-save-fixture.php'], { encoding: 'utf8' }));
const output = path.resolve(__dirname, '../../var/section-save-navigation'); fs.mkdirSync(output, { recursive: true });
(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        await context.request.post(origin + '/auth/login', { form: { email: fixture.email, password: 'Workflow-local-2026!', _token: token }, maxRedirects: 0 });
        const page = await context.newPage(), errors = []; page.on('pageerror', error => errors.push(error.message));
        const ready = async () => { await page.locator('[data-appearance-frame].is-ready').waitFor(); };
        await page.goto(origin + '/owner/store/appearance'); await ready();
        const menu = page.locator('[data-navigation-screen]'), back = page.locator('[data-navigation-back]');
        const save = page.locator('.appearance-actions-top button'), dialog = page.locator('[data-editor-exit-dialog]');
        assert.equal(await save.isVisible(), false); assert.ok(await page.locator('[data-preflight-open]').isVisible());
        const open = async () => {
            await menu.getByRole('button', { name: 'Элементы шаблона', exact: true }).click();
            await menu.getByRole('button', { name: 'Шапка', exact: true }).click();
            await menu.getByRole('button', { name: 'Логотип и название', exact: true }).click();
        };
        await open(); assert.ok(await save.isDisabled());
        const field = page.locator('[name="chrome[header][brand_text]"]'), initial = await field.inputValue();
        await field.fill('Temporary'); assert.ok(await save.isEnabled());
        await field.fill(initial); assert.ok(await save.isDisabled());
        await field.fill('Discard me');
        await back.click(); await back.click(); await back.click();
        await dialog.waitFor(); assert.match(await dialog.textContent(), /раздела «Элементы шаблона»/);
        await dialog.locator('[data-editor-exit-cancel]').click(); assert.equal(await field.inputValue(), 'Discard me');
        await back.click(); await dialog.locator('[data-editor-exit-confirm]').click();
        await page.waitForURL(origin + '/owner/store/appearance'); await ready();
        await open(); assert.equal(await field.inputValue(), initial); assert.ok(await save.isDisabled());
        await field.fill('Saved from section'); await save.click(); await page.waitForURL(/saved=1/); await ready();
        assert.equal(await save.isVisible(), false);
        await open(); assert.equal(await field.inputValue(), 'Saved from section'); assert.ok(await save.isDisabled());
        for (const width of [1440, 390, 320]) {
            await page.setViewportSize({ width, height: 1000 });
            const title = await page.locator('[data-navigation-title]').boundingBox(), button = await save.boundingBox();
            assert.ok(button.x >= title.x + title.width, 'save sits to the right of title');
            assert.ok(button.width < 120, 'compact save');
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await page.screenshot({ path: path.join(output, 'save-' + width + '.png') });
        }
        await page.setViewportSize({ width: 1440, height: 1000 });
        await back.click(); await back.click(); await back.click();
        await menu.getByRole('button', { name: 'Основные страницы', exact: true }).click();
        await menu.getByRole('button', { name: 'Главная', exact: true }).click();
        assert.ok(await page.locator('.navigation-header-library').getByRole('button', { name: 'Библиотека', exact: true }).isVisible());
        assert.equal(await menu.getByRole('button', { name: 'Библиотека', exact: true }).count(), 0);
        assert.equal(await page.locator('[data-preflight-open]').isVisible(), false);
        assert.match(await menu.locator('[data-navigation-section=hero]').textContent(), /Главный блок \(не удаляемый\)/);
        assert.deepEqual(errors, []);
        console.log('PASS compact contextual save, disabled clean/reverted states, cancel/discard section exit, actual save, root-only preflight, header library, hero label and responsive widths');
        await context.close();
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
