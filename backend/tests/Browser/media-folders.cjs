const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { createHash } = require('node:crypto');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/catalog-template-fixture.php'], { encoding: 'utf8' }));
const sql = query => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', query], { encoding: 'utf8' }).trim();
async function login(browser, account) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } }); await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort()); const p = await context.newPage(); p.on('dialog', dialog => dialog.accept());
    await p.goto(origin + '/auth/login'); if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click(); await p.locator('[name=email]').fill(account.email); await p.locator('[name=password]').fill('Workflow-local-2026!'); await p.getByRole('button', { name: 'Войти', exact: true }).click(); await p.waitForURL(origin + '/owner'); await p.goto(origin + '/owner/media?type=image'); return { context, p };
}
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const { context, p } = await login(browser, fixture.a), errors = []; p.on('pageerror', error => errors.push(error.message));
        const token = await p.locator('.media-upload [name=_token]').inputValue(), card = () => p.locator('[data-media-file="' + fixture.a.media + '"]'), beforeUrl = await card().locator('.media-file-preview').getAttribute('href');
        const usage = card().locator('[data-media-usage]'); assert.equal(await usage.getAttribute('open'), null); assert.ok(await usage.locator('li').count() >= 30); assert.ok(await usage.evaluate(node => node.getBoundingClientRect().height < 40));
        await usage.locator('summary').click(); assert.ok(await usage.locator('ul').evaluate(node => node.clientHeight <= 200 && node.scrollHeight > node.clientHeight)); await usage.locator('summary').click();
        const create = async (type, name) => { await p.goto(origin + '/owner/media?type=' + type); await p.locator('[data-folder-create] summary').click(); await p.locator('[data-folder-create] [name=name]').fill(name); await p.locator('[data-folder-create]').getByRole('button', { name: 'Создать', exact: true }).click(); await p.waitForURL('**/owner/media?type=' + type + '&folder=*'); return new URL(p.url()).searchParams.get('folder'); };
        const folderId = await create('image', 'catalog'); assert.equal(await p.locator('.media-file-card').count(), 0); const videoId = await create('video', 'promo'), documentId = await create('document', 'manuals'); assert.ok(videoId && documentId);
        await p.goto(origin + '/owner/media?type=image&folder=' + folderId);
        const photo = fs.readFileSync(path.resolve(__dirname, '../../public/assets/demo/hoodie-1.jpg')); await p.locator('.media-upload [type=file]').setInputFiles({ name: 'Folder photo.jpg', mimeType: 'image/jpeg', buffer: photo }); await p.locator('.media-upload').getByRole('button', { name: 'Загрузить', exact: true }).click(); await p.waitForURL('**notice=uploaded**');
        assert.equal(await p.locator('.media-file-card').count(), 1); const uploadedId = await p.locator('.media-file-card').getAttribute('data-media-file'); assert.equal(sql("SELECT folder_id FROM media_files WHERE id='" + uploadedId + "'"), folderId);
        const uploadedUrl = await p.locator('.media-file-preview').getAttribute('href'), uploadedHash = createHash('sha256').update(await (await context.request.get(uploadedUrl)).body()).digest('hex');
        const wrongType = await context.request.post(origin + '/owner/media/picker', { headers: { 'X-ShopsBox-Store': fixture.a.store }, multipart: { _token: token, folder_id: videoId, file: { name: 'wrong-folder.jpg', mimeType: 'image/jpeg', buffer: photo } } }); assert.equal(wrongType.status(), 422); assert.equal(sql("SELECT count(*) FROM media_files WHERE store_id='" + fixture.a.store + "'"), '2');
        await p.getByRole('navigation', { name: 'Папки медиатеки' }).getByRole('link', { name: 'Все', exact: true }).click(); await card().locator('[name=folder_id]').selectOption(folderId); await card().getByRole('button', { name: 'Переместить файл', exact: true }).click(); await p.waitForURL('**/owner/media?type=image&folder=');
        await p.goto(origin + '/owner/media?type=image&folder=' + folderId); assert.equal(await p.locator('.media-file-card').count(), 2); assert.equal(await card().locator('.media-file-preview').getAttribute('href'), beforeUrl);
        await p.locator('[data-folder-manage] summary').click(); const rename = p.locator('[data-folder-manage] form').first(), revision = await rename.locator('[name=revision]').inputValue(); await rename.locator('[name=name]').fill('products-2026'); await rename.getByRole('button', { name: 'Переименовать', exact: true }).click(); await p.waitForURL('**folder=' + folderId); assert.match(await p.locator('.media-folder-links [aria-current=page]').innerText(), /products-2026/);
        const post = (url, form) => context.request.post(origin + url, { form: { _token: token, ...form }, maxRedirects: 0 });
        for (const name of ['1bad', 'with space', 'my.folder', 'фото']) assert.equal((await post('/owner/media/folders', { type: 'image', name })).status(), 303);
        assert.equal((await post('/owner/media/folders', { type: 'image', name: 'child', parent_id: folderId })).status(), 303);
        assert.equal((await post('/owner/media/folders/' + folderId, { type: 'image', action: 'rename', revision, name: 'stale' })).status(), 303);
        assert.equal(sql("SELECT name FROM store_media_folders WHERE id='" + folderId + "'"), 'products-2026'); assert.equal(sql("SELECT count(*) FROM store_media_folders WHERE store_id='" + fixture.a.store + "' AND media_type='image'"), '1');
        assert.equal((await post('/owner/media/folders', { _token: 'bad', type: 'image', name: 'csrf' })).status(), 403);
        const output = path.resolve(__dirname, '../../var/media-folders-qa'); fs.mkdirSync(output, { recursive: true });
        await p.goto(origin + '/owner/media?type=image&folder=' + folderId); await p.reload();
        for (const width of [1440, 1078, 390, 320]) { await p.setViewportSize({ width, height: 1000 }); assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)); await p.screenshot({ path: path.join(output, 'folders-' + width + '.png'), fullPage: true }); }
        const response = await context.request.get(origin + '/owner/media/picker', { headers: { 'X-ShopsBox-Store': fixture.a.store } }), picker = await response.json(); assert.equal(picker.folders.length, 1); assert.equal(picker.items.find(item => item.id === fixture.a.media).folder_id, folderId);
        const other = await login(browser, fixture.b), otherToken = await other.p.locator('.media-upload [name=_token]').inputValue();
        assert.equal((await other.context.request.get(origin + '/owner/media?type=image&folder=' + folderId)).status(), 404);
        await other.context.request.post(origin + '/owner/media/' + fixture.a.media + '/folder', { form: { _token: otherToken, type: 'image', folder_id: '' } }); assert.equal(sql("SELECT folder_id FROM media_files WHERE id='" + fixture.a.media + "'"), folderId);
        await p.goto(origin + '/owner/media?type=image&folder=' + folderId); await p.locator('[data-folder-manage] summary').click(); await p.locator('[data-folder-manage]').getByRole('button', { name: 'Удалить папку', exact: true }).click(); await p.waitForURL('**folder=none');
        assert.equal(await p.locator('.media-file-card').count(), 2); assert.equal(sql("SELECT count(*) FROM media_files WHERE store_id='" + fixture.a.store + "' AND folder_id IS NOT NULL"), '0'); assert.equal(await card().locator('.media-file-preview').getAttribute('href'), beforeUrl);
        assert.equal(await p.locator('[data-media-file="' + uploadedId + '"] .media-file-preview').getAttribute('href'), uploadedUrl); assert.equal(createHash('sha256').update(await (await context.request.get(uploadedUrl)).body()).digest('hex'), uploadedHash);
        const denied = await post('/owner/media/' + fixture.a.media + '/delete', {}); assert.match(denied.headers().location, /error=used/);
        const plainContext = await browser.newContext({ javaScriptEnabled: false, storageState: await context.storageState(), viewport: { width: 390, height: 1000 } }); await plainContext.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort()); const plain = await plainContext.newPage();
        await plain.goto(origin + '/owner/media?type=document'); await plain.locator('[data-folder-create] summary').click(); await plain.locator('[data-folder-create] [name=name]').fill('no-js'); await plain.locator('[data-folder-create]').getByRole('button', { name: 'Создать', exact: true }).click(); await plain.waitForURL('**folder=*'); await plainContext.close();
        assert.deepEqual(errors, []); console.log('PASS flat owner folders for image/video/document, create/upload/move/rename/delete-to-root, names/CSRF/revision/store guards, unchanged URLs, compact bounded usage list and no-JS/320-1440px UI');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
