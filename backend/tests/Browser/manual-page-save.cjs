const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');

const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/manual-appearance-save-fixture.php'], { encoding: 'utf8' }));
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
        const menu = page.locator('[data-navigation-screen]');
        await menu.getByRole('button', { name: 'Страницы', exact: true }).click();
        await menu.locator('[data-merchant-page-slug=contacts]').click();
        await page.waitForFunction(() => !document.querySelector('[data-page-title]').disabled);
        await ready(page);
        if (!await page.locator('[data-page-body]').isVisible()) await page.locator('[data-page-content-edit]').click();
        const buttons = page.locator('[data-page-actions] button');
        assert.equal(await buttons.count(), 1);
        assert.equal(await buttons.innerText(), 'Сохранить');
        assert.equal(await buttons.getAttribute('value'), 'publish');
        const editorToken = await page.locator('[data-appearance-editor]').getAttribute('data-page-editor-token');
        const endpoint = origin + '/owner/store/page-editor/contacts';
        const previous = await (await context.request.get(endpoint)).json();
        const publicUrl = origin + '/s/' + fixture.slug + '/contacts';
        const before = await context.request.get(publicUrl);
        const beforeBody = await before.text();
        await page.locator('[data-page-body]').fill('CONTACTS-LIVE-MANUAL');
        await ready(page);
        await page.waitForTimeout(1400);
        assert.equal((await (await context.request.get(endpoint)).json()).revision, previous.revision);
        const unsaved = await context.request.get(publicUrl);
        assert.equal(unsaved.status(), before.status());
        assert.equal(await unsaved.text(), beforeBody);
        await buttons.click();
        await page.waitForFunction(() => document.querySelector('[data-page-status]').textContent === 'Изменения сохранены на сайте');
        await ready(page);
        const saved = await context.request.get(publicUrl);
        assert.equal(saved.status(), 200, JSON.stringify({ url: saved.url(), page: await (await context.request.get(endpoint)).json(), html: (await saved.text()).slice(0, 300) }));
        assert.match(await saved.text(), /CONTACTS-LIVE-MANUAL/);
        const document = await (await context.request.get(endpoint)).json();
        assert.equal(document.published, true);
        assert.equal(document.changed, false);

        await page.locator('[data-page-properties-open]').click();
        await page.locator('[data-page-properties-title]').fill('Контакты после сохранения');
        await page.locator('[data-merchant-page-properties-form]').evaluate(form => form.requestSubmit());
        await page.locator('[data-page-properties-dialog]').waitFor({ state: 'hidden' });
        await ready(page);
        assert.match(await (await context.request.get(publicUrl)).text(), /Контакты после сохранения/);
        assert.equal((await (await context.request.get(endpoint)).json()).changed, false);

        const latest = await (await context.request.get(endpoint)).json();
        await context.request.post(endpoint, { form: { _token: editorToken, revision: latest.revision, title: latest.title, body: 'OTHER-TAB-PUBLIC', action: 'publish' } });
        await page.locator('[data-page-body]').fill('STALE-LOCAL-CONTENT');
        const conflict = page.waitForResponse(response => response.url() === endpoint && response.request().method() === 'POST');
        await buttons.click();
        assert.equal((await conflict).status(), 409);
        assert.equal(await page.locator('[data-page-body]').inputValue(), 'STALE-LOCAL-CONTENT');
        assert.match(await (await context.request.get(publicUrl)).text(), /OTHER-TAB-PUBLIC/);
        for (const width of [390, 320]) {
            await page.setViewportSize({ width, height: 900 });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            assert.equal(await buttons.count(), 1);
        }
        assert.deepEqual(errors, []);
        await context.close();
        console.log('PASS page Save immediately updates public content and title, no background persistence, stale-tab protection and mobile controls');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
