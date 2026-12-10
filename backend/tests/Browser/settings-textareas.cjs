const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');

const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/manual-appearance-save-fixture.php'], { encoding: 'utf8' }));
const output = path.resolve(__dirname, '../../var/settings-textareas');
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
        await page.goto(origin + '/owner/store/settings');
        assert.equal(await page.locator('form textarea').count(), 5);
        for (const width of [1440, 390, 320]) {
            await page.setViewportSize({ width, height: 1000 });
            const fields = await page.locator('form textarea').evaluateAll(nodes => nodes.map(node => {
                const css = getComputedStyle(node), input = document.querySelector('#store-name');
                return { width: node.getBoundingClientRect().width, expected: input.getBoundingClientRect().width, font: css.fontFamily, expectedFont: getComputedStyle(input).fontFamily, radius: css.borderRadius, resize: css.resize, height: node.getBoundingClientRect().height, rows: node.rows };
            }));
            for (const field of fields) {
                assert.ok(Math.abs(field.width - field.expected) < 1, 'same full width as text inputs');
                assert.equal(field.font, field.expectedFont);
                assert.equal(field.radius, '8px');
                assert.equal(field.resize, 'vertical');
                assert.ok(field.height >= field.rows * 20, 'room for declared rows');
            }
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await page.locator('#store-description').focus();
            assert.equal(await page.locator('#store-description').evaluate(node => getComputedStyle(node).outlineStyle), 'solid');
            await page.screenshot({ path: path.join(output, 'settings-' + width + '.png') });
        }
        const text = 'Описание магазина\nВторая строка';
        await page.locator('#store-description').fill(text);
        assert.equal(await page.locator('#store-description').inputValue(), text);
        assert.deepEqual(errors, []);
        console.log('PASS five full-width textareas, inherited font, matching borders and focus, row heights, vertical resize, multiline entry, 1440/390/320 and no overflow');
        await context.close();
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
