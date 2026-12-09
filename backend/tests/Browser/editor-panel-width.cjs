const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');

const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/manual-appearance-save-fixture.php'], { encoding: 'utf8' }));
const output = path.resolve(__dirname, '../../var/editor-panel-width');
fs.mkdirSync(output, { recursive: true });
const ready = async page => {
    await page.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));
    await page.locator('[data-appearance-frame].is-ready').waitFor();
};

(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        await context.request.post(origin + '/auth/login', { form: { email: fixture.email, password: 'Workflow-local-2026!', _token: token }, maxRedirects: 0 });
        const page = await context.newPage(), errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(origin + '/owner/store/appearance');
        await ready(page);
        const menu = page.locator('[data-navigation-screen]'), resizer = page.locator('[data-navigation-resizer]');
        const checkWidth = async expected => {
            await page.waitForFunction(value => Math.abs(document.querySelector('.appearance-controls').getBoundingClientRect().width - value) < 1, expected, { timeout: 5000 });
            assert.equal(Number(await resizer.getAttribute('aria-valuenow')), expected);
        };
        const header = async () => {
            await menu.getByRole('button', { name: 'Макет', exact: true }).click();
            await checkWidth(320);
            await menu.getByRole('button', { name: 'Шапка', exact: true }).click();
            await checkWidth(320);
            await menu.getByRole('button', { name: 'Логотип и название', exact: true }).click();
        };
        await checkWidth(320);
        await page.screenshot({ path: path.join(output, 'menu-1440.png') });
        await header();
        await checkWidth(500);
        assert.ok(await page.locator('[name="chrome[header][brand_text]"]').isVisible());
        await page.screenshot({ path: path.join(output, 'settings-1440.png') });
        const grip = await resizer.boundingBox();
        await page.mouse.move(grip.x + grip.width / 2, 500);
        await page.mouse.down();
        await page.mouse.move(520, 500, { steps: 12 });
        await page.mouse.up();
        await checkWidth(520);
        assert.equal(await page.locator('.is-panel-resizing').count(), 0);
        await resizer.dblclick();
        await checkWidth(500);
        await page.locator('[data-navigation-back]').click();
        await checkWidth(320);
        await menu.getByRole('button', { name: 'Логотип и название', exact: true }).click();
        await checkWidth(500);
        await resizer.dblclick();
        await checkWidth(500);
        await resizer.focus();
        await page.keyboard.press('ArrowRight');
        await checkWidth(520);
        await page.reload();
        await ready(page);
        await checkWidth(520);
        await resizer.dblclick();
        await checkWidth(320);
        await header();
        await checkWidth(500);
        await resizer.dblclick();
        await checkWidth(500);
        for (const [viewport, sidebar] of [[1024, 500], [768, 408], [700, 340], [1440, 500]]) {
            await page.setViewportSize({ width: viewport, height: 1000 });
            await checkWidth(sidebar);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            assert.ok(await page.locator('[data-preview-stage]').evaluate(node => node.getBoundingClientRect().width >= 360));
        }
        await page.locator('[data-navigation-back]').click();
        await page.locator('[data-navigation-back]').click();
        await page.locator('[data-navigation-back]').click();
        await checkWidth(320);
        await menu.getByRole('button', { name: 'Страницы', exact: true }).click();
        await checkWidth(320);
        await menu.getByRole('button', { name: 'Главная', exact: true }).click();
        await checkWidth(500);
        await page.screenshot({ path: path.join(output, 'structure-1440.png') });
        for (const viewport of [390, 320]) {
            await page.setViewportSize({ width: viewport, height: 900 });
            assert.equal(await resizer.isVisible(), false);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            assert.ok(Math.abs((await page.locator('.appearance-controls').boundingBox()).width - viewport) < 1);
            await page.screenshot({ path: path.join(output, 'structure-' + viewport + '.png') });
        }
        assert.deepEqual(errors, []);
        await context.close();
        console.log('PASS compact menus, panel minimum widths, wider builder/settings, manual override/reset, keyboard and responsive canvas/mobile layout');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
