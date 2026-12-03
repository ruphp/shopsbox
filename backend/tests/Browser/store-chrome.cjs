const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18100';
const compose = ['compose', '-p', process.env.SHOPSBOX_QA_PROJECT || 'shopsbox-chrome-verify', '-f', process.env.SHOPSBOX_QA_COMPOSE || 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/chrome-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/store-chrome-fixture.php'], { encoding: 'utf8' }));
const sql = q => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-v', 'ON_ERROR_STOP=1', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', q], { encoding: 'utf8' }).trim();
const theme = a => sql("SELECT theme_settings::text FROM stores WHERE id='" + a.store + "'");
async function settled(p) { await p.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent)); await p.locator('[data-appearance-frame].is-ready').waitFor(); }
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const c = await browser.newContext({ viewport: { width: 1440, height: 1100 } });
        await c.addInitScript(id => localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off'), fixture.a.store);
        await c.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
        const p = await c.newPage(); const errors = []; p.on('pageerror', e => errors.push(e.message)); p.on('dialog', d => d.accept());
        await p.goto(origin + '/auth/login'); if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
        await p.locator('[name=email]').fill(fixture.a.email); await p.locator('[name=password]').fill('Workflow-local-2026!'); await p.getByRole('button', { name: 'Войти', exact: true }).click(); await p.waitForURL(origin + '/owner');
        await p.goto(origin + '/owner/store/appearance'); await settled(p);
        const before = theme(fixture.a), foreign = theme(fixture.b);
        const frame = p.frameLocator('[data-appearance-frame]');
        await frame.locator('.storefront-header .brand').click();
        const header = p.locator('[data-config-section=header]'); const footer = p.locator('[data-config-section=footer]');
        assert.ok(!await header.evaluate(e => e.classList.contains('is-collapsed')));
        await header.locator('[name="chrome[header][brand_text]"]').fill('Магазин свежих идей');
        await header.locator('[name="chrome[header][tagline]"]').fill('Подарки и полезные вещи');
        await header.locator('[name=logo_image_id][value="' + fixture.a.media + '"]').locator('..').click();
        await header.locator('[name=show_store_name_with_logo]').check();
        await header.locator('[name="chrome[header][logo_height]"]').fill('56');
        await settled(p);
        assert.equal(await frame.locator('.chrome-tagline').innerText(), 'Подарки и полезные вещи');
        assert.equal(await frame.locator('.storefront-brand-name').innerText(), 'Магазин свежих идей');
        assert.equal(await frame.locator('.storefront-logo').evaluate(e => getComputedStyle(e).height), '56px');
        const add = async (part, label, type, target) => {
            const panel = p.locator('[data-config-section=' + part + ']');
            await panel.locator('[data-link-add]').click(); const row = panel.locator('[data-chrome-link]').last();
            await row.locator('[data-link-field=label]').fill(label); await row.locator('[data-link-field=type]').selectOption(type);
            if (target) { const field = row.locator('[data-link-field=target]'); if (['category', 'page'].includes(type)) await field.selectOption(target); else await field.fill(target); }
            await settled(p); return row;
        };
        await add('header', 'О магазине', 'page', fixture.a.page);
        await add('header', 'Подарки', 'category', fixture.a.category);
        const custom = await add('header', 'Каталог в новой вкладке', 'url', '/products'); await custom.locator('[data-link-field=new_tab]').check(); await settled(p);
        assert.equal(await frame.locator('.storefront-menu a[href="/s/' + fixture.a.slug + '/pages/' + fixture.a.page + '"]').count(), 1);
        assert.equal(await frame.locator('.storefront-menu a[href="/s/' + fixture.a.slug + '/categories/' + fixture.a.category + '"]').count(), 1);
        assert.equal(await frame.getByRole('link', { name: 'Каталог в новой вкладке', exact: true }).getAttribute('rel'), 'noopener noreferrer');
        await custom.locator('[data-link-up]').click(); await settled(p);
        await p.locator('[data-history-undo]').click(); await settled(p);
        assert.equal(await header.locator('[data-chrome-link]').last().locator('[data-link-field=label]').inputValue(), 'Каталог в новой вкладке');
        await header.locator('[name="chrome[header][layout]"]').selectOption('stacked'); await settled(p); assert.equal(await frame.locator('.chrome-stacked').count(), 1);
        await header.locator('[name="chrome[header][layout]"]').selectOption('inline'); await header.locator('[name="chrome[header][show_phone]"][type=checkbox]').check(); await settled(p);
        await frame.locator('.storefront-footer').scrollIntoViewIfNeeded(); await frame.locator('.storefront-footer').click({ position: { x: 20, y: 15 } });
        await footer.locator('[name="chrome[footer][layout]"]').selectOption('columns');
        await footer.locator('[name="chrome[footer][text]"]').fill('Помогаем подобрать подарки.\nДоставка по России.');
        await footer.locator('[name="chrome[footer][copyright]"]').fill('Магазин свежих идей');
        await footer.locator('[name="chrome[footer][show_contacts]"][type=checkbox]').check();
        await footer.locator('[name="chrome[footer][show_logo]"][type=checkbox]').check();
        for (const [key, value] of [['background', '#163c32'], ['text_color', '#ffffff']]) {
            const field = footer.locator('[name="chrome[footer][' + key + ']"]'); await field.locator('..').locator('[data-chrome-inherit]').uncheck(); await field.fill(value);
        }
        await add('footer', 'Каталог', 'catalog');
        await settled(p);
        assert.equal(await frame.locator('.chrome-footer-contacts a[href^="mailto:"]').innerText(), 'store@example.test');
        assert.ok(await frame.locator('.merchant-footer-links').innerText().then(text => text.includes('Персональные данные')));
        assert.equal(theme(fixture.a), before);
        const payload = await p.locator('form.appearance-layout').evaluate(f => new URLSearchParams(new FormData(f)).toString());
        for (const [type, target] of [['category', fixture.b.category], ['page', fixture.b.page], ['url', 'javascript:alert(1)']]) {
            const data = new URLSearchParams(payload); data.set('chrome[header][links][2][type]', type); data.set('chrome[header][links][2][target]', target);
            const response = await c.request.post(origin + '/owner/store/appearance/canvas', { data: data.toString(), headers: { 'Content-Type': 'application/x-www-form-urlencoded' } }); assert.equal(response.status(), 422);
        }
        await footer.locator('[name="chrome[footer][text]"]').fill('<script>window.__chrome_xss=1</script>'); await settled(p); assert.equal(await frame.locator('html').evaluate(() => window.__chrome_xss), undefined);
        await footer.locator('[name="chrome[footer][text]"]').fill('Помогаем подобрать подарки.\nДоставка по России.'); await settled(p);
        console.log('PASS header/footer real preview, own pages/categories, ordered navigation + undo, logo/text/contacts, safe URLs, escaped content and protected legal links');
        await p.locator('button[name=appearance_action][value=draft]').first().click(); await p.waitForURL(/draft_saved=1/); await settled(p);
        assert.equal(JSON.parse(theme(fixture.a)).chrome, undefined); assert.equal(JSON.parse(theme(fixture.a)).appearance_draft.chrome.header.brand_text, 'Магазин свежих идей');
        await p.locator('button[name=appearance_action][value=publish]').first().click(); await p.waitForURL(/published=1/); await settled(p);
        const publicPage = await c.newPage(); publicPage.on('pageerror', e => errors.push(e.message));
        const output = path.resolve(__dirname, '../../var/store-chrome-qa'); fs.mkdirSync(output, { recursive: true });
        for (const width of [1440, 1024, 768, 390, 320]) {
            await publicPage.setViewportSize({ width, height: 1000 }); await publicPage.goto(origin + '/s/' + fixture.a.slug);
            await publicPage.waitForFunction(() => !!document.querySelector('[data-storefront-chrome].is-collapsed-menu') || getComputedStyle(document.querySelector('[data-responsive-menu-toggle]')).display === 'none');
            assert.ok(await publicPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'overflow ' + width);
            const menu = publicPage.locator('[data-responsive-menu]');
            if (await publicPage.locator('[data-responsive-menu-toggle]').isVisible()) {
                await publicPage.locator('[data-responsive-menu-toggle]').click(); assert.equal(await menu.isVisible(), true);
                assert.equal(await publicPage.locator('[data-responsive-menu-toggle]').getAttribute('aria-expanded'), 'true');
                await publicPage.screenshot({ path: path.join(output, 'menu-' + width + '.png'), fullPage: false });
                await publicPage.keyboard.press('Escape'); assert.equal(await menu.isVisible(), false);
                assert.ok(!await publicPage.locator('html').evaluate(e => e.classList.contains('has-store-menu-open')));
            }
            await publicPage.screenshot({ path: path.join(output, 'store-' + width + '.png'), fullPage: true });
        }
        const product = await publicPage.locator('.product-card h3 a').first().getAttribute('href');
        for (const route of [product, '/s/' + fixture.a.slug + '/products', '/s/' + fixture.a.slug + '/cart', '/s/' + fixture.a.slug + '/pages/' + fixture.a.page]) {
            await publicPage.goto(origin + route); assert.equal(await publicPage.locator('.chrome-tagline').innerText(), 'Подарки и полезные вещи'); assert.ok((await publicPage.locator('.chrome-footer-brand').innerText()).includes('Доставка по России.'));
        }
        const hosted = await c.request.get(origin + '/', { headers: { Host: fixture.a.slug + '.shopsbox.local' } });
        assert.equal(hosted.status(), 200);
        const hostHtml = await hosted.text();
        for (const href of ['/products', '/categories/' + fixture.a.category, '/pages/' + fixture.a.page]) assert.ok(hostHtml.includes('href="' + href + '"'), href);
        assert.ok(!hostHtml.includes('href="/s/' + fixture.a.slug));
        await p.goto(origin + '/owner/store/appearance'); await settled(p);
        await frame.locator('.storefront-header .brand').click();
        while (await header.locator('[data-link-remove]').count()) await header.locator('[data-link-remove]').first().click();
        for (const key of ['show_cart', 'show_phone', 'show_email', 'sticky']) await header.locator('[name="chrome[header][' + key + ']"][type=checkbox]').uncheck();
        await settled(p);
        const emptyPayload = await p.locator('form.appearance-layout').evaluate(f => new URLSearchParams(new FormData(f)).toString());
        const emptyPreview = await c.request.post(origin + '/owner/store/appearance/canvas', { data: emptyPayload, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
        assert.equal(emptyPreview.status(), 200);
        const emptyHtml = (await emptyPreview.text()).replace(/<a href="\/owner">[^<]+<\/a>/g, '');
        const guestContext = await browser.newContext({ viewport: { width: 320, height: 800 } });
        await guestContext.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
        const guest = await guestContext.newPage();
        await guest.route(origin + '/chrome-empty-preview', r => r.fulfill({ status: 200, contentType: 'text/html', body: emptyHtml }));
        await guest.goto(origin + '/chrome-empty-preview');
        await guest.waitForFunction(() => document.querySelector('.has-no-store-menu'));
        assert.equal(await guest.locator('[data-responsive-menu-toggle]').isVisible(), false);
        assert.equal(await guest.locator('.storefront-header').evaluate(e => getComputedStyle(e).position), 'static');
        assert.ok(await guest.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        assert.ok((await guest.locator('.merchant-footer-links').innerText()).includes('Персональные данные'));
        await guestContext.close();
        assert.equal(theme(fixture.b), foreign); assert.deepEqual(errors, []);
        console.log('PASS explicit draft/publication, shared chrome across home/catalog/product/cart/pages, offcanvas/Escape and 320-1440px without overflow');
        console.log('PASS subdomain navigation, empty guest menu without toggle, optional sticky header and mandatory legal links');
        fs.writeFileSync(path.join(output, 'fixture.json'), JSON.stringify({ origin, email: fixture.a.email, slug: fixture.a.slug }));
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
