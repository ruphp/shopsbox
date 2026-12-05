const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const docker = 'C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync(docker, [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/checkout-fixture.php'], { encoding: 'utf8' }));
(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext();
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const page = await context.newPage(), errors = []; page.on('pageerror', error => errors.push(error.message));
        await page.goto(origin + '/auth/login');
        if (await page.locator('[data-cookie-accept]').isVisible()) await page.locator('[data-cookie-accept]').click();
        await page.locator('[name=email]').fill(fixture.a.email);
        await page.locator('[name=password]').fill('Workflow-local-2026!');
        await page.getByRole('button', { name: 'Войти', exact: true }).click();
        await page.waitForURL(origin + '/owner');
        await page.goto(origin + '/owner/store/settings', { referer: origin + '/owner/products' });
        assert.equal(await page.locator('[name=_return_to]').inputValue(), '/owner/products');
        const inn = page.locator('#seller-inn'), error = page.locator('#seller-inn-error');
        let posts = 0; page.on('request', request => { if (request.method() === 'POST' && request.url().endsWith('/owner/store/settings')) posts++; });
        for (const value of ['1', '123456789', '12345678901', '1234567890123', '123456789a', '１２３４５６７８９０']) {
            await inn.fill(value);
            assert.equal(await error.isVisible(), true);
            assert.equal(await inn.getAttribute('aria-invalid'), 'true');
            await page.getByRole('button', { name: 'Сохранить', exact: true }).click();
            assert.equal(posts, 0, 'invalid INN never leaves the browser');
            assert.equal(await inn.evaluate(node => node.validationMessage), 'ИНН продавца должен содержать 10 или 12 цифр.');
        }
        for (const value of ['', '1234567890', '123456789012']) {
            await inn.fill(value);
            assert.equal(await error.isVisible(), false);
            assert.equal(await inn.evaluate(node => node.checkValidity()), true);
        }
        const output = path.resolve(__dirname, '../../var/store-settings-qa'); fs.mkdirSync(output, { recursive: true });
        await inn.fill('123');
        for (const width of [320, 390, 1440]) {
            await page.setViewportSize({ width, height: 1000 });
            await inn.scrollIntoViewIfNeeded();
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            await page.screenshot({ path: path.join(output, 'inn-' + width + '.png') });
        }
        const form = await page.locator('form[action="/owner/store/settings"]').evaluate(node => Object.fromEntries(new FormData(node)));
        const invalid = await context.request.post(origin + '/owner/store/settings', { form: { ...form, name: 'Submitted name kept', seller_inn: '123' } });
        assert.equal(invalid.status(), 422);
        const body = await invalid.text(); assert.match(body, /value="Submitted name kept"/); assert.match(body, /value="123"/);
        await inn.fill('123456789012');
        await page.getByRole('button', { name: 'Сохранить', exact: true }).click();
        await page.waitForURL(origin + '/owner/products'); assert.equal(posts, 1);
        const saved = await context.request.get(origin + '/owner/store/settings'); assert.match(await saved.text(), /value="123456789012"/);
        const malicious = await context.request.post(origin + '/owner/store/settings', { form: { ...form, seller_inn: '', _return_to: 'https://evil.test/' }, maxRedirects: 0 });
        assert.equal(malicious.status(), 303); assert.equal(malicious.headers().location, '/owner');
        assert.deepEqual(errors, []);
        console.log('PASS live INN validation, empty/10/12-digit values, no invalid POST, preserved server-error fields, success return and open-redirect rejection; 320/390/1440px');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
