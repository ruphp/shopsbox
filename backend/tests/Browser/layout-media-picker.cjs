const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/page-layout-fixture.php'], { encoding: 'utf8' }));
const sql = query => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', query], { encoding: 'utf8' }).trim();
const theme = () => sql("SELECT theme_settings::text FROM stores WHERE id='" + fixture.a.store + "'");
const ready = async p => { await p.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent)); await p.locator('[data-appearance-frame].is-ready').waitFor(); };
async function login(browser, account) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1100 } });
    await context.addInitScript(id => localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off'), account.store);
    await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    const p = await context.newPage(); p.on('dialog', dialog => dialog.accept()); await p.goto(origin + '/auth/login'); if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
    await p.locator('[name=email]').fill(account.email); await p.locator('[name=password]').fill('Workflow-local-2026!'); await p.getByRole('button', { name: 'Войти', exact: true }).click(); await p.waitForURL(origin + '/owner'); await p.goto(origin + '/owner/store/appearance'); await ready(p); return { context, p };
}
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const { context, p } = await login(browser, fixture.a), errors = []; p.on('pageerror', error => errors.push(error.message));
        const endpoint = origin + '/owner/media/picker', headers = { 'X-ShopsBox-Store': fixture.a.store }, editor = p.locator('[data-appearance-editor]'), token = await editor.getAttribute('data-media-picker-token');
        const guest = await browser.newContext(); assert.equal((await guest.request.get(endpoint)).status(), 401); await guest.close();
        assert.equal((await context.request.get(endpoint)).status(), 409); assert.equal((await context.request.post(endpoint, { headers, form: { _token: 'bad' } })).status(), 403);
        let response = await context.request.get(endpoint + '?store_id=' + fixture.b.store, { headers }); assert.equal(response.status(), 200); assert.match(response.headers()['cache-control'], /no-store/);
        let items = (await response.json()).items; assert.ok(items.some(item => item.id === fixture.a.pageImage)); assert.ok(!items.some(item => item.id === fixture.b.pageImage));
        const createdFolder = await context.request.post(origin + '/owner/media/folders', { form: { _token: token, type: 'image', name: 'picker-photos' }, maxRedirects: 0 }); assert.equal(createdFolder.status(), 303);
        const folderId = new URL(createdFolder.headers().location, origin).searchParams.get('folder');
        const invalid = await context.request.post(endpoint, { headers, multipart: { _token: token, file: { name: 'wrong.svg', mimeType: 'image/svg+xml', buffer: Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"/>') } } }); assert.equal(invalid.status(), 422);
        const big = await context.request.post(endpoint, { headers, multipart: { _token: token, file: { name: 'large.jpg', mimeType: 'image/jpeg', buffer: Buffer.alloc(5242881, 65) } } }); assert.equal(big.status(), 422);
        const before = theme(), menu = p.locator('[data-navigation-screen]'); await menu.getByRole('button', { name: 'Страницы', exact: true }).click(); await menu.getByRole('button', { name: 'Главная', exact: true }).click();
        await menu.getByRole('button', { name: 'Добавить блок', exact: true }).click(); await p.locator('[data-layout-add]').click(); await ready(p); await p.locator('[data-navigation-back]').click();
        await menu.getByRole('button', { name: 'Добавить элемент в колонку 1', exact: true }).click(); await p.locator('[data-layout-add-type=image]').click(); await ready(p);
        const choose = () => p.locator('[data-layout-image-choose]:visible').click(), modal = p.locator('[data-layout-media-dialog]');
        const current = () => p.locator('form.appearance-layout [data-layout-document]').evaluate(node => JSON.parse(node.value).sections[0].rows[0].columns[0].elements[0]);
        await choose(); await modal.locator('[data-layout-media-id="' + fixture.a.pageImage + '"]').click(); await ready(p); assert.equal((await current()).image_id, fixture.a.pageImage);
        await choose(); await modal.locator('[data-layout-media-search]').fill('not a photo'); assert.equal(await modal.locator('[data-layout-media-id]').count(), 0); await p.keyboard.press('Escape'); assert.equal((await current()).image_id, fixture.a.pageImage);
        await context.route('**/owner/media/picker', route => route.request().method() === 'GET' ? route.fulfill({ status: 503, json: { error: 'QA temporary error' } }) : route.fallback());
        await choose(); await modal.locator('[data-layout-media-error]').waitFor(); assert.equal((await current()).image_id, fixture.a.pageImage); await context.unroute('**/owner/media/picker'); await modal.getByRole('button', { name: 'Повторить загрузку', exact: true }).click(); await modal.locator('[data-layout-media-id]').first().waitFor();
        await modal.locator('[data-layout-media-file]').setInputFiles({ name: 'wrong.txt', mimeType: 'text/plain', buffer: Buffer.from('not an image') }); await p.waitForFunction(() => document.querySelector('[data-layout-media-error]').textContent.includes('Поддерживаются')); assert.equal((await current()).image_id, fixture.a.pageImage);
        const photo = fs.readFileSync(path.resolve(__dirname, '../../public/assets/demo/hoodie-1.jpg'));
        await modal.locator('[data-layout-media-folder]').selectOption(folderId);
        await modal.locator('[data-layout-media-file]').setInputFiles({ name: 'Фото <demo>.jpg', mimeType: 'image/jpeg', buffer: photo }); await modal.waitFor({ state: 'hidden' }); await ready(p);
        const uploaded = await current(); assert.notEqual(uploaded.image_id, fixture.a.pageImage); assert.match(uploaded.image_url, /\/files\/stores\//); assert.equal(theme(), before, 'upload/select do not save theme');
        assert.equal(sql("SELECT folder_id FROM media_files WHERE id='" + uploaded.image_id + "'"), folderId);
        assert.ok(await p.frameLocator('[data-appearance-frame]').locator('.layout-image').evaluate(image => image.complete && image.naturalWidth > 0));
        await p.locator('[data-history-undo]').click(); await ready(p); assert.equal((await current()).image_id, fixture.a.pageImage); await p.locator('[data-history-redo]').click(); await ready(p); assert.equal((await current()).image_id, uploaded.image_id);
        await choose(); await modal.locator('[data-layout-media-id="' + uploaded.image_id + '"]').waitFor(); assert.equal(await modal.locator('[data-layout-media-id="' + uploaded.image_id + '"]').getAttribute('aria-pressed'), 'true');
        const output = path.resolve(__dirname, '../../var/layout-media-picker-qa'); fs.mkdirSync(output, { recursive: true });
        for (const width of [1440, 390, 320]) { await p.setViewportSize({ width, height: 1100 }); assert.ok(await modal.evaluate(node => node.scrollWidth <= node.clientWidth)); await p.screenshot({ path: path.join(output, 'picker-' + width + '.png') }); }
        await p.keyboard.press('Escape'); await p.locator('button[name=appearance_action][value=draft]').first().click(); await p.waitForURL(/draft_saved=1/); await ready(p);
        const draft = theme(), home = await context.request.get(origin + '/s/' + fixture.a.slug); assert.ok(!(await home.text()).includes(uploaded.image_id));
        const document = JSON.parse(await p.locator('form.appearance-layout [data-layout-document]').inputValue()); document.sections[0].surface = 'page'; document.sections[0].placement = 'before';
        const pageToken = await editor.getAttribute('data-page-editor-token'), base = origin + '/owner/store/page-editor/photo';
        assert.equal((await context.request.post(base, { form: { _token: pageToken, action: 'save', title: 'Photo page', body: 'Main text', layout_document: JSON.stringify(document) } })).status(), 200);
        await p.goto(origin + '/owner/store/appearance?page=photo'); await p.locator('[data-page-content-edit]').waitFor(); await ready(p); await p.locator('[data-page-composition-tree] [data-page-element]').filter({ hasText: 'Изображение' }).click();
        await choose(); await modal.locator('[data-layout-media-id="' + uploaded.image_id + '"]').waitFor(); await modal.locator('[data-layout-media-file]').setInputFiles({ name: 'Page upload.jpg', mimeType: 'image/jpeg', buffer: photo }); await modal.waitFor({ state: 'hidden' }); await ready(p);
        const pageImage = await p.locator('[data-page-layout-editor] [data-layout-document]').evaluate(node => JSON.parse(node.value).sections[0].rows[0].columns[0].elements[0]); assert.notEqual(pageImage.image_id, uploaded.image_id);
        await p.locator('[data-page-actions] [value=publish]').click(); await p.waitForFunction(() => document.querySelector('[data-page-status]').textContent === 'Страница опубликована'); await ready(p); assert.equal(theme(), draft);
        const publicPage = await context.newPage(); await publicPage.goto(origin + '/s/' + fixture.a.slug + '/pages/photo'); assert.equal(await publicPage.locator('.layout-image').getAttribute('src'), pageImage.image_url); assert.ok(await publicPage.locator('.layout-image').evaluate(image => image.complete && image.naturalWidth > 0));
        await p.getByRole('button', { name: 'Убрать изображение', exact: true }).filter({ visible: true }).click(); await ready(p); assert.equal(await p.frameLocator('[data-appearance-frame]').locator('.layout-image').count(), 0); await p.getByRole('button', { name: 'Отменить изменение макета страницы', exact: true }).click(); await ready(p); assert.equal(await p.frameLocator('[data-appearance-frame]').locator('.layout-image').getAttribute('src'), pageImage.image_url);
        const other = await login(browser, fixture.b), otherHeaders = { 'X-ShopsBox-Store': fixture.b.store }; assert.equal((await other.context.request.get(endpoint, { headers })).status(), 409);
        items = (await (await other.context.request.get(endpoint, { headers: otherHeaders })).json()).items; assert.ok(!items.some(item => [uploaded.image_id, pageImage.image_id].includes(item.id)));
        sql("UPDATE users SET status='blocked' WHERE id='" + fixture.b.actor + "'"); assert.equal((await other.context.request.get(endpoint, { headers: otherHeaders })).status(), 403); sql("UPDATE users SET status='active' WHERE id='" + fixture.b.actor + "'");
        assert.deepEqual(errors, []);
        console.log('PASS native image picker search/select/cancel/retry/upload/remove, live actual images, shared library, undo/redo and 320-1440px dialogs');
        console.log('PASS independent theme/page draft/publication, own-store/role/CSRF/context guards, invalid/oversized file rejection and private no-store responses');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
