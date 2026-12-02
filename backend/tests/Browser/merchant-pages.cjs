const assert = require('node:assert/strict');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const qaRoot = 'C:/Users/perms/AppData/Local/ShopsBox/browser-qa';
const { chromium } = require(path.join(qaRoot, 'node_modules/playwright-core'));
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18084';
const compose = ['compose', '-p', process.env.SHOPSBOX_QA_PROJECT || 'shopsbox-crm-preview', '-f', process.env.SHOPSBOX_QA_COMPOSE || 'backend/var/crm-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/checkout-fixture.php'], { encoding: 'utf8' }));
const sql = q => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-v', 'ON_ERROR_STOP=1', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', q], { encoding: 'utf8' }).trim();
const index = origin + '/owner/store/pages';
const edit = index + '/contacts';
const publicRoot = origin + '/s/' + fixture.a.slug;
const data = p => p.locator('.merchant-editor').evaluate(f => Object.fromEntries(new FormData(f).entries()));
async function context(browser) {
    const c = await browser.newContext();
    c.setDefaultTimeout(30000);
    await c.route('**/*', route => { const u = new URL(route.request().url()); return u.origin === origin || u.hostname.endsWith('.shopsbox.local') ? route.continue() : route.abort(); });
    return c;
}
async function login(browser, account) {
    const c = await context(browser);
    const p = await c.newPage();
    await p.goto(origin + '/auth/login');
    const accept = p.locator('[data-cookie-accept]');
    if (await accept.isVisible()) await accept.click();
    await p.locator('[name=email]').fill(account.email);
    await p.locator('[name=password]').fill('Workflow-local-2026!');
    await p.getByRole('button', { name: 'Войти', exact: true }).click();
    await p.waitForURL(origin + '/owner');
    return { c, p };
}
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true, args: ['--host-resolver-rules=MAP *.shopsbox.local 127.0.0.1'] });
    try {
        const guest = await context(browser);
        for (const url of [index, edit, edit + '/preview']) assert.equal((await guest.request.get(url, { maxRedirects: 0 })).status(), 302);
        assert.equal((await guest.request.get(publicRoot + '/contacts')).status(), 404);
        const owner = await login(browser, fixture.a);
        const second = await login(browser, fixture.b);
        const p = owner.p;
        const errors = [];
        p.on('pageerror', e => errors.push(e.message));
        assert.equal((await p.goto(index)).status(), 200);
        assert.equal(await p.locator('.merchant-page-row').count(), 5);
        await p.goto(edit);
        let form = await data(p);
        assert.equal((await owner.c.request.post(edit, { form: { ...form, _token: 'invalid', action: 'publish' } })).status(), 403);
        assert.equal((await owner.c.request.post(edit, { form: { ...form, action: 'publish' } })).status(), 422);
        assert.equal((await owner.c.request.post(edit, { form: { ...form, action: 'save', body: 'PRIVATE-DRAFT-ONLY', store_id: fixture.b.store }, maxRedirects: 0 })).status(), 303);
        assert.equal((await guest.request.get(publicRoot + '/contacts')).status(), 404);
        assert.ok((await (await owner.c.request.get(edit + '/preview')).text()).includes('PRIVATE-DRAFT-ONLY'));
        assert.equal((await second.c.request.get(edit + '/preview?store_id=' + fixture.a.store)).status(), 404);
        await p.goto(edit);
        form = await data(p);
        const body = 'Продавец: Тестовый магазин QA\nКонтакты: merchant@example.test\nОбращения покупателей принимаются по электронной почте.\n<script id="merchant-injection">alert(1)</script>';
        assert.equal((await owner.c.request.post(edit, { form: { ...form, action: 'publish', body }, maxRedirects: 0 })).status(), 303);
        const page = await guest.newPage();
        const published = await page.goto(publicRoot + '/contacts?tracking=test');
        assert.equal(published.status(), 200);
        assert.ok(published.headers()['x-robots-tag'].includes('noindex'));
        assert.ok((await page.locator('.merchant-document-body').innerText()).includes('<script id="merchant-injection">'));
        assert.equal(await page.locator('#merchant-injection').count(), 0);
        assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'), origin + '/s/' + fixture.a.slug + '/contacts');
        assert.equal(await page.locator('meta[property="og:url"]').getAttribute('content'), await page.locator('link[rel=canonical]').getAttribute('href'));
        assert.equal((await guest.request.get(publicRoot + '/pages/contacts', { maxRedirects: 0 })).status(), 301);
        assert.equal((await guest.request.get(origin + '/s/' + fixture.b.slug + '/contacts')).status(), 404);
        await p.goto(edit);
        const publishedForm = await data(p);
        assert.equal((await owner.c.request.post(edit, { form: { ...publishedForm, action: 'save', body: 'PRIVATE-REVISION-TWO' }, maxRedirects: 0 })).status(), 303);
        assert.ok(!(await (await guest.request.get(publicRoot + '/contacts')).text()).includes('PRIVATE-REVISION-TWO'));
        assert.equal((await owner.c.request.post(edit, { form: { ...publishedForm, action: 'publish', body: 'STALE OVERWRITE' } })).status(), 422);
        await p.goto(edit);
        form = await data(p);
        assert.equal((await owner.c.request.post(edit, { form: { ...form, action: 'delete' } })).status(), 422);
        assert.equal(sql("SELECT count(*) FROM store_merchant_pages WHERE store_id='" + fixture.b.store + "'"), '0');

        const alias = 'pages-' + fixture.a.slug;
        sql("UPDATE stores SET public_subdomain='" + alias + "' WHERE id='" + fixture.a.store + "'");
        const host = 'http://' + alias + '.shopsbox.local:' + new URL(origin).port;
        await page.goto(host + '/contacts');
        assert.ok((await page.locator('.merchant-document-body').innerText()).includes('merchant@example.test'));
        assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'), host + '/contacts');
        assert.equal(await page.locator('.merchant-footer-links a').first().getAttribute('href'), '/contacts');
        await page.goto(host + '/');
        assert.equal(await page.locator('.merchant-footer-links a').first().getAttribute('href'), '/contacts');

        await p.goto(index);
        await p.locator('.merchant-create summary').click();
        await p.locator('.merchant-create-form [name=title]').fill('Гарантия магазина');
        await p.locator('.merchant-create-form [name=slug]').fill('warranty');
        await p.getByRole('button', { name: 'Создать черновик', exact: true }).click();
        await p.waitForURL(index + '/warranty');
        await p.locator('.merchant-editor [name=body]').fill('Гарантийные условия тестового магазина. Обращения принимаются по адресу merchant@example.test.');
        await p.getByRole('button', { name: 'Опубликовать страницу', exact: true }).click();
        await p.waitForLoadState('load');
        assert.equal((await guest.request.get(publicRoot + '/pages/warranty')).status(), 200);
        await page.goto(host + '/pages/warranty');
        assert.ok((await page.locator('h1').innerText()).includes('Гарантия'));

        sql("UPDATE stores SET publication_status='draft' WHERE id='" + fixture.a.store + "'");
        assert.equal((await guest.request.get(publicRoot + '/contacts')).status(), 404);
        assert.equal((await owner.c.request.get(edit + '/preview')).status(), 200);
        sql("UPDATE stores SET publication_status='published' WHERE id='" + fixture.a.store + "'");
        await p.goto(edit);
        form = await data(p);
        assert.equal((await owner.c.request.post(edit, { form: { ...form, action: 'unpublish' }, maxRedirects: 0 })).status(), 303);
        assert.equal((await guest.request.get(publicRoot + '/contacts')).status(), 404);
        const footer = await guest.request.get(publicRoot);
        assert.ok(!(await footer.text()).includes('href="/s/' + fixture.a.slug + '/contacts"'));
        await p.goto(edit);
        form = await data(p);
        assert.equal((await owner.c.request.post(edit, { form: { ...form, action: 'delete' }, maxRedirects: 0 })).status(), 303);
        assert.equal(sql("SELECT count(*) FROM store_merchant_pages WHERE store_id='" + fixture.a.store + "' AND slug='contacts'"), '0');
        sql("UPDATE users SET status='blocked' WHERE id='" + fixture.b.actor + "'");
        assert.equal((await second.c.request.get(index)).status(), 403);
        sql("UPDATE users SET status='active' WHERE id='" + fixture.b.actor + "'");

        for (const width of [1440, 390, 320]) {
            await p.setViewportSize({ width, height: 950 });
            await p.goto(index + '/warranty');
            assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Editor overflow ' + width);
            await p.screenshot({ path: path.join(qaRoot, 'merchant-editor-' + width + '.png'), fullPage: true });
            await page.setViewportSize({ width, height: 950 });
            await page.goto(host + '/pages/warranty');
            const accept = page.locator('[data-cookie-accept]');
            if (await accept.isVisible()) await accept.click();
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Document overflow ' + width);
            await page.screenshot({ path: path.join(qaRoot, 'merchant-document-' + width + '.png'), fullPage: true });
        }
        assert.deepEqual(errors, []);
        console.log('PASS private drafts, role/tenant/store isolation, CSRF, stale revisions, explicit publication, HTML escaping, custom pages, canonical redirects, published storefront requirement, alias subdomain, unpublish/delete and 320/390/1440px. No real merchant data used.');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
