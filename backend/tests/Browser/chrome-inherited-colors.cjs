const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/manual-appearance-save-fixture.php'], { encoding: 'utf8' }));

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
        await menu.getByRole('button', { name: 'Макет', exact: true }).click();
        await menu.getByRole('button', { name: 'Шапка', exact: true }).click();
        await menu.getByRole('button', { name: 'Расположение и фон', exact: true }).click();
        const background = page.locator('[data-chrome-part=header][data-chrome-color=background]');
        assert.match(await background.textContent(), /Фон по стилю/);
        const synchronize = async () => {
            await page.waitForFunction(() => {
                const editor = document.querySelector('[data-appearance-editor]');
                const frame = editor.querySelector('[data-appearance-frame]');
                if (!frame.classList.contains('is-ready')) return false;
                const doc = frame.contentDocument;
                return [...editor.querySelectorAll('[data-chrome-part=header]')].every(control => {
                    const input = control.querySelector('input[type=color]');
                    if (!input.disabled) return true;
                    const target = doc.querySelector(control.dataset.chromeColor === 'background' ? '.storefront-header' : '.storefront-header .storefront-menu > a');
                    const color = doc.defaultView.getComputedStyle(target)[control.dataset.chromeColor === 'background' ? 'backgroundColor' : 'color'];
                    const rgb = color.match(/\d+/g).slice(0, 3).map(Number);
                    return input.value === '#' + rgb.map(value => value.toString(16).padStart(2, '0')).join('');
                });
            });
        };
        await synchronize();
        await background.locator('[data-chrome-inherit]').uncheck();
        await background.locator('input[type=color]').fill('#091221');
        await page.waitForFunction(() => document.querySelector('[data-appearance-frame]').contentDocument.querySelector('.storefront-header').style.getPropertyValue('--chrome-bg') === '#091221');
        await synchronize();
        assert.equal(await background.locator('input[type=color]').inputValue(), '#091221', 'explicit color preserved');
        await background.locator('[data-chrome-inherit]').check();
        await page.waitForFunction(() => !document.querySelector('[data-appearance-frame]').contentDocument.querySelector('.storefront-header').style.getPropertyValue('--chrome-bg'));
        await synchronize();
        assert.notEqual(await background.locator('input[type=color]').inputValue(), '#091221');
        assert.deepEqual(errors, []);
        console.log('PASS style-derived swatches, contrast-derived text, explicit color preservation and reset to inherited style');
        await context.close();
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
