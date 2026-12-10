const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');

const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18103';
const argument = process.argv.find(value => value.startsWith('--fixture-file='));
assert.ok(/^http:\/\/127\.0\.0\.1:\d+$/.test(origin), 'Mutating roundtrip QA is local only');
assert.ok(process.env.SHOPSBOX_QA_ALLOW_FIXTURE_WRITES === '1' && argument, 'Wait for FREEZE and explicit fixture-write permission; supply --fixture-file=...');
const manifest = JSON.parse(fs.readFileSync(path.resolve(argument.slice('--fixture-file='.length)), 'utf8'));
const fixture = manifest.nativeElements || manifest;
assert.equal(fixture.purpose, 'native-elements-roundtrip', 'Separate landing fixture, never a shared fixture/reset');
assert.equal(fixture.testStore, true, 'Only the explicitly designated test store');
assert.match(fixture.store, /^[0-9a-f-]{36}$/i);
assert.match(fixture.slug, /^[a-z0-9-]+$/);
assert.match(fixture.email, /@example\.test$/);
assert.ok(fixture.imageId && fixture.imageLabel, 'Provide one existing authorized image; the test never uploads files');
for (const key of ['phone', 'email', 'address']) assert.ok(fixture.publicContacts?.[key], 'Fixture needs persisted public store contact: ' + key);
assert.ok(Array.isArray(fixture.privateMarkers) && fixture.privateMarkers.length >= 2, 'Provide distinct private owner contact markers for the negative public check');
for (const value of fixture.privateMarkers) {
    assert.ok(typeof value === 'string' && value.length >= 5);
    assert.ok(!Object.values(fixture.publicContacts).some(publicValue => publicValue.includes(value)), 'Private markers must differ from public contacts');
}
const output = path.resolve(__dirname, '../../var/native-elements-roundtrip');
fs.mkdirSync(output, { recursive: true });
const types = ['heading', 'text', 'image', 'button', 'products', 'categories', 'accordion', 'form', 'quiz', 'promotion', 'html', 'divider', 'list', 'quotation', 'alert', 'code', 'icon', 'description_list', 'table', 'panel', 'overlay', 'grid', 'gallery', 'contacts'];
const files = [
    'src/Tenant/Application/Service/LayoutDocumentNormalizer.php',
    'src/Tenant/Application/Service/LegacyThemeLayoutConverter.php',
    'src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php',
    'src/Tenant/Application/Service/NativeMediaElementNormalizer.php',
    'templates/storefront/_layout_section.html.twig',
    'templates/storefront/_layout_media_element.html.twig',
    'templates/storefront/_chrome_header.html.twig',
    'public/assets/layout-editor.js', 'public/assets/layout-preflight.js',
    'public/assets/layout-blocks.css', 'public/assets/layout-media-elements.css',
    'public/assets/layout-media-picker.js', 'public/assets/layout-media-picker.css',
    'public/assets/editor-navigation.js', 'public/assets/editor-object-fields.js',
    'public/assets/store-chrome.css', 'public/assets/store-chrome.js',
];
const generation = () => Object.fromEntries(files.map(file => [file, crypto.createHash('sha256').update(fs.readFileSync(path.resolve(__dirname, '../..', file))).digest('hex')]));
const report = { store: fixture.store, origin, loadedGeneration: generation(), added: {}, representativeChecks: [], blockedWrites: [], errors: [] };
report.startedAt = new Date().toISOString();
report.generationHash = crypto.createHash('sha256').update(JSON.stringify(report.loadedGeneration)).digest('hex');
report.testSha256 = crypto.createHash('sha256').update(fs.readFileSync(__filename)).digest('hex');
fs.writeFileSync(path.join(output, 'run-status.json'), JSON.stringify({ status: 'RUNNING', startedAt: report.startedAt, generationHash: report.generationHash, testSha256: report.testSha256 }, null, 2));
const elements = doc => doc.sections.flatMap(section => section.rows.flatMap(row => row.columns.flatMap(column => column.elements)));
const state = async page => JSON.parse(await page.locator('form.appearance-layout [data-layout-document]').inputValue());
const ready = async page => {
    await page.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));
    await page.locator('[data-appearance-frame].is-ready').waitFor();
};
const tree = async page => {
    for (let i = 0; i < 10; i++) {
        const kind = await page.locator('[data-appearance-editor]').getAttribute('data-help-screen');
        if (kind === 'tree') return;
        if (kind === 'home') {
            await page.locator('[data-help="editor.menu.templates"]').click();
            await page.locator('[data-help="editor.pages.home"]').click();
        } else await page.locator('[data-navigation-back]').click();
    }
    throw new Error('Cannot reach the native home structure tree');
};
const changed = async (page, action) => {
    const waiting = page.waitForResponse(response => new URL(response.url()).pathname === '/owner/store/appearance/canvas' && response.request().method() === 'POST');
    waiting.catch(() => {});
    await action();
    const response = await waiting;
    assert.equal(response.status(), 200, 'Native preview rejected edit: ' + (response.status() === 200 ? '' : (await response.text()).slice(0, 1000)));
    await ready(page);
};

(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    let page;
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        context.setDefaultTimeout(30000);
        context.setDefaultNavigationTimeout(60000);
        let verifiedStore = false;
        await context.addInitScript(({ id, origin }) => {
            if (window.top === window && location.origin === origin) localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off');
        }, { id: fixture.store, origin });
        await context.route('**/*', route => {
            const request = route.request(), url = new URL(request.url());
            if (url.origin !== origin) return route.abort();
            if (['GET', 'HEAD'].includes(request.method())) return route.continue();
            if (request.method() === 'POST' && (url.pathname === '/owner/store/appearance/canvas' || verifiedStore && url.pathname === '/owner/store/appearance')) return route.continue();
            report.blockedWrites.push(request.method() + ' ' + url.pathname);
            return route.abort();
        });
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        const login = await context.request.post(origin + '/auth/login', { form: { email: fixture.email, password: fixture.password || 'Workflow-local-2026!', _token: token }, maxRedirects: 0 });
        assert.equal(login.status(), 302);
        page = await context.newPage();
        page.on('pageerror', error => report.errors.push(error.message));
        await page.goto(origin + '/owner/store/appearance');
        assert.equal(await page.locator('[data-appearance-editor]').getAttribute('data-store-id'), fixture.store, 'Authenticated editor belongs to the designated test store');
        verifiedStore = true;
        await ready(page);
        const initial = await state(page);
        assert.ok(elements(initial).length + types.length <= 100 && initial.sections.length + 3 <= 48);
        assert.ok(initial.sections.filter(section => !section.surface || section.surface === 'home').length + 3 <= 16, 'Fixture needs space; do not reset existing sections');
        const sectionIds = [];
        let columnId;
        const body = id => page.locator('[data-layout-node="' + id + '"] > .layout-item-body');
        const field = async (id, name, scope = body(id)) => {
            const target = scope.locator('[data-layout-field="' + name + '"]').first();
            if (await target.isVisible()) return target;
            for (const tab of ['content', 'settings', 'advanced']) {
                const button = page.locator('[data-navigation-node-tabs] [data-navigation-tab="' + tab + '"]:visible');
                if (await button.count()) await button.click();
                if (await target.isVisible()) return target;
            }
            throw new Error('No visible native field ' + name + ' for ' + id);
        };
        const fill = async (id, name, value, scope) => changed(page, async () => {
            const input = await field(id, name, scope);
            await input.fill(value);
            if (await input.getAttribute('type') === 'number') await input.press('Tab');
        });
        const select = async (id, name, value) => changed(page, async () => (await field(id, name)).selectOption(value));
        const pickImage = async (id, scope = body(id)) => {
            await scope.getByRole('button', { name: 'Выбрать изображение', exact: true }).click();
            const modal = page.locator('[data-layout-media-dialog]');
            await modal.waitFor({ state: 'visible' });
            await modal.locator('[data-layout-media-search]').fill(fixture.imageLabel);
            await modal.locator('[data-layout-media-id="' + fixture.imageId + '"]').click();
            await changed(page, () => modal.locator('[data-layout-media-confirm]').click());
        };
        for (const [index, type] of types.entries()) {
            await tree(page);
            if (index % 8 === 0) {
                const before = new Set((await state(page)).sections.map(section => section.id));
                await changed(page, () => page.locator('[data-navigation-screen]').getByRole('button', { name: 'Добавить секцию', exact: true }).click());
                await tree(page);
                const section = (await state(page)).sections.find(section => !before.has(section.id));
                assert.equal(section.rows.length, 1);
                assert.equal(section.rows[0].columns.length, 1);
                assert.deepEqual(section.rows[0].columns[0].elements, []);
                sectionIds.push(section.id); columnId = section.rows[0].columns[0].id;
            }
            const plus=page.locator('[data-structure-column="' + columnId + '"] > .structure-insert');
            await plus.focus();await plus.click();
            const dialog = page.locator('[data-layout-element-dialog]');
            const choices = await dialog.locator('[data-layout-add-type]').evaluateAll(nodes => nodes.map(node => node.dataset.layoutAddType));
            assert.deepEqual(choices.sort(), [...types, 'catalog'].sort());
            assert.equal(await dialog.locator('[role=tab],[data-layout-picker-tab],[data-layout-preset-element]').count(), 0);
            const previous = new Set(elements(await state(page)).map(element => element.id));
            await changed(page, () => dialog.locator('[data-layout-add-type="' + type + '"]').click());
            const node = elements(await state(page)).find(element => !previous.has(element.id));
            assert.equal(node.type, type); report.added[type] = node.id;
            assert.equal(await page.locator('[data-appearance-editor]').getAttribute('data-help-screen'), 'tree');
            if (type === 'heading') await fill(node.id, 'text', 'Native roundtrip heading');
            if (type === 'image') {
                await pickImage(node.id);
                await fill(node.id, 'alt', 'Native width-limited image');
                await fill(node.id, 'max_width', '160');
            }
            if (type === 'text') {
                await select(node.id, 'format', 'html');
                await fill(node.id, 'text', '<p><strong>Native rich text</strong></p><script>window.__nativeRoundtripUnsafe=1</script><img src="/assets/editor-icons/heart.svg" onerror="window.__nativeRoundtripUnsafe=1">');
            }
            if (type === 'html') await fill(node.id, 'html', '<p>Native sandbox HTML</p>');
            if (type === 'list') {
                await changed(page, () => body(node.id).getByRole('button', { name: 'Добавить пункт', exact: true }).click());
                await fill(node.id, 'text', 'Native list item', body(node.id).locator('[data-content-item]').first());
                await fill(node.id, 'url', '/products', body(node.id).locator('[data-content-item]').first());
            }
            if (type === 'table') {
                for (const title of ['Native column', 'Value']) {
                    await changed(page, () => body(node.id).getByRole('button', { name: 'Добавить столбец', exact: true }).click());
                    await fill(node.id, 'title', title, body(node.id).locator('[data-table-column]').last());
                }
                await changed(page, () => body(node.id).getByRole('button', { name: 'Добавить строку таблицы', exact: true }).click());
                const cells = body(node.id).locator('[data-table-row] [data-layout-field=table_cell]');
                await changed(page, () => cells.nth(0).fill('Native row'));
                await changed(page, () => cells.nth(1).fill('42'));
            }
            if (type === 'icon') {
                await changed(page, () => body(node.id).locator('[data-icon-choice=heart]').click());
                await fill(node.id, 'url', '/products');
            }
            if (['panel', 'overlay', 'grid', 'gallery'].includes(type)) {
                if (['grid', 'gallery'].includes(type)) await changed(page, () => body(node.id).getByRole('button', { name: 'Добавить карточку', exact: true }).click());
                const scope = ['grid', 'gallery'].includes(type) ? body(node.id).locator('[data-media-item-editor]').first() : body(node.id);
                await pickImage(node.id, scope);
                await fill(node.id, 'title', 'Native ' + type, scope);
                await fill(node.id, 'alt', 'Authorized test-store image', scope);
                await fill(node.id, 'text', 'Native media content', scope);
                await fill(node.id, 'url', '/products', scope);
                await fill(node.id, 'button_label', 'Open catalog', scope);
            }
            if (type === 'contacts') {
                await fill(node.id, 'title', 'Public store contacts');
                assert.equal(await (await field(node.id, 'show_phone')).isChecked(), true);
                assert.equal(await (await field(node.id, 'show_email')).isChecked(), true);
                await changed(page, async () => (await field(node.id, 'show_address')).uncheck());
            }
            console.log('PREPARED native UI element', type);
        }
        const expected = elements(await state(page)).filter(element => Object.values(report.added).includes(element.id));
        assert.equal(expected.length, 24);
        const saved = page.waitForResponse(response => new URL(response.url()).pathname === '/owner/store/appearance' && response.request().method() === 'POST');
        saved.catch(() => {});
        await page.locator('button[name=appearance_action][value=publish]:visible').first().click();
        assert.equal((await saved).status(), 200);
        await page.waitForURL(url => url.pathname === '/owner/store/appearance' && url.searchParams.get('saved') === '1');
        await ready(page); await page.reload(); await ready(page);
        const actual = elements(await state(page)).filter(element => Object.values(report.added).includes(element.id));
        assert.deepEqual(actual, expected, 'All 24 native element values survive real save/reload');
        const publicPage = await context.newPage();
        publicPage.on('pageerror', error => report.errors.push(error.message));
        await publicPage.goto(origin + '/s/' + fixture.slug);
        const block = type => publicPage.locator('[data-layout-element="' + report.added[type] + '"]');
        const nativeImage = block('image').locator('img.layout-image');
        await nativeImage.scrollIntoViewIfNeeded();
        await publicPage.waitForFunction(id => {
            const image = document.querySelector('[data-layout-element="' + id + '"] img.layout-image');
            return image?.complete && image.naturalWidth > 0;
        }, report.added.image, { timeout: 30000 });
        await nativeImage.evaluate(image => image.decode());
        assert.equal(await nativeImage.getAttribute('alt'), 'Native width-limited image');
        assert.match(await nativeImage.getAttribute('style'), /max-width:\s*min\(100%,\s*160px\)/);
        assert.ok(await nativeImage.evaluate(image => image.getBoundingClientRect().width <= 160.5 && image.naturalWidth > 0), 'Canonical image max_width is rendered, not just stored');
        assert.equal(await block('text').locator('strong').innerText(), 'Native rich text');
        assert.equal(await block('text').locator('script,[onerror],[onclick],[onload]').count(), 0, 'Unsafe script/event markup stripped from public rich text');
        assert.equal(await publicPage.evaluate(() => window.__nativeRoundtripUnsafe), undefined);
        assert.equal(await block('html').locator('iframe').getAttribute('sandbox'), '');
        assert.ok((await block('html').locator('iframe').getAttribute('srcdoc')).includes('Native sandbox HTML'));
        assert.equal(await block('list').locator('li').innerText(), 'Native list item');
        assert.equal(await block('list').locator('a').getAttribute('href'), '/products');
        assert.deepEqual(await block('table').locator('thead th').allTextContents(), ['Native column', 'Value']);
        assert.deepEqual(await block('table').locator('tbody td').allTextContents(), ['Native row', '42']);
        assert.equal(await block('icon').locator('.layout-icon-link').getAttribute('href'), '/products');
        assert.ok((await block('icon').locator('.layout-icon').evaluate(node => getComputedStyle(node).getPropertyValue('--layout-icon-image'))).includes('heart.svg'));
        for (const type of ['panel', 'overlay', 'grid', 'gallery']) {
            await block(type).scrollIntoViewIfNeeded();
            await block(type).locator('img').evaluate(image => image.decode());
            assert.ok(await block(type).locator('img').evaluate(image => image.naturalWidth > 0 && image.naturalHeight > 0));
            assert.ok((await block(type).innerText()).includes('Native ' + type));
            assert.ok(await block(type).locator('a[href="/products"]').count());
        }
        const publicContacts = await block('contacts').innerText();
        assert.ok(publicContacts.includes(fixture.publicContacts.phone));
        assert.ok(publicContacts.includes(fixture.publicContacts.email));
        assert.ok(!publicContacts.includes(fixture.publicContacts.address), 'Hidden public address stays hidden');
        const html = await publicPage.content();
        for (const marker of fixture.privateMarkers) assert.ok(!html.includes(marker), 'Private owner marker leaked to storefront');
        report.representativeChecks = ['image-max-width', 'list', 'table', 'icon', 'panel', 'overlay', 'grid', 'gallery', 'contacts-public-only', 'html-sandbox', 'rich-text-sanitized'];
        for (const width of [1440, 390, 320]) {
            await publicPage.setViewportSize({ width, height: 1000 });
            assert.ok(await publicPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'No overflow at ' + width);
            await publicPage.screenshot({ path: path.join(output, 'public-' + width + '.png'), fullPage: true, animations: 'disabled' });
        }
        assert.deepEqual(report.blockedWrites, []);
        assert.deepEqual(report.errors, []);
        report.sections = sectionIds;
        report.completedAt = new Date().toISOString();
        report.finalGeneration = generation();
        report.stableGeneration = JSON.stringify(report.loadedGeneration) === JSON.stringify(report.finalGeneration);
        fs.writeFileSync(path.join(output, 'report.json'), JSON.stringify(report, null, 2));
        assert.deepEqual(report.finalGeneration, report.loadedGeneration, 'Candidate changed during roundtrip; rerun after FREEZE');
        fs.writeFileSync(path.join(output, 'run-status.json'), JSON.stringify({ status: 'PASS', startedAt: report.startedAt, completedAt: report.completedAt, generationHash: report.generationHash, report: 'report.json' }, null, 2));
        await context.close();
        console.log('PASS 24 native UI additions, representative edits, save/reload/public, sanitized rich text and public-only contacts');
    } catch (error) {
        report.completedAt = new Date().toISOString();
        report.finalGeneration = generation();
        report.stableGeneration = JSON.stringify(report.loadedGeneration) === JSON.stringify(report.finalGeneration);
        if (page && !page.isClosed()) await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true }).catch(() => {});
        fs.writeFileSync(path.join(output, 'failure-report.json'), JSON.stringify({ ...report, error: error.message }, null, 2));
        fs.writeFileSync(path.join(output, 'run-status.json'), JSON.stringify({ status: 'FAILED', startedAt: report.startedAt, completedAt: report.completedAt, generationHash: report.generationHash, error: error.message, report: 'failure-report.json' }, null, 2));
        throw error;
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
