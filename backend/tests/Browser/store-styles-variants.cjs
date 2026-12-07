const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18096';
const variantOnly = process.env.SHOPSBOX_QA_VARIANT_ONLY === '1';
const compose = ['compose', '-p', process.env.SHOPSBOX_QA_PROJECT || 'shopsbox-styles-verify', '-f', process.env.SHOPSBOX_QA_COMPOSE || 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/styles-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/variant-gallery-fixture.php'], { encoding: 'utf8' }));
const sql = q => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-v', 'ON_ERROR_STOP=1', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', q], { encoding: 'utf8' }).trim();
const stored = () => sql("SELECT theme_settings::text FROM stores WHERE id='" + fixture.a.store + "'");
const form = locator => locator.evaluate(f => Object.fromEntries(new FormData(f)));
async function settled(p) { await p.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent)); }
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        await context.addInitScript(id => localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off'), fixture.a.store);
        await context.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
        const p = await context.newPage(); const errors = []; p.on('pageerror', e => errors.push(e.message));
        await p.goto(origin + '/auth/login');
        if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
        await p.locator('[name=email]').fill(fixture.a.email); await p.locator('[name=password]').fill('Workflow-local-2026!');
        await p.getByRole('button', { name: 'Войти', exact: true }).click(); await p.waitForURL(origin + '/owner');
        const output = path.resolve(__dirname, '../../var/styles-variants-qa'); fs.mkdirSync(output, { recursive: true });
        if (!variantOnly) {
        const saveStyleDraft = async () => {
            await Promise.all([p.waitForEvent('domcontentloaded'),p.locator('button[name=appearance_action][value=draft]').first().click()]);
            await settled(p);
        };
        await p.goto(origin + '/owner/store/appearance'); await settled(p);
        const before = stored();
        await p.locator('[data-navigation-screen]').getByRole('button', {name:'Стиль', exact:true}).click();
        assert.equal(await p.locator('fieldset[data-editor-panel=style]:visible').count(), 0);
        await p.locator('[data-navigation-screen]').getByRole('button', { name: 'Скругления', exact: false }).click();
        assert.equal(await p.locator('fieldset[data-editor-panel=style]:visible').count(), 1);
        const radius = p.locator('[data-design-field=card_radius]');
        await radius.locator('[data-design-inherit]').uncheck(); await radius.locator('[data-design-value]').fill('24');
        await settled(p);
        const frame = p.frameLocator('[data-appearance-frame]');
        await p.waitForFunction(() => {const card=document.querySelector('[data-appearance-frame]')?.contentDocument?.querySelector('.product-card');return card && getComputedStyle(card).borderRadius==='24px';});
        assert.equal(await frame.locator('.product-card').first().evaluate(e => getComputedStyle(e).borderRadius), '24px');
        assert.equal(stored(), before);
        await saveStyleDraft();
        await p.locator('[data-navigation-back]').click();
        await p.locator('[data-navigation-screen]').getByRole('button', { name: 'Отступы и сетка', exact: false }).click();
        const spacing = p.locator('[data-design-field=section_space]'); await spacing.locator('[data-design-inherit]').uncheck(); await spacing.locator('[data-design-value]').fill('64');
        await settled(p);
        await p.waitForFunction(() => { const el = document.querySelector('[data-appearance-frame]')?.contentDocument?.querySelector('.storefront-featured'); return el && getComputedStyle(el).paddingTop === '64px'; });
        assert.equal(await frame.locator('.storefront-featured').evaluate(e => getComputedStyle(e).paddingTop), '64px');
        const padding = p.locator('[data-design-field=card_padding]'); await padding.locator('[data-design-inherit]').uncheck(); await padding.locator('[data-design-value]').fill('32'); await settled(p);
        await p.waitForFunction(() => { const el = document.querySelector('[data-appearance-frame]')?.contentDocument?.querySelector('.product-card-body'); return el && getComputedStyle(el).paddingTop === '32px'; });
        const payload = await form(p.locator('form.appearance-layout'));
        assert.equal((await context.request.post(origin + '/owner/store/appearance/canvas', { form: { ...payload, 'design_tokens[card_radius]': '999' } })).status(), 422);
        await saveStyleDraft();
        await p.locator('[data-navigation-back]').click();
        await p.locator('[data-navigation-screen]').getByRole('button', { name: 'Цвета', exact: false }).click();
        await p.locator('[data-design-field=heading_color] [data-design-inherit]').uncheck();
        await p.locator('[data-design-field=heading_color] [data-design-value]').fill('#186c51'); await settled(p);
        await p.screenshot({ path: path.join(output, 'style-colors-desktop.png'), fullPage: true });
        await saveStyleDraft();
        await p.locator('[data-navigation-back]').click();
        await p.screenshot({ path: path.join(output, 'style-menu-desktop.png'), fullPage: true });
        await p.locator('button[name=appearance_action][value=draft]').first().click(); await p.waitForURL(/draft_saved=1/); await settled(p);
        assert.equal(JSON.parse(stored()).appearance_draft.design_tokens.card_radius, 24);
        await p.locator('button[name=appearance_action][value=publish]').first().click(); await p.waitForURL(/published=1/); await settled(p);
        console.log('PASS YOOtheme-style drill-down, inheritance, exact live style preview, server validation and explicit draft/publication');
        }

        await p.goto(origin + '/owner/products/' + fixture.a.product);
        const variantForm = p.locator('form[action$="/variants/' + fixture.a.variant + '"]');
        const variantPayload = await form(variantForm);
        const variantPath = origin + '/owner/products/' + fixture.a.product + '/variants/' + fixture.a.variant;
        assert.equal((await context.request.post(variantPath, { form: { ...variantPayload, 'gallery_media_ids[]': fixture.b.media } })).status(), 422);
        assert.equal((await context.request.post(variantPath, { form: { ...variantPayload, _token: 'bad' } })).status(), 422);
        const uploadPath = variantPath + '/image';
        assert.equal((await context.request.post(uploadPath, { form: { _token: 'bad' } })).status(), 403);
        const imageFile = fs.readFileSync(path.resolve(__dirname, '../../public/assets/demo/mug-1.jpg'));
        const upload = await context.request.post(uploadPath, { multipart: { _token: variantPayload._token, image: { name: 'cup.jpg', mimeType: 'image/jpeg', buffer: imageFile } }, maxRedirects: 0 });
        assert.equal(upload.status(), 302);
        await p.goto(origin + '/owner/media');
        const csrf = await p.locator('form[action$="/owner/media/upload"] input[name=_token]').inputValue();
        const deletion = await context.request.post(origin + '/owner/media/' + fixture.a.photos[0] + '/delete', { form: { _token: csrf }, maxRedirects: 0 });
        assert.ok(deletion.headers().location.includes('error=used'), deletion.headers().location);
        console.log('PASS variant media ownership/CSRF, direct local upload and referenced-media deletion lock');

        const productUrl = origin + '/s/' + fixture.a.slug + '/products/' + sql("SELECT slug FROM products WHERE id='" + fixture.a.product + "'");
        for (const [mode, expectedCount, expectedFirst] of [['automatic', 2, 'starter-kit-1.jpg']]) {
            await p.goto(origin + '/owner/products/' + fixture.a.product);
            const form = p.locator('form[action$="/variants/' + fixture.a.variant + '"]');
            await form.locator('xpath=ancestor::details').locator(':scope > summary').click();
            await form.locator('.variant-gallery-settings summary').click();
            assert.equal(await form.locator('[name=gallery_mode]').count(), 0);
            assert.equal(await form.locator('[name=gallery_in_general]').count(), 0);
            await form.getByRole('button', { name: 'Сохранить вариант', exact: true }).click();
            await p.waitForURL(/notice=structure/);
            await p.goto(productUrl);
            await p.locator('[data-variant-choice="' + fixture.a.variant + '"]').click();
            assert.equal(await p.locator('[data-gallery-image]').count(), expectedCount);
            assert.ok((await p.locator('[data-gallery-main]').getAttribute('src')).endsWith(expectedFirst), mode + ': ' + await p.locator('[data-gallery-main]').getAttribute('src'));
        }
        await p.goto(productUrl);
        assert.equal(await p.locator('[data-gallery-image]').count(), 2);
        await p.locator('[data-variant-choice="' + fixture.a.variant + '"]').click();
        assert.equal(await p.locator('[name=variant_id]').inputValue(), fixture.a.variant);
        await p.locator('[data-variant-choice="' + fixture.a.variant + '"]').click();
        assert.equal(await p.locator('[name=variant_id]').inputValue(), fixture.a.variant);
        assert.equal(await p.locator('[data-gallery-image]').count(), 2);
        assert.ok((await p.locator('[data-gallery-main]').getAttribute('src')).endsWith('starter-kit-1.jpg'));
        await p.locator('[data-gallery-expand]').click();
        assert.ok((await p.locator('[data-lightbox-image]').getAttribute('src')).endsWith('starter-kit-1.jpg'));
        await p.locator('[data-lightbox-close]').click();
        await p.locator('[data-variant-choice="' + fixture.a.gift + '"]').click();
        assert.equal(await p.locator('[name=variant_id]').inputValue(), fixture.a.gift);
        assert.equal(await p.locator('[data-gallery-image]').count(), 2);
        assert.ok((await p.locator('[data-variant-price]').innerText()).includes('450'));
        await p.locator('[name=variant_id]').evaluate(select => { select.value = ''; select.dispatchEvent(new Event('change', {bubbles: true})); });
        assert.ok((await p.locator('[data-gallery-main]').getAttribute('src')).endsWith('hoodie-1.jpg'));
        await p.locator('[data-variant-choice="' + fixture.a.gift + '"]').click();
        await p.getByRole('button', { name: 'Добавить в корзину', exact: true }).click();
        await p.waitForURL(/\/cart/);
        assert.ok((await p.locator('body').innerText()).includes('Подарочная'));
        for (const width of [1440, 768, 390, 320]) {
            await p.setViewportSize({ width, height: 1000 }); await p.goto(productUrl);
            await p.locator('[data-variant-choice="' + fixture.a.variant + '"]').click();
            await p.locator('[data-gallery-main]').scrollIntoViewIfNeeded();
            await p.waitForFunction(() => { const img = document.querySelector('[data-gallery-main]'); return img.complete && img.naturalWidth > 0; });
            assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'product overflow ' + width);
            await p.screenshot({ path: path.join(output, 'variant-' + width + '.png'), fullPage: true });
        }
        if (!variantOnly) {
            await p.goto(origin + '/owner/store/appearance'); await settled(p);
            await p.locator('[data-navigation-screen]').getByRole('button', {name:'Стиль',exact:true}).click();
            assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            await p.screenshot({ path: path.join(output, 'style-menu-mobile.png'), fullPage: true });
        }
        assert.deepEqual(errors, []);
        fs.writeFileSync(path.join(output, 'fixture.json'), JSON.stringify({ origin, email: fixture.a.email, productUrl }));
        console.log('PASS clickable variant buttons, replace/append/general galleries, uploaded photo, zoom/lightbox, cart variant, 320-1440px and no JS errors');
    } finally { await browser.close(); }
}
run().catch(e => { console.error(e); process.exitCode = 1; });
