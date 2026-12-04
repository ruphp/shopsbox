const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/page-layout-fixture.php'], { encoding: 'utf8' }));
const sql = query => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', query], { encoding: 'utf8' }).trim();
const stored = () => sql("SELECT row_to_json(p)::text FROM store_merchant_pages p WHERE store_id='" + fixture.a.store + "' AND slug='columns'");
const theme = () => sql("SELECT theme_settings::text FROM stores WHERE id='" + fixture.a.store + "'");
const ready = async p => { await p.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent)); await p.locator('[data-appearance-frame].is-ready').waitFor(); };
const geometry = locator => locator.evaluate(row => {
    const columns = [...row.querySelectorAll(':scope > .layout-column')];
    return { widths: columns.map(node => node.getBoundingClientRect().width), tops: columns.map(node => Math.round(node.getBoundingClientRect().top)), gap: parseFloat(getComputedStyle(row).columnGap) };
});
const proportional = async (locator, spans) => {
    const grid = await geometry(locator); assert.equal(new Set(grid.tops).size, 1);
    for (let index = 1; index < spans.length; index++) assert.ok(Math.abs((grid.widths[0] + grid.gap) / (grid.widths[index] + grid.gap) - spans[0] / spans[index]) < 0.025, JSON.stringify(grid));
};
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1100 } });
        await context.addInitScript(id => { if (window === window.top) localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off'); }, fixture.a.store);
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const p = await context.newPage(), errors = []; p.on('pageerror', error => errors.push(error.message));
        await p.goto(origin + '/auth/login'); if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
        await p.locator('[name=email]').fill(fixture.a.email); await p.locator('[name=password]').fill('Workflow-local-2026!'); await p.getByRole('button', { name: 'Войти', exact: true }).click(); await p.waitForURL(origin + '/owner');
        await p.goto(origin + '/owner/store/appearance'); await ready(p);
        const token = await p.locator('[data-appearance-editor]').getAttribute('data-page-editor-token'), endpoint = origin + '/owner/store/page-editor/columns';
        const document = { version: 1, sections: [{ id: 'section-columns', label: 'Column widths', surface: 'page', placement: 'before', rows: [{ id: 'row-columns', gap: 24, columns: [0, 1, 2, 3].map(index => ({ id: 'column-' + index, span: 3, elements: [
            { id: 'heading-' + index, type: 'heading', level: 3, text: 'Колонка ' + (index + 1), size: 'small' },
            { id: 'image-' + index, type: 'image', image_id: fixture.a.pageImage, alt: 'Own photo', ratio: 'square' },
        ] })) }] }] };
        assert.equal((await context.request.post(endpoint, { form: { _token: token, action: 'publish', title: 'Columns', body: 'Main text', layout_document: JSON.stringify(document) } })).status(), 200);
        const baseline = stored(), baselineTheme = theme();
        await p.goto(origin + '/owner/store/appearance?page=columns'); await p.locator('[data-page-content-edit]').waitFor(); await ready(p);
        await p.locator('[data-page-composition-tree]').getByRole('button', { name: 'Строка 1', exact: true }).click();
        const root = p.locator('[data-page-layout-editor]'), group = root.locator('[data-row-responsive]:visible');
        const row = () => root.locator('[data-layout-document]').evaluate(node => JSON.parse(node.value).sections[0].rows[0]);
        const preset = root.locator('[data-layout-field=preset]:visible');
        const setWidth = async (index, value) => { const input = group.locator('[data-column-width]').nth(index); await input.fill(String(value)); await input.press('Tab'); await ready(p); };
        const ids = columns => columns.flatMap(column => column.elements.map(element => element.id)).sort();
        const content = ids((await row()).columns);
        assert.equal(await group.locator('[data-column-width]').count(), 4);
        for (const [value, expected] of [[6, [6, 1, 2, 3]], [9, [9, 1, 1, 1]]]) { await setWidth(0, value); assert.deepEqual((await row()).columns.map(column => column.span), expected); }
        await setWidth(3, 6); assert.deepEqual((await row()).columns.map(column => column.span), [4, 1, 1, 6]);
        for (const [mode, count] of [['four', 4], ['three', 3], ['two', 2]]) {
            await preset.selectOption(mode); await ready(p);
            const report = await group.evaluate((node, count) => {
                for (let index = 0; index < count; index++) for (let value = 1; value <= 13 - count; value++) {
                    const inputs = node.querySelectorAll('[data-column-width]'); inputs[index].value = value; inputs[index].dispatchEvent(new Event('change', { bubbles: true }));
                    const row = JSON.parse(node.closest('[data-page-layout-editor]').querySelector('[data-layout-document]').value).sections[0].rows[0];
                    const spans = row.columns.map(column => column.span);
                    if (spans.reduce((sum, span) => sum + span, 0) !== 12 || spans.some(span => span < 1) || spans[index] !== value || inputs[index].value !== String(value)) return { index, value, spans };
                }
                return null;
            }, count);
            assert.equal(report, null); assert.deepEqual(ids((await row()).columns), content);
        }
        await preset.selectOption('two'); await ready(p); await setWidth(0, 5);
        assert.deepEqual((await row()).columns.map(column => column.span), [5, 7]); assert.equal(await preset.inputValue(), 'custom');
        assert.equal(await group.locator('[data-column-width]').nth(1).evaluate(node => node === window.document.activeElement), true, 'Tab reaches the next width input');
        const invalid = group.locator('[data-column-width]').first(); await invalid.fill('12'); await invalid.dispatchEvent('change'); assert.deepEqual((await row()).columns.map(column => column.span), [5, 7]); await invalid.fill('5');
        await p.getByRole('button', { name: 'Отменить изменение макета страницы', exact: true }).click(); await ready(p); assert.deepEqual((await row()).columns.map(column => column.span), [6, 6]);
        await p.getByRole('button', { name: 'Повторить изменение макета страницы', exact: true }).click(); await ready(p); assert.deepEqual((await row()).columns.map(column => column.span), [5, 7]); assert.equal(await preset.inputValue(), 'custom');
        await group.locator('[data-layout-device=tablet]').click(); await group.locator('[data-layout-field=row-columns]').selectOption('2'); await ready(p);
        await proportional(p.frameLocator('[data-appearance-frame]').locator('[data-layout-row=row-columns]'), [1, 1]);
        assert.deepEqual((await row()).columns.map(column => column.span), [5, 7]);
        await group.locator('[data-layout-field=row-columns]').selectOption(''); await group.locator('[data-layout-field=row-gap]').selectOption('16'); await ready(p);
        await proportional(p.frameLocator('[data-appearance-frame]').locator('[data-layout-row=row-columns]'), [5, 7]);
        await group.locator('[data-layout-device=mobile]').click(); await group.locator('[data-layout-field=row-columns]').selectOption('inherit'); await ready(p);
        await proportional(p.frameLocator('[data-appearance-frame]').locator('[data-layout-row=row-columns]'), [5, 7]);
        assert.equal(stored(), baseline); assert.equal(theme(), baselineTheme);
        await group.locator('[data-layout-device=desktop]').click();
        const output = path.resolve(__dirname, '../../var/column-widths-qa'); fs.mkdirSync(output, { recursive: true });
        for (const width of [1440, 390, 320]) { await p.setViewportSize({ width, height: 1100 }); assert.ok(await group.evaluate(node => node.scrollWidth <= node.clientWidth)); await p.screenshot({ path: path.join(output, 'editor-' + width + '.png') }); }
        await p.setViewportSize({ width: 1440, height: 1100 });
        const save = async action => { await p.locator('[data-page-actions] [value=' + action + ']').click(); await p.waitForFunction(text => window.document.querySelector('[data-page-status]').textContent === text, action === 'save' ? 'Черновик страницы сохранён' : 'Страница опубликована'); await ready(p); };
        await save('save');
        const publicPage = await context.newPage(), publicUrl = origin + '/s/' + fixture.a.slug + '/pages/columns'; await publicPage.goto(publicUrl);
        assert.equal(await publicPage.locator('.layout-column').count(), 4);
        await save('publish'); await publicPage.reload();
        for (const width of [1440, 1025, 1024, 768, 681, 680, 390, 320]) {
            await publicPage.setViewportSize({ width, height: 1100 }); await proportional(publicPage.locator('[data-layout-row=row-columns]'), [5, 7]);
            assert.ok(await publicPage.evaluate(() => window.document.documentElement.scrollWidth <= innerWidth + 1));
            assert.ok(await publicPage.locator('.layout-image').evaluateAll(images => images.every(image => image.complete && image.naturalWidth > 0)));
            if ([1440, 390, 320].includes(width)) await publicPage.screenshot({ path: path.join(output, 'public-' + width + '.png'), fullPage: true });
        }
        const current = await (await context.request.get(endpoint)).json(), libraryToken = await p.locator('[data-appearance-editor]').getAttribute('data-section-library-token');
        const snapshot = await context.request.post(origin + '/owner/store/section-library', { form: { _token: libraryToken, name: 'Custom widths', section: JSON.stringify(current.layout.sections[0]) } }); assert.equal(snapshot.status(), 201);
        const copy = await (await context.request.get(origin + '/owner/store/section-library/' + (await snapshot.json()).id)).json(); assert.deepEqual(copy.section.rows[0].columns.map(column => column.span), [5, 7]);
        await p.goto(origin + '/owner/store/appearance?page=columns'); await p.locator('[data-page-content-edit]').waitFor(); await ready(p); await p.locator('[data-page-composition-tree]').getByRole('button', { name: 'Строка 1', exact: true }).click(); assert.equal(await preset.inputValue(), 'custom');
        await preset.selectOption('one'); await ready(p); assert.equal(await group.locator('[data-column-width]').count(), 0); assert.deepEqual(ids((await row()).columns), content);
        await p.getByRole('button', { name: 'Отменить изменение макета страницы', exact: true }).click(); await ready(p); assert.deepEqual((await row()).columns.map(column => column.span), [5, 7]);
        const nojs = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 1000 } }), plain = await nojs.newPage(); await plain.goto(publicUrl); await proportional(plain.locator('[data-layout-row=row-columns]'), [5, 7]); await nojs.close();
        assert.equal(theme(), baselineTheme);
        await p.goto(origin + '/owner/store/appearance'); await ready(p); const menu = p.locator('[data-navigation-screen]');
        await menu.getByRole('button', { name: 'Шаблоны', exact: true }).click(); await menu.getByRole('button', { name: 'Каталог', exact: true }).click(); await ready(p);
        await menu.getByRole('button', { name: 'Мои секции', exact: true }).click(); await p.locator('[data-section-library-dialog]').getByRole('button', { name: 'Вставить', exact: true }).click(); await ready(p);
        await p.locator('[data-navigation-back]').click(); await menu.getByRole('button', { name: 'Строка 1', exact: true }).click();
        const catalogGroup = p.locator('form.appearance-layout [data-row-responsive]:visible'); assert.equal(await p.locator('form.appearance-layout [data-layout-field=preset]:visible').inputValue(), 'custom');
        await catalogGroup.locator('[data-layout-device=desktop]').click(); await catalogGroup.locator('[data-column-width]').first().fill('8'); await catalogGroup.locator('[data-column-width]').first().press('Tab'); await ready(p);
        assert.equal(await p.locator('form.appearance-layout [data-layout-field=preset]:visible').inputValue(), 'wideLeft');
        assert.equal(await p.frameLocator('[data-appearance-frame]').locator('[data-storefront-section=catalog]').count(), 1);
        await proportional(p.frameLocator('[data-appearance-frame]').locator('.layout-row'), [8, 4]); assert.equal(theme(), baselineTheme);
        assert.deepEqual(errors, []);
        console.log('PASS custom column shares, all supported span values for 2-4-column rows, content preservation, custom preset, keyboard, invalid input, reset/undo/redo and page reopening');
        console.log('PASS proportional/equal responsive grids, 320-1440px UI/public images, read-only preview, private draft/publication, library/catalog reuse and no-JS output');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
