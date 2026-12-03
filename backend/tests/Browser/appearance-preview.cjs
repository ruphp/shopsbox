const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18092';
const compose = ['compose', '-p', process.env.SHOPSBOX_QA_PROJECT || 'shopsbox-appearance-verify', '-f', process.env.SHOPSBOX_QA_COMPOSE || 'backend/var/appearance-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/appearance-preview-fixture.php'], { encoding: 'utf8' }));
const sql = q => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-v', 'ON_ERROR_STOP=1', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', q], { encoding: 'utf8' }).trim();
const theme = account => sql("SELECT theme_settings::text FROM stores WHERE id='" + account.store + "'");
const original = theme(fixture.a);
const foreign = theme(fixture.b);
const canvasPath = '/owner/store/appearance/canvas';
const publicPath = '/s/' + fixture.a.slug;
async function context(browser) {
    const c = await browser.newContext();
    await c.addInitScript(ids => ids.forEach(id => localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off')), [fixture.a.store, fixture.b.store]);
    await c.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    return c;
}
async function login(browser, account) {
    const c = await context(browser);
    const p = await c.newPage();
    await p.goto(origin + '/auth/login');
    if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
    await p.locator('[name=email]').fill(account.email);
    await p.locator('[name=password]').fill('Workflow-local-2026!');
    await p.getByRole('button', { name: 'Войти', exact: true }).click();
    await p.waitForURL(origin + '/owner');
    return { c, p };
}
async function settled(p) {
    await p.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));
    await p.locator('[data-appearance-frame].is-ready').waitFor();
}
const form = p => p.locator('form.appearance-layout').evaluate(f => Object.fromEntries(new FormData(f)));
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    const errors = [];
    try {
        const guest = await context(browser);
        assert.equal((await guest.request.get(origin + canvasPath)).status(), 401);
        assert.equal((await guest.request.post(origin + canvasPath)).status(), 401);
        const owner = await login(browser, fixture.a);
        const second = await login(browser, fixture.b);
        const p = owner.p;
        p.on('pageerror', error => errors.push(error.message));
        p.on('response', async response => { if (response.url().endsWith('/canvas') && response.status() >= 400) console.log('CANVAS', response.status(), await response.text()); });
        await p.setViewportSize({ width: 1440, height: 1000 });
        await p.goto(origin + '/owner/store/appearance');
        await settled(p);
        const frame = p.frameLocator('[data-appearance-frame]');
        assert.equal(await p.locator('script[src^="https://"], [data-cookie-banner]').count(), 0);
        assert.equal(await frame.locator('h1').innerText(), 'Published QA');
        assert.equal(await frame.locator('.product-card').count(), 1);
        assert.equal(await frame.locator('.storefront-review-grid > article').count(), 3);
        assert.equal(await frame.locator('.storefront-benefit-grid > article').count(), 3);
        assert.equal(await frame.locator('.storefront-faq-list details').count(), 2);
        await frame.locator('.product-media img').scrollIntoViewIfNeeded();
        await p.waitForFunction(() => {
            const img = document.querySelector('[data-appearance-frame]').contentDocument.querySelector('.product-media img');
            return img?.complete && img.naturalWidth > 0;
        });
        assert.equal(await frame.locator('script[src^="https://"], [data-cookie-banner]').count(), 0);
        assert.equal(await frame.locator('.storefront-slider-arrow').count(), 0);
        assert.equal(await frame.locator('.storefront-hero-actions a').count(), 1);
        assert.equal(theme(fixture.a), original);
        const initialForm = await form(p);
        assert.equal((await owner.c.request.post(origin + canvasPath, { form: { ...initialForm, _token: 'invalid' } })).status(), 403);
        console.log('PASS real storefront cards/images/reviews/benefits/FAQ; read-only initial preview and CSRF');

        await frame.locator('h1').click();
        const title = p.locator('[data-hero-slide] [data-slide-field=title]').first();
        await title.fill('Unsaved QA');
        await settled(p);
        assert.equal(await frame.locator('h1').innerText(), 'Unsaved QA');
        assert.equal(theme(fixture.a), original);
        assert.ok((await (await guest.request.get(origin + publicPath)).text()).includes('Published QA'));
        const readonly = await owner.c.request.post(origin + canvasPath, { form: { ...await form(p), appearance_action: 'publish', store_id: fixture.b.store } });
        assert.equal(readonly.status(), 200);
        assert.ok(readonly.headers()['cache-control'].includes('no-store'));
        assert.ok(readonly.headers()['x-robots-tag'].includes('noindex'));
        assert.ok(readonly.headers()['content-security-policy'].includes("connect-src 'none'"));
        assert.ok((await readonly.text()).includes('Unsaved QA'));
        assert.equal(theme(fixture.a), original);
        assert.equal(theme(fixture.b), foreign);
        assert.equal((await owner.c.request.post(origin + canvasPath, { form: { ...await form(p), logo_image_id: fixture.b.media } })).status(), 422);
        sql("UPDATE users SET status='blocked' WHERE id='" + fixture.b.actor + "'");
        assert.equal((await second.c.request.get(origin + canvasPath)).status(), 403);
        sql("UPDATE users SET status='active' WHERE id='" + fixture.b.actor + "'");
        sql("UPDATE user_roles SET store_id='" + fixture.a.store + "' WHERE user_id='" + fixture.b.actor + "'");
        assert.equal((await second.c.request.get(origin + canvasPath)).status(), 403);
        sql("DELETE FROM user_roles WHERE user_id='" + fixture.b.actor + "'");
        assert.equal((await second.c.request.get(origin + canvasPath)).status(), 403);

        await title.fill('');
        await p.waitForFunction(() => document.querySelector('[data-preview-status]')?.classList.contains('is-error'));
        assert.equal(await frame.locator('h1').innerText(), 'Unsaved QA');
        await title.fill('Latest QA');
        await title.fill('Final QA');
        await settled(p);
        assert.equal(await frame.locator('h1').innerText(), 'Final QA');
        await p.route('**/appearance/canvas', async route => {
            if (route.request().method() === 'POST' && route.request().postData()?.includes('Slow QA')) {
                const response = await route.fetch();
                await new Promise(resolve => setTimeout(resolve, 1500));
                await route.fulfill({ response }).catch(() => {});
            } else await route.continue();
        });
        const slow = p.waitForRequest(request => request.url().endsWith('/canvas') && request.method() === 'POST' && request.postData()?.includes('Slow QA'));
        await title.fill('Slow QA');
        await slow;
        await title.fill('Fast QA');
        await settled(p);
        await p.waitForTimeout(1700);
        assert.equal(await frame.locator('h1').innerText(), 'Fast QA');
        await p.unroute('**/appearance/canvas');
        await p.route('**/appearance/canvas', route => route.abort());
        await title.fill('Retry QA');
        await p.waitForFunction(() => document.querySelector('[data-preview-status]')?.classList.contains('is-error'));
        assert.equal(await frame.locator('h1').innerText(), 'Fast QA');
        await p.unroute('**/appearance/canvas');
        await p.locator('[data-preview-refresh]').click();
        await settled(p);
        assert.equal(await frame.locator('h1').innerText(), 'Retry QA');
        await title.fill('Final QA');
        await settled(p);
        console.log('PASS unsaved preview, publish-action tampering without writes, store/media isolation, validation and latest input');

        await frame.locator('.storefront-featured h2').click();
        await p.locator('[data-product-columns]').first().selectOption('5');
        await settled(p);
        assert.equal(await frame.locator('.storefront-product-grid.columns-5').count(), 1);
        await frame.locator('.storefront-benefits').hover();
        await frame.locator('.storefront-benefits [data-builder-action=hide]').click();
        await settled(p);
        assert.equal(await frame.locator('.storefront-benefits').count(), 0);
        await p.locator('[data-block-library-open]').first().click();
        await p.locator('[data-preview-add=benefits]').click();
        await settled(p);
        assert.equal(await frame.locator('.storefront-benefits').count(), 1);
        await frame.locator('.storefront-reviews').hover();
        await frame.locator('.storefront-reviews [data-builder-action=up]').click();
        await settled(p);
        const order = await frame.locator('[data-storefront-section]').evaluateAll(items => items.map(item => item.dataset.storefrontSection));
        assert.ok(order.indexOf('reviews') < order.indexOf('benefits'));
        const url = await frame.locator('html').evaluate(() => location.href);
        await frame.locator('.product-card h3 a').click();
        assert.equal(await frame.locator('html').evaluate(() => location.href), url);
        assert.equal(theme(fixture.a), original);

        await frame.locator('h1').click();
        await p.locator('[data-slide-add]').click();
        await p.locator('[data-hero-slide] [data-slide-field=title]').last().fill('Second slide');
        await settled(p);
        assert.equal(await frame.locator('.storefront-slider-arrow').count(), 2);
        assert.ok((await frame.locator('[data-hero-slide].is-active').innerText()).includes('Second slide'));
        await p.locator('[data-hero-slide] [data-slide-remove]').last().click();
        await settled(p);
        assert.equal(await frame.locator('.storefront-slider-arrow').count(), 0);
        await p.locator('[data-block-library-open]').first().click();
        await p.locator('[data-block-library-dialog] [data-product-block-add]').click();
        await p.locator('[data-product-title]').last().fill('Second collection');
        await settled(p);
        assert.equal(await frame.locator('.storefront-featured').count(), 2);
        await p.locator('[data-product-block-remove]').last().click();
        await settled(p);
        assert.equal(await frame.locator('.storefront-featured').count(), 1);
        await frame.locator('.storefront-reviews').hover();
        await frame.locator('.storefront-reviews [data-builder-action=drag]').evaluate(handle => {
            const doc = handle.ownerDocument;
            const transfer = new DataTransfer();
            handle.dispatchEvent(new DragEvent('dragstart', { bubbles: true, dataTransfer: transfer }));
            const target = doc.querySelector('.storefront-featured');
            const top = target.getBoundingClientRect().top;
            target.dispatchEvent(new DragEvent('dragover', { bubbles: true, cancelable: true, clientY: top + 1, dataTransfer: transfer }));
            handle.dispatchEvent(new DragEvent('dragend', { bubbles: true, dataTransfer: transfer }));
        });
        await settled(p);
        const dragged = await frame.locator('[data-storefront-section]').evaluateAll(items => items.map(item => item.dataset.storefrontSection));
        assert.ok(dragged.indexOf('reviews') < dragged.indexOf('product:featured'));
        assert.equal(theme(fixture.a), original);
        console.log('PASS slide add/remove, multiple collection add/remove and canvas drag ordering without writes');
        await frame.locator('.storefront-faq').hover();
        await frame.locator('.storefront-faq [data-builder-action=edit]').click();
        await p.locator('[name="faqs[0][question]"]').fill('</script><script>window.__preview_qa=1</script>');
        await settled(p);
        assert.equal(await frame.locator('html').evaluate(() => window.__preview_qa), undefined);

        for (const [device, width] of [['desktop', 1280], ['tablet', 768], ['mobile', 390]]) {
            await p.locator(`button[data-preview-device="${device}"]`).click();
            assert.equal(await frame.locator('html').evaluate(() => innerWidth), width);
        }
        await p.locator('button[name=appearance_action][value=draft]').first().click();
        await p.waitForURL(/draft_saved=1/);
        await settled(p);
        const draft = JSON.parse(theme(fixture.a));
        assert.equal(draft.hero_title, 'Published QA');
        assert.equal(draft.appearance_draft.hero_title, 'Final QA');
        assert.ok((await (await guest.request.get(origin + publicPath)).text()).includes('Published QA'));
        assert.equal((await owner.c.request.get(origin + '/owner/store/appearance/preview')).status(), 200);
        await p.locator('button[name=appearance_action][value=publish]').first().click();
        await p.waitForURL(/published=1/);
        await settled(p);
        const published = JSON.parse(theme(fixture.a));
        assert.equal(published.hero_title, 'Final QA');
        assert.equal(published.appearance_draft, undefined);
        const publicHtml = await (await guest.request.get(origin + publicPath)).text();
        assert.ok(publicHtml.includes('Final QA'));
        assert.ok(!publicHtml.includes('appearance-canvas.css'));
        assert.ok(!publicHtml.includes('<script>window.__preview_qa'));
        const publishedPage = await guest.newPage();
        for (const width of [1280, 768, 390]) {
            await publishedPage.setViewportSize({ width, height: 1000 });
            await publishedPage.goto(origin + publicPath);
            await p.locator('button[data-preview-device="' + ({ 1280: 'desktop', 768: 'tablet', 390: 'mobile' }[width]) + '"]').click();
            const styles = el => {
                const s = getComputedStyle(el);
                return [s.fontFamily, s.fontSize, s.paddingTop, s.gridTemplateColumns, s.borderRadius, Math.round(el.getBoundingClientRect().width)];
            };
            for (const selector of ['.storefront-hero-content h1', '.storefront-product-grid', '.storefront-review-grid']) {
                assert.deepEqual(await frame.locator(selector).evaluate(styles), await publishedPage.locator(selector).evaluate(styles), width + selector);
            }
            for (const json of await publishedPage.locator('script[type="application/ld+json"]').allTextContents()) JSON.parse(json);
            assert.equal(await publishedPage.evaluate(() => window.__preview_qa), undefined);
        }
        console.log('PASS contextual selection/hide/add/reorder, real device widths, blocked navigation, explicit draft and publication');
        const output = path.resolve(__dirname, '../../var/appearance-preview-qa');
        fs.mkdirSync(output, { recursive: true });
        for (const width of [1440, 390]) {
            await p.setViewportSize({ width, height: 1000 });
            await p.locator('button[data-preview-device="' + (width === 390 ? 'mobile' : 'desktop') + '"]').click();
            assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            await p.screenshot({ path: path.join(output, 'editor-' + width + '.png'), fullPage: true });
        }
        assert.deepEqual(errors, []);
        assert.equal(theme(fixture.b), foreign);
        console.log('PASS responsive editor screenshots and no JavaScript errors. Synthetic QA only.');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
