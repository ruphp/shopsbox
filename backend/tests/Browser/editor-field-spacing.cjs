const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');

const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/manual-appearance-save-fixture.php'], { encoding: 'utf8' }));
const output = path.resolve(__dirname, '../../var/editor-field-spacing');
fs.mkdirSync(output, { recursive: true });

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
        await page.locator('[data-appearance-frame].is-ready').waitFor();
        const menu = page.locator('[data-navigation-screen]');
        await menu.getByRole('button', { name: 'Страницы', exact: true }).click();
        await menu.getByRole('button', { name: 'Главная', exact: true }).click();
        await menu.locator('[data-navigation-section="hero"] .navigation-item').first().click();
        const slide = page.locator('[data-hero-slide]').first();
        const metrics = () => slide.evaluate(node => {
            const names = ['eyebrow', 'title', 'text', 'button_label', 'button_url', 'button_style', 'secondary_label', 'secondary_url'];
            return names.map(name => {
                const field = node.querySelector(`[data-slide-field="${name}"]`);
                const label = field.closest('label').querySelector('span');
                const box = field.getBoundingClientRect(), caption = label.getBoundingClientRect();
                return { name, weight: getComputedStyle(field).fontWeight, labelWeight: getComputedStyle(label).fontWeight, labelGap: box.top - caption.bottom, top: caption.top, bottom: box.bottom };
            });
        });
        for (const width of [1440, 390, 320]) {
            await page.setViewportSize({ width, height: 1000 });
            const fields = await metrics();
            for (const field of fields) {
                assert.equal(field.weight, '400', field.name + ' value weight');
                assert.equal(field.labelWeight, '400', field.name + ' label weight');
                assert.ok(field.labelGap >= 5 && field.labelGap <= 7, field.name + ' caption gap');
            }
            for (const [before, after] of [[0, 1], [1, 2], [3, 4], [4, 5], [6, 7]]) {
                assert.ok(fields[after].top - fields[before].bottom >= 23, fields[after].name + ' separate field gap');
            }
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await slide.locator('[data-slide-field="button_label"]').scrollIntoViewIfNeeded();
            await page.screenshot({ path: path.join(output, 'banner-' + width + '.png') });
            await slide.locator('[data-slide-field="secondary_url"]').scrollIntoViewIfNeeded();
        }
        assert.ok(await page.locator('[data-hero-slide]').nth(1).locator('[data-slide-body]').isHidden(), 'collapsed slide stays hidden');
        await page.setViewportSize({ width: 1440, height: 1000 });
        await page.locator('[data-navigation-back]').click();
        await page.locator('[data-navigation-back]').click();
        await page.locator('[data-navigation-back]').click();
        await menu.getByRole('button', { name: 'Макет', exact: true }).click();
        await menu.getByRole('button', { name: 'Шапка', exact: true }).click();
        await menu.getByRole('button', { name: 'Логотип и название', exact: true }).click();
        assert.equal(await page.locator('[name="chrome[header][brand_text]"]').evaluate(node => getComputedStyle(node).fontWeight), '400');
        assert.deepEqual(errors, []);
        console.log('PASS normal field/label weight, 6px caption gaps, 24px field spacing, collapsed slides, header fields, 1440/390/320 and no JS errors');
        await context.close();
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
