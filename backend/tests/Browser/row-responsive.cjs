const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/page-layout-fixture.php'], { encoding: 'utf8' }));
const sql = query => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', query], { encoding: 'utf8' }).trim();
const stored = () => sql("SELECT row_to_json(p)::text FROM store_merchant_pages p WHERE store_id='" + fixture.a.store + "' AND slug='grid'");
const ready = async p => { await p.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent)); await p.locator('[data-appearance-frame].is-ready').waitFor(); };
const geometry = locator => locator.evaluate(row => {
    const columns = [...row.querySelectorAll(':scope > .layout-column')], lines = new Map();
    for (const col of columns) { const top = Math.round(col.getBoundingClientRect().top); lines.set(top, (lines.get(top) || 0) + 1); }
    return { counts: [...lines.values()], gap: getComputedStyle(row).columnGap, widths: columns.map(node => node.getBoundingClientRect().width), order: columns.flatMap(node => [...node.querySelectorAll('.layout-heading')].map(node => node.textContent)) };
});
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1100 } });
        await context.addInitScript(id => localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off'), fixture.a.store);
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const p = await context.newPage(), errors = []; p.on('pageerror', error => errors.push(error.message));
        await p.goto(origin + '/auth/login'); if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
        await p.locator('[name=email]').fill(fixture.a.email); await p.locator('[name=password]').fill('Workflow-local-2026!'); await p.getByRole('button', { name: 'Войти', exact: true }).click(); await p.waitForURL(origin + '/owner');
        await p.goto(origin + '/owner/store/appearance'); await ready(p);
        const token = await p.locator('[data-appearance-editor]').getAttribute('data-page-editor-token'), base = origin + '/owner/store/page-editor/grid';
        const doc = { version: 1, sections: [{ id: 'section-grid', label: 'Adaptive grid', surface: 'page', placement: 'before', rows: [{ id: 'row-grid', gap: 24, columns: [0, 1, 2, 3].map(index => ({ id: 'column-' + index, span: 3, elements: [
            { id: 'heading-' + index, type: 'heading', level: 3, size: 'small', text: 'Колонка ' + (index + 1) },
            { id: 'image-' + index, type: 'image', image_id: fixture.a.pageImage, alt: 'Own photo', ratio: 'square' },
        ] })) }] }] };
        const post = (url, form) => context.request.post(url, { form: { _token: token, ...form } });
        assert.equal((await post(base, { action: 'publish', title: 'Grid page', body: 'Main text', layout_document: JSON.stringify(doc) })).status(), 200);
        const baseline = stored();
        await p.goto(origin + '/owner/store/appearance?page=grid'); await p.locator('[data-page-content-edit]').waitFor(); await ready(p);
        await p.locator('[data-page-composition-tree]').getByRole('button', { name: 'Строка 1', exact: true }).click();
        const root = p.locator('[data-page-layout-editor]'), group = root.locator('[data-row-responsive]:visible'), preview = p.frameLocator('[data-appearance-frame]').locator('[data-layout-row=row-grid]');
        const row = () => root.locator('[data-layout-document]').evaluate(node => JSON.parse(node.value).sections[0].rows[0]);
        const device = async name => { await group.locator('[data-layout-device=' + name + ']').click(); await p.waitForFunction(name => document.querySelector('[data-preview-stage]').dataset.previewDevice === name, name); assert.equal(await group.isVisible(), true); };
        const set = async (key, value) => { await group.locator('[data-layout-field=row-' + key + ']').selectOption(value); await ready(p); };
        assert.deepEqual((await geometry(preview)).counts, [4]);
        await device('tablet'); await set('columns', '2'); await set('gap', '16'); assert.deepEqual((await geometry(preview)).counts, [2, 2]);
        await device('mobile'); assert.deepEqual((await geometry(preview)).counts, [1, 1, 1, 1]);
        await set('columns', 'inherit'); await set('gap', '8'); assert.deepEqual((await geometry(preview)).counts, [2, 2]); assert.equal((await geometry(preview)).gap, '8px');
        await group.getByRole('button', { name: 'Сбросить сетку устройства', exact: true }).click(); await ready(p); assert.equal((await row()).responsive.mobile, undefined); assert.deepEqual((await geometry(preview)).counts, [1, 1, 1, 1]);
        await p.getByRole('button', { name: 'Отменить изменение макета страницы', exact: true }).click(); await ready(p); assert.equal((await row()).responsive.mobile.columns, 'inherit');
        await device('tablet'); await set('columns', '4');
        await root.locator('[data-layout-field=preset]:visible').selectOption('two'); await ready(p);
        assert.equal((await row()).columns.length, 2); assert.equal((await row()).responsive.tablet.columns, 2); assert.equal((await row()).columns.flatMap(column => column.elements).length, 8);
        await p.getByRole('button', { name: 'Отменить изменение макета страницы', exact: true }).click(); await ready(p); assert.equal((await row()).columns.length, 4);
        await set('columns', '2'); await device('mobile');
        assert.deepEqual((await geometry(preview)).order, ['Колонка 1', 'Колонка 2', 'Колонка 3', 'Колонка 4']); assert.equal(stored(), baseline, 'live row editing never writes');
        const output = path.resolve(__dirname, '../../var/row-responsive-qa'); fs.mkdirSync(output, { recursive: true });
        for (const width of [1440, 390, 320]) { await p.setViewportSize({ width, height: 1100 }); assert.ok(await group.evaluate(node => node.scrollWidth <= node.clientWidth)); await p.screenshot({ path: path.join(output, 'editor-' + width + '.png') }); }
        const save = async action => { await p.locator('[data-page-actions] [value=' + action + ']').click(); await p.waitForFunction(text => document.querySelector('[data-page-status]').textContent === text, action === 'save' ? 'Черновик страницы сохранён' : 'Страница опубликована'); await ready(p); };
        await save('save');
        const publicPage = await context.newPage(), publicUrl = origin + '/s/' + fixture.a.slug + '/pages/grid'; await publicPage.setViewportSize({ width: 390, height: 1000 }); await publicPage.goto(publicUrl);
        assert.deepEqual((await geometry(publicPage.locator('[data-layout-row=row-grid]'))).counts, [1, 1, 1, 1]); await save('publish'); await publicPage.reload();
        for (const width of [1440, 1025, 1024, 768, 681, 680, 390, 320]) {
            await publicPage.setViewportSize({ width, height: 1000 }); const grid = await geometry(publicPage.locator('[data-layout-row=row-grid]'));
            assert.deepEqual(grid.counts, width > 1024 ? [4] : [2, 2]); assert.equal(grid.gap, width > 1024 ? '24px' : width > 680 ? '16px' : '8px');
            assert.deepEqual(grid.order, ['Колонка 1', 'Колонка 2', 'Колонка 3', 'Колонка 4']); assert.ok(await publicPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            assert.ok(await publicPage.locator('.layout-image').evaluateAll(images => images.every(image => image.complete && image.naturalWidth > 0)));
            if ([1440, 768, 390, 320].includes(width)) await publicPage.screenshot({ path: path.join(output, 'public-' + width + '.png'), fullPage: true });
        }
        const current = await (await context.request.get(base)).json(), bad = structuredClone(current.layout); bad.sections[0].rows[0].responsive.tablet.columns = 5;
        assert.equal((await post(base, { action: 'save', revision: current.revision, title: current.title, body: current.body, layout_document: JSON.stringify(bad) })).status(), 422);
        const libraryToken = await p.locator('[data-appearance-editor]').getAttribute('data-section-library-token');
        const snapshot = await context.request.post(origin + '/owner/store/section-library', { form: { _token: libraryToken, name: 'Grid copy', section: JSON.stringify(current.layout.sections[0]) } }); assert.equal(snapshot.status(), 201);
        const entry = await (await context.request.get(origin + '/owner/store/section-library/' + (await snapshot.json()).id)).json(); assert.deepEqual(entry.section.rows[0].responsive, current.layout.sections[0].rows[0].responsive);
        const proportional = structuredClone(current.layout); proportional.sections[0].rows[0].columns = proportional.sections[0].rows[0].columns.slice(0, 2); proportional.sections[0].rows[0].columns[0].span = 8; proportional.sections[0].rows[0].columns[1].span = 4;
        proportional.sections[0].rows[0].responsive = { tablet: { gap: 16 }, mobile: { columns: 'inherit' } };
        assert.equal((await post(origin + '/owner/store/page-editor/proportions', { action: 'publish', title: 'Proportions', body: 'Main text', layout_document: JSON.stringify(proportional) })).status(), 200);
        const nojs = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 1000 } }), plain = await nojs.newPage(); await plain.goto(publicUrl);
        assert.deepEqual((await geometry(plain.locator('[data-layout-row=row-grid]'))).counts, [2, 2]); await plain.goto(origin + '/s/' + fixture.a.slug + '/pages/proportions');
        const ratio = await geometry(plain.locator('[data-layout-row=row-grid]')); assert.deepEqual(ratio.counts, [2]); assert.ok(Math.abs((ratio.widths[0] + 16) / (ratio.widths[1] + 16) - 2) < 0.02); await nojs.close();
        await p.setViewportSize({ width: 1440, height: 1100 }); await p.goto(origin + '/owner/store/appearance'); await ready(p);
        const menu = p.locator('[data-navigation-screen]'); await menu.getByRole('button', { name: 'Шаблоны', exact: true }).click(); await menu.getByRole('button', { name: 'Каталог', exact: true }).click(); await ready(p);
        await menu.getByRole('button', { name: 'Мои секции', exact: true }).click(); await p.locator('[data-section-library-dialog]').getByRole('button', { name: 'Вставить', exact: true }).click(); await ready(p);
        await p.locator('[data-navigation-back]').click(); await menu.getByRole('button', { name: 'Строка 1', exact: true }).click();
        const catalogGroup = p.locator('form.appearance-layout [data-row-responsive]:visible'); await catalogGroup.locator('[data-layout-device=tablet]').click(); await catalogGroup.locator('[data-layout-field=row-columns]').selectOption('3'); await ready(p);
        assert.deepEqual((await geometry(p.frameLocator('[data-appearance-frame]').locator('.layout-row'))).counts, [3, 1]);
        assert.equal(await p.frameLocator('[data-appearance-frame]').locator('[data-storefront-section=catalog]').count(), 1);
        await p.locator('button[name=appearance_action][value=draft]').first().click(); await p.waitForURL(/draft_saved=1/); await ready(p);
        await publicPage.goto(origin + '/s/' + fixture.a.slug + '/products'); assert.equal(await publicPage.locator('.layout-row').count(), 0);
        await p.locator('button[name=appearance_action][value=publish]').first().click(); await p.waitForURL(/published=1/); await ready(p);
        await publicPage.setViewportSize({ width: 768, height: 1000 }); await publicPage.reload();
        assert.deepEqual((await geometry(publicPage.locator('.layout-row'))).counts, [3, 1]); assert.equal(await publicPage.locator('[data-storefront-section=catalog]').count(), 1);
        await publicPage.setViewportSize({ width: 390, height: 1000 }); assert.deepEqual((await geometry(publicPage.locator('.layout-row'))).counts, [3, 1]);
        assert.deepEqual(errors, []);
        console.log('PASS adaptive row UI, original/stack/inherit modes, wrapping/order, gaps, reset/undo, safe column reduction, no-write preview and draft/public separation');
        console.log('PASS 1024/680 boundaries and 320-1440px public grids, real images, page/library persistence, invalid counts, proportional no-JS inheritance and protected catalog insertion/publication');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
