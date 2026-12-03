const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const f = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/catalog-template-fixture.php'], { encoding: 'utf8' }));
const sql = query => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', query], { encoding: 'utf8' }).trim();
const theme = id => sql("SELECT theme_settings::text FROM stores WHERE id='" + id + "'");
const section = (id, surface, placement, visibility, text) => ({ id: 'section-' + id, surface, placement, visibility, rows: [{ id: 'row-' + id, columns: [{ id: 'column-' + id, span: 12, elements: [{ id: 'element-' + id, type: 'heading', text }] }] }] });
async function run() {
    const b = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const c = await b.newContext({ viewport: { width: 1440, height: 1000 } });
        await c.addInitScript(id => { try { localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off'); } catch {} }, f.a.store);
        await c.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
        const p = await c.newPage(); const errors = []; p.on('pageerror', e => errors.push(e.message));
        await p.goto(origin + '/auth/login'); if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
        await p.locator('[name=email]').fill(f.a.email); await p.locator('[name=password]').fill('Workflow-local-2026!'); await p.getByRole('button', { name: 'Войти', exact: true }).click(); await p.waitForURL(origin + '/owner');
        await p.goto(origin + '/owner/store/appearance'); await p.locator('[data-navigation-ready]').waitFor();
        const foreign = theme(f.b.store);
        const doc = { version: 1, sections: [section('first', 'catalog', 'before', 'first', 'Только первая страница'), section('always', 'catalog', 'after', 'all', 'На каждой странице'), section('product', 'product', 'after', 'first', 'Дополнение товара')] };
        doc.sections[0].rows[0].columns[0].elements.push({ id: 'element-html', type: 'html', html: '<b>HTML</b><script>parent.__escape=1</script><button onclick="parent.__escape=2">Probe</button>', height: 100 });
        const data = new URLSearchParams(await p.locator('form.appearance-layout').evaluate(form => new URLSearchParams(new FormData(form)).toString()));
        data.set('layout_document', JSON.stringify(doc)); doc.sections.forEach(section => data.append('enabled_sections[]', 'layout:' + section.id));
        const headers = { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' };
        const draft = await c.request.post(origin + '/owner/store/appearance/draft', { data: data.toString(), headers }); assert.equal(draft.status(), 200);
        assert.equal(JSON.parse(theme(f.a.store)).layout_document, undefined);
        data.set('appearance_version', (await draft.json()).version); data.set('appearance_action', 'publish');
        assert.equal((await c.request.post(origin + '/owner/store/appearance', { data: data.toString(), headers })).status(), 200);
        const base = origin + '/s/' + f.a.slug + '/products';
        const page = await c.newPage(); page.on('pageerror', e => errors.push(e.message)); await page.goto(base);
        await page.locator('.layout-html').scrollIntoViewIfNeeded(); await page.frameLocator('.layout-html').getByRole('button', { name: 'Probe' }).click(); assert.equal(await page.evaluate(() => window.__escape), undefined);
        await page.evaluate(() => { window.__header = document.querySelector('.storefront-header'); window.__first = document.querySelector('[data-template-visibility=first]'); window.__originalDocument = document; });
        assert.equal(await page.locator('[data-catalog-component] .product-card').count(), 12);
        const names = await page.locator('[data-catalog-component] h2').allTextContents();
        const response = page.waitForResponse(r => r.url() === base + '?page=2' && r.request().headers()['x-shopsbox-catalog'] === '1');
        await page.getByRole('link', { name: 'Страница 2', exact: true }).click();
        const fragment = await (await response).json(); assert.ok(!fragment.html.includes('storefront-header')); assert.ok(!fragment.html.includes('data-template-visibility'));
        await page.waitForFunction(() => document.querySelector('[data-catalog-component]').dataset.catalogPage === '2');
        assert.ok(await page.evaluate(() => window.__originalDocument === document && window.__header === document.querySelector('.storefront-header') && window.__first === document.querySelector('[data-template-visibility=first]')));
        assert.equal(await page.locator('[data-template-visibility=first]').isVisible(), false); assert.equal(await page.locator('[data-template-visibility=all]').isVisible(), true);
        assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'), base + '?page=2');
        assert.ok(!(await page.locator('[data-catalog-component] h2').allTextContents()).some(name => names.includes(name)));
        await page.getByRole('link', { name: 'Страница 3', exact: true }).click(); await page.waitForFunction(() => document.querySelector('[data-catalog-component]').dataset.catalogPage === '3'); assert.equal(await page.locator('[data-catalog-component] .product-card').count(), 6);
        await page.goBack(); await page.waitForFunction(() => document.querySelector('[data-catalog-component]').dataset.catalogPage === '2');
        await page.goBack(); await page.waitForFunction(() => document.querySelector('[data-catalog-component]').dataset.catalogPage === '1'); assert.equal(await page.locator('[data-template-visibility=first]').isVisible(), true);
        const delayed = base + '?page=2';
        await page.route(delayed, async r => { await new Promise(resolve => setTimeout(resolve, 800)); await r.continue().catch(() => {}); });
        await page.getByRole('link', { name: 'Страница 2', exact: true }).click(); await page.getByRole('link', { name: 'Страница 3', exact: true }).click(); await page.waitForFunction(() => document.querySelector('[data-catalog-component]').dataset.catalogPage === '3'); await page.waitForTimeout(1000); assert.equal(await page.locator('[data-catalog-component]').getAttribute('data-catalog-page'), '3'); await page.unroute(delayed);
        await page.route(delayed, r => r.request().resourceType() === 'fetch' ? r.abort() : r.continue());
        await page.getByRole('link', { name: 'Страница 2', exact: true }).click(); await page.waitForURL(delayed); await page.unroute(delayed);
        assert.equal(await page.locator('[data-template-visibility=first]').count(), 0);
        await page.getByRole('link', { name: 'Страница 1', exact: true }).click(); await page.waitForURL(base); assert.equal(await page.locator('[data-template-visibility=first]').isVisible(), true);
        const nojs = await b.newContext({ javaScriptEnabled: false }); const raw = await nojs.newPage();
        await raw.goto(base + '?page=2'); assert.equal(await raw.locator('[data-template-visibility=first]').count(), 0); assert.equal(await raw.locator('[data-catalog-component] .product-card').count(), 12); await raw.getByRole('link', { name: 'Страница 3', exact: true }).click(); assert.equal(await raw.locator('[data-catalog-component] .product-card').count(), 6); await nojs.close();
        for (const invalid of ['0', '-1', 'x', '4', '100001', '1.5']) assert.equal((await c.request.get(base + '?page=' + invalid)).status(), 404);
        const host = await c.request.get(origin + '/categories/' + f.a.category + '?page=2', { headers: { Host: f.a.slug + '.shopsbox.local', 'X-ShopsBox-Catalog': '1' } }); assert.equal(host.status(), 200); assert.ok((await host.json()).canonical.endsWith('/categories/' + f.a.category + '?page=2'));
        for (const width of [1440, 768, 390, 320]) {
            await page.setViewportSize({ width, height: 1000 });
            for (const route of [base, origin + '/s/' + f.a.slug + '/products/test-product']) {
                await page.goto(route); assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)); assert.equal(await page.locator('h1').count(), 1);
            }
        }
        await page.goto(origin + '/s/' + f.a.slug); assert.equal(await page.locator('.layout-section').count(), 0);
        assert.equal(theme(f.b.store), foreign); assert.deepEqual(errors, []);
        console.log('PASS bounded catalog pages, fragment-only updates, first/all sections, Back/URL/canonical, direct/no-JS pages, races/fallback, scoped hosts, isolated HTML and 320-1440px');
    } finally { await b.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
