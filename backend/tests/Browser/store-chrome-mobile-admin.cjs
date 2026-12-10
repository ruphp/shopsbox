const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_HEADER_QA_ORIGIN || 'http://127.0.0.1:18103';
assert.ok(/^http:\/\/127\.0\.0\.1:\d+$/.test(origin), 'Local fixture and POST only');
const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/landing-builder-fixture.php'], { encoding: 'utf8' }));

(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        await context.request.post(origin + '/auth/login', { form: { email: fixture.email, password: 'Workflow-local-2026!', _token: token }, maxRedirects: 0 });
        const page = await context.newPage(), errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const ready = async () => {
            await page.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));
            await page.locator('[data-appearance-frame].is-ready').waitFor();
        };
        await page.goto(origin + '/owner/store/appearance');
        await ready();
        const menu = page.locator('[data-navigation-screen]');
        await menu.getByRole('button', { name: 'Макет шаблона', exact: true }).click();
        await menu.getByRole('button', { name: 'Мобильная шапка', exact: true }).click();
        await page.getByRole('button', { name: 'Настройки шапки', exact: true }).click();
        await page.locator('[name="chrome[header][mobile_layout]"]').selectOption('search');
        await page.locator('[name="chrome[header][mobile_show_contacts]"][type=checkbox]').uncheck();
        await ready();
        await page.locator('[data-navigation-back]').click();
        await page.locator('[data-navigation-back]').click();
        await menu.getByRole('button', { name: 'Сайт', exact: true }).click();
        await page.locator('[name="chrome[header][brand_layout]"]').selectOption('text');
        await page.locator('[name="chrome[header][brand_text]"]').fill('Native long merchant brand with owner controls');
        await ready();
        await page.locator('[data-navigation-back]').click();
        await menu.getByRole('button', { name: 'Шапка компьютера', exact: true }).click();
        await page.getByRole('button', { name: 'Настройки шапки', exact: true }).click();
        await page.locator('[data-open-header-panel=header-tools]').click();
        await page.locator('[name="chrome[header][tool_style]"]').selectOption('soft');
        await ready();
        await page.waitForFunction(() => {
            const frame = document.querySelector('[data-appearance-frame]'), header = frame.contentDocument?.querySelector('[data-storefront-chrome]');
            return frame.classList.contains('is-ready') && header?.dataset.mobileLayout === 'search' && header.dataset.toolStyle === 'soft' && header.dataset.brandLayout === 'text' && header.dataset.mobileShowContacts === '0';
        });
        const preview = page.frameLocator('[data-appearance-frame]');
        assert.equal(await preview.locator('[data-header-cart]').getAttribute('data-summary-url'), '');
        assert.equal(await preview.locator('.storefront-logo').count(), 0);
        const saved = page.waitForResponse(response => new URL(response.url()).pathname === '/owner/store/appearance' && response.request().method() === 'POST');
        await page.evaluate(() => document.querySelector('form.appearance-layout').requestSubmit(document.querySelector('button[name=appearance_action][value=publish]')));
        assert.ok((await saved).ok());
        await page.waitForURL(/saved=1/);
        await page.goto(origin + '/owner/store/appearance');
        await ready();
        for (const [field, value] of Object.entries({ mobile_layout: 'search', tool_style: 'soft', brand_layout: 'text' })) assert.equal(await page.locator('[name="chrome[header][' + field + ']"]').inputValue(), value);
        assert.equal(await page.locator('[name="chrome[header][mobile_show_contacts]"][type=checkbox]').isChecked(), false);
        const publicPage = await context.newPage();
        await publicPage.setViewportSize({ width: 320, height: 700 });
        await publicPage.goto(origin + '/s/' + fixture.slug);
        assert.equal(await publicPage.locator('[data-storefront-chrome]').getAttribute('data-mobile-layout'), 'search');
        assert.ok(await publicPage.getByRole('searchbox').isVisible());
        assert.ok(await publicPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        assert.deepEqual(errors, []);
        console.log('PASS native owner controls -> read-only preview -> publish/save -> reload -> public mobile header (isolated localhost fixture)');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
