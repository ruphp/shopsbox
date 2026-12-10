const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');

const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18103';
const fixtureArg = process.argv.find(arg => arg.startsWith('--fixture-file='));
assert.ok(/^http:\/\/127\.0\.0\.1:\d+$/.test(origin), 'Editor QA is local only');
assert.ok(process.env.SHOPSBOX_QA_ALLOW_FIXTURE_WRITES === '1' && fixtureArg, 'Request a coordinated start first; pass explicit local fixture-write permission and --fixture-file=...');
const fixtures = JSON.parse(fs.readFileSync(path.resolve(fixtureArg.slice('--fixture-file='.length)), 'utf8'));
const fixture = fixtures.editor || fixtures;
assert.ok(fixture.store && /^kit-flowers-/.test(fixture.slug) && fixture.email === fixture.slug + '@example.test', 'Dedicated local editor fixture required');
const output = path.resolve(__dirname, '../../var/editor-structure');
fs.mkdirSync(output, { recursive: true });
const contractFiles = [
    'resources/storefront-kits/flowers/styles.json',
    'src/Tenant/Application/Service/NativeFlowerKitComposition.php',
    'src/Tenant/Application/Service/StorefrontKitStyle.php',
    'src/Tenant/Application/Service/LayoutDocumentNormalizer.php',
    'src/Tenant/Application/Service/LegacyThemeLayoutConverter.php',
    'src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php',
    'src/Tenant/Application/Service/NativeMediaElementNormalizer.php',
    'src/Tenant/Application/Service/StoreChromeNormalizer.php',
    'templates/storefront/_layout_section.html.twig',
    'templates/storefront/_layout_media_element.html.twig',
    'templates/storefront/_chrome_header.html.twig',
    'templates/tenant/_appearance_chrome_fields.html.twig',
    'templates/tenant/_layout_media_picker.html.twig',
    'public/assets/layout-blocks.css',
    'public/assets/layout-media-elements.css',
    'public/assets/layout-media-picker.js',
    'public/assets/layout-media-picker.css',
    'public/assets/layout-editor.js',
    'public/assets/layout-preflight.js',
    'public/assets/layout-structure.js',
    'public/assets/editor-navigation.js',
    'public/assets/editor-navigation.css',
    'public/assets/page-layout-editor.js',
    'public/assets/appearance-canvas.css',
    'public/assets/layout-canvas.css',
    'public/assets/store-chrome.css',
    'public/assets/store-chrome.js',
];
const generation = () => Object.fromEntries(contractFiles.map(file => [file, crypto.createHash('sha256').update(fs.readFileSync(path.resolve(__dirname, '../..', file))).digest('hex')]));
const loadedGeneration = generation();
const startedAt = new Date().toISOString();
const generationHash = crypto.createHash('sha256').update(JSON.stringify(loadedGeneration)).digest('hex');
fs.writeFileSync(path.join(output, 'run-status.json'), JSON.stringify({ status: 'RUNNING', startedAt, generationHash }, null, 2));

const state = async page => JSON.parse(await page.locator('form.appearance-layout [data-layout-document]').inputValue());
const ready = async page => {
    await page.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));
    await page.locator('[data-appearance-frame].is-ready').waitFor();
};
const tree = async page => {
    for (let i = 0; i < 10 && await page.locator('[data-appearance-editor]').getAttribute('data-help-screen') !== 'tree'; i++) {
        const kind = await page.locator('[data-appearance-editor]').getAttribute('data-help-screen');
        if (kind === 'home') {
            await page.locator('[data-help="editor.menu.templates"]').click();
            await page.locator('[data-help="editor.pages.home"]').click();
        } else await page.locator('[data-navigation-back]').click();
    }
    assert.equal(await page.locator('[data-appearance-editor]').getAttribute('data-help-screen'), 'tree');
};
const changed = async (page, action) => {
    const response = page.waitForResponse(item => new URL(item.url()).pathname === '/owner/store/appearance/canvas' && item.request().method() === 'POST');
    response.catch(() => {});
    await action();
    const reply = await response;
    assert.equal(reply.status(), 200, 'Valid native edit reaches real canvas renderer: ' + (reply.status() === 200 ? '' : (await reply.text()).slice(0, 1000)));
    await ready(page);
};
const findSection = (doc, id) => doc.sections.find(section => section.id === id);
const allElements = doc => doc.sections.flatMap(section => section.rows.flatMap(row => row.columns.flatMap(column => column.elements)));
const drag = async (page, source, target) => {
    await source.scrollIntoViewIfNeeded();
    const from = await source.boundingBox();
    assert.ok(from);
    await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await page.mouse.down();
    await page.mouse.move(from.x + from.width / 2 + 8, from.y + from.height / 2 + 8, { steps: 5 });
    await page.waitForTimeout(200);
    await target.scrollIntoViewIfNeeded();
    const to = await target.boundingBox();
    assert.ok(to);
    await page.mouse.move(to.x + to.width / 2, to.y + Math.min(to.height / 2, 20), { steps: 20 });
    await page.waitForTimeout(250);
    await page.mouse.up();
};

(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    let activePage;
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        const blockedWrites = [];
        await context.route('**/*', route => {
            const request = route.request(), url = new URL(request.url());
            if (url.origin !== origin) return route.abort();
            if (['GET', 'HEAD'].includes(request.method())) return route.continue();
            if (request.method() === 'POST' && url.pathname === '/owner/store/appearance/canvas') return route.continue();
            blockedWrites.push(request.method() + ' ' + url.pathname);
            return route.abort();
        });
        await context.addInitScript(id => { if (window===window.top) localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off'); }, fixture.store);
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        const login = await context.request.post(origin + '/auth/login', { form: { email: fixture.email, password: 'Workflow-local-2026!', _token: token }, maxRedirects: 0 });
        assert.equal(login.status(), 302);
        const page = await context.newPage(), errors = [];
        activePage = page;
        page.on('pageerror', error => errors.push(error.message));
        page.on('dialog', dialog => dialog.accept());
        await page.goto(origin + '/owner/store/appearance');
        await ready(page);
        const initial = await state(page);
        assert.ok(initial.sections.filter(section => !section.surface || section.surface === 'home').length + 3 <= 16 && initial.sections.length + 3 <= 48, 'Use an isolated editor fixture with room for two empty sections and one library insertion; never reset a shared fixture');
        const frame = page.frameLocator('[data-appearance-frame]');
        const menu = page.locator('[data-navigation-screen]');
        await tree(page);

        const createSection = async () => {
            await tree(page);
            const before = new Set((await state(page)).sections.map(section => section.id));
            const sections = menu.locator('[data-navigation-section]');
            const plus = await sections.count() ? sections.last().locator(':scope > .structure-section-insert') : menu.getByRole('button', { name: 'Добавить секцию', exact: true });
            await changed(page, async () => { await plus.focus(); await plus.click(); });
            await tree(page);
            const added = (await state(page)).sections.filter(section => !before.has(section.id));
            assert.equal(added.length, 1, 'Add Section adds one section, not a preset');
            const section = added[0];
            assert.equal(section.rows.length, 1);
            assert.equal(section.rows[0].columns.length, 1);
            assert.equal(section.rows[0].columns[0].span, 12);
            assert.deepEqual(section.rows[0].columns[0].elements, []);
            assert.equal(await page.locator('[data-ready-library-dialog]:visible,[data-layout-element-dialog]:visible').count(), 0, 'Clean section insertion never opens the ready library');
            return section;
        };
        const section = await createSection(), rowId = section.rows[0].id, firstColumnId = section.rows[0].columns[0].id;
        const sectionBox = id => page.locator('[data-navigation-section="layout:' + id + '"]');
        const elementEntry = id => page.locator('[data-structure-element="' + id + '"]');
        const openAdd = async columnId => {
            await tree(page);
            const add=page.locator('[data-structure-column="' + columnId + '"] > .structure-insert');
            await add.focus();
            await add.click();
            const dialog = page.locator('[data-layout-element-dialog]');
            await dialog.waitFor({ state: 'visible' });
            assert.equal(await dialog.locator('[role=tab],[data-layout-picker-tab],[data-layout-preset-element]').count(), 0, 'Add Element has types only, no presets tabs');
            assert.equal(await dialog.locator('[data-ready-section],[data-ready-page]').count(), 0);
            const types = await dialog.locator('[data-layout-add-type]').evaluateAll(nodes => nodes.map(node => node.dataset.layoutAddType));
            assert.deepEqual(types.sort(), ['heading', 'text', 'image', 'button', 'products', 'categories', 'accordion', 'form', 'quiz', 'promotion', 'html', 'divider', 'list', 'quotation', 'alert', 'code', 'icon', 'description_list', 'table', 'panel', 'overlay', 'grid', 'gallery', 'contacts', 'catalog'].sort(), 'Supported Home element types, no ready-content choices');
            return dialog;
        };
        for (const [type, field] of [['heading', 'text'], ['text', 'text'], ['button', 'label'], ['html', 'html']]) {
            const before = new Set(allElements(await state(page)).map(element => element.id));
            const dialog = await openAdd(firstColumnId);
            await changed(page, () => dialog.locator('[data-layout-add-type="' + type + '"]').click());
            const added = allElements(await state(page)).filter(element => !before.has(element.id));
            assert.equal(added.length, 1);
            assert.equal(added[0].type, type);
            assert.equal(added[0][field], '', 'Clean ' + type + ' has no merchant/preset copy');
        }
        let doc = await state(page);
        const heading = findSection(doc, section.id).rows[0].columns[0].elements.find(element => element.type === 'heading');
        await tree(page);
        await elementEntry(heading.id).locator('.structure-element-handle').click();
        await changed(page, () => page.locator('[data-layout-field=text]:visible').fill('Проверка структуры'));
        await tree(page);
        for (const [kind, id, , source] of [
            ['section', section.id, 'Секция', sectionBox(section.id).locator(':scope > .navigation-tree-heading > .navigation-item').first()],
            ['row', rowId, 'Строка', page.locator('[data-structure-row="' + rowId + '"] > .structure-row-head')],
            ['column', firstColumnId, 'Колонка', page.locator('[data-structure-column="' + firstColumnId + '"] > .structure-column-head')],
            ['element', heading.id, 'Заголовок', elementEntry(heading.id)],
        ]) {
            const target = frame.locator('[data-layout-' + kind + '="' + id + '"]');
            await target.scrollIntoViewIfNeeded();
            if (kind==='column') await source.locator('..').hover();
            await source.hover();
            const outline = await target.evaluate(node => ({ active: node.classList.contains('navigation-highlight'), color: getComputedStyle(node).outlineColor, width: getComputedStyle(node).outlineWidth, style: getComputedStyle(node).outlineStyle, badge: getComputedStyle(node, '::before').content }));
            assert.equal(outline.active, true, kind + ': hover target');
            assert.equal(outline.color, 'rgb(30, 135, 240)', kind + ': blue outline, not background fill');
            assert.equal(outline.width, '1px');
            assert.equal(outline.style, 'solid');
            assert.equal(outline.badge,'none');
            await page.screenshot({ path: path.join(output, 'outline-' + kind + '.png'), animations: 'disabled' });
        }
        await elementEntry(heading.id).hover();
        const canvasElement=frame.locator('[data-layout-element="' + heading.id + '"]');
        const opacity=locator=>locator.evaluate(node=>getComputedStyle(node).opacity);
        assert.equal(await frame.locator('.navigation-highlight').count(),1);
        assert.equal(await opacity(canvasElement.locator('.layout-element-tools')), '0');
        assert.equal(await opacity(elementEntry(heading.id).locator('.structure-tools')), '1');
        assert.equal(await opacity(sectionBox(section.id).locator('.navigation-tree-heading .structure-tools')), '1');
        assert.equal(await opacity(sectionBox(section.id).locator('.structure-add-row')), '1');
        assert.equal(await opacity(sectionBox(section.id).locator('.structure-section-insert')), '1');
        assert.equal(await elementEntry(heading.id).locator('.structure-element-handle').evaluate(node=>getComputedStyle(node).backgroundColor),'rgb(237, 237, 237)');
        await frame.locator('[data-layout-element="' + heading.id + '"] h2').hover();
        assert.ok(await elementEntry(heading.id).evaluate(node => node.classList.contains('navigation-tree-highlight')));
        assert.equal(await canvasElement.evaluate(node=>getComputedStyle(node).outlineStyle),'none');
        assert.equal(await opacity(canvasElement.locator('.layout-element-tools')), '1');
        assert.equal(await opacity(canvasElement.locator('.layout-element-add')), '1');
        assert.equal(await opacity(elementEntry(heading.id).locator('.structure-tools')), '0');
        await page.locator('.appearance-controls').evaluate(node=>{node.scrollTop=0;});
        await canvasElement.locator('[data-layout-action=locate]').click();
        await page.waitForFunction(()=>document.querySelector('.appearance-controls').scrollTop>0);
        assert.equal(await page.locator('[data-appearance-editor]').getAttribute('data-help-screen'),'tree');
        assert.equal(await frame.locator('[data-layout-action=drag],[data-builder-action=drag]').count(), 0);

        const rowHandle=page.locator('[data-structure-row="' + rowId + '"] .structure-row-handle');
        await rowHandle.locator('..').locator('.navigation-tree-columns').hover();
        await rowHandle.focus();await rowHandle.click();
        await changed(page, () => page.locator('[data-layout-field=preset]:visible').selectOption('two'));
        await tree(page);
        doc = await state(page);
        const row = findSection(doc, section.id).rows[0];
        assert.deepEqual(row.columns.map(column => column.span), [6, 6], 'Two columns exist only after choosing the grid');
        const secondColumnId = row.columns[1].id;
        await changed(page, () => drag(page, elementEntry(heading.id).locator('.structure-element-handle'), page.locator('[data-structure-elements="' + secondColumnId + '"]')));
        doc = await state(page);
        assert.ok(findSection(doc, section.id).rows[0].columns[1].elements.some(element => element.id === heading.id));
        assert.ok(!findSection(doc, section.id).rows[0].columns[0].elements.some(element => element.id === heading.id));
        const tall=await page.locator('[data-structure-column="' + secondColumnId + '"] .structure-element').boundingBox();
        const opposite=await page.locator('[data-structure-column="' + firstColumnId + '"] .structure-elements').boundingBox();
        assert.ok(Math.abs(tall.height-opposite.height)<=1,'One element stretches to the full height of its column');
        const leftTarget=elementEntry(heading.id).getByRole('button',{name:'Показать в предпросмотре'});
        await elementEntry(heading.id).hover();
        await page.locator('[data-appearance-frame]').evaluate(frame=>frame.contentWindow.scrollTo(0,0));
        await leftTarget.click();
        await canvasElement.evaluate(async node=>{
            for(let attempt=0;attempt<30 && !node.ownerDocument.defaultView.scrollY;attempt++) await new Promise(resolve=>setTimeout(resolve,30));
            if (!node.ownerDocument.defaultView.scrollY) throw new Error('Expected left target to scroll the preview');
        });
        const first=doc.sections.find(item=>item.id===section.id).rows[0].columns[0].elements[0];
        const contextualAdd=elementEntry(first.id).locator('.structure-insert');
        await elementEntry(first.id).hover();
        await contextualAdd.click();
        await changed(page,()=>page.locator('[data-layout-element-dialog] [data-layout-add-type=divider]').click());
        const ordered=findSection(await state(page),section.id).rows[0].columns[0].elements;
        assert.equal(ordered[0].id,first.id);
        assert.equal(ordered[1].type,'divider','The element plus inserts after its own element');
        await tree(page);
        console.log('PASS empty Add Section, type-only Add Element, explicit two-column grid, hover and cross-column pointer drag');

        await changed(page, async () => {
            const add=sectionBox(section.id).getByRole('button', { name: 'Добавить пустой контейнер', exact: true });
            await add.focus();await add.click();
        });
        await tree(page);
        const movedRow = findSection(await state(page), section.id).rows[1];
        assert.equal(movedRow.columns.length, 1);
        assert.deepEqual(movedRow.columns[0].elements, []);
        const beforeSection=new Set((await state(page)).sections.map(item=>item.id));
        const nextSection=sectionBox(section.id).locator('.structure-section-insert');
        await nextSection.focus();
        await changed(page,()=>nextSection.click());
        const orderedSections=(await state(page)).sections;
        const destination=orderedSections[orderedSections.findIndex(item=>item.id===section.id)+1];
        assert.ok(destination&&!beforeSection.has(destination.id));
        assert.deepEqual(destination.rows[0].columns[0].elements,[]);
        await changed(page, async () => {
            const dragHandle=page.locator('[data-structure-row="' + movedRow.id + '"] .structure-row-handle');
            await dragHandle.focus();
            await drag(page,dragHandle,page.locator('[data-structure-rows="' + destination.id + '"]'));
        });
        doc = await state(page);
        assert.ok(findSection(doc, destination.id).rows.some(row => row.id === movedRow.id));
        assert.ok(!findSection(doc, section.id).rows.some(row => row.id === movedRow.id));

        await tree(page);
        await elementEntry(heading.id).locator('.structure-element-handle').click();
        await changed(page, () => page.locator('[data-layout-field=text]:visible').fill(''));
        await tree(page);
        await elementEntry(heading.id).hover();
        assert.equal(await frame.locator('[data-layout-element="' + heading.id + '"].navigation-highlight').count(), 1);
        assert.equal(await frame.locator('[data-layout-element="' + heading.id + '"]').evaluate(node => node.getBoundingClientRect().height), 0, 'Empty element remains editable in the tree, not fabricated on canvas');

        const destinationColumn = destination.rows[0].columns[0].id;
        let dialog = await openAdd(destinationColumn);
        await changed(page, () => dialog.locator('[data-layout-add-type=products]').click());
        await page.locator('[data-structure-column="' + destinationColumn + '"] .structure-element-handle').getByText('Товары', {exact:true}).click();
        const configure = page.getByRole('button', { name: 'Настроить подборку', exact: true });
        await configure.waitFor({ state: 'visible' });
        await configure.click();
        assert.equal(await page.locator('[data-config-section^="product:"]:visible').count(), 1, 'Product source opens its real configuration');
        assert.equal(await page.getByText('Наименование подборки', {exact:true}).isVisible(), true);
        await tree(page);

        for (const width of [1440, 390, 320]) {
            await page.setViewportSize({ width, height: 950 });
            await page.getByRole('button', { name: 'Библиотека', exact: true }).click();
            const library = page.locator('[data-ready-library-dialog]');
            await library.locator('[data-ready-section]').first().waitFor();
            assert.equal(await library.locator('[data-layout-add-type],[data-layout-picker-tab],[data-layout-preset-element]').count(), 0, 'Library contains ready content, not the clean element picker');
            const bounds = await library.boundingBox();
            assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width + 1);
            if (width === 1440) assert.ok(bounds.width > 900);
            await library.locator('[data-ready-tab=pages]').click();
            await library.locator('[data-ready-theme]').selectOption('flowers');
            const pageIds = await library.locator('[data-ready-page]').evaluateAll(nodes => nodes.map(node => node.dataset.readyPage));
            const activeIds = Object.keys(JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../resources/storefront-kits/flowers/styles.json'), 'utf8')).styles);
            assert.deepEqual([...pageIds].sort(), activeIds.sort(), 'Only five active native pages by default');
            assert.equal(await library.locator('[data-ready-archived]').count(), 0, 'Legacy styles require explicit archive selection');
            await page.screenshot({ path: path.join(output, 'library-' + width + '.png') });
            await library.locator('[data-ready-tab=sections]').click();
            await library.locator('[data-ready-section]').first().waitFor();
            await page.keyboard.press('Escape');
            assert.equal(await library.isVisible(), false);
        }
        await page.setViewportSize({ width: 1440, height: 1000 });
        const beforeLibraryDoc = await state(page);
        const beforeLibrary = new Set(beforeLibraryDoc.sections.map(section => section.id));
        const originalH1 = allElements(beforeLibraryDoc).filter(element => element.type === 'heading' && element.level === 1);
        assert.equal(originalH1.length, 1, 'The fixture already has one native page H1');
        await page.getByRole('button', { name: 'Библиотека', exact: true }).click();
        await page.locator('[data-ready-library-dialog] [data-ready-section]').first().waitFor();
        await changed(page, () => page.locator('[data-ready-library-dialog] [data-ready-section]').first().click());
        const afterLibraryDoc = await state(page);
        const libraryAdded = afterLibraryDoc.sections.filter(section => !beforeLibrary.has(section.id));
        assert.equal(libraryAdded.length, 1);
        const readyElements = allElements({ sections: libraryAdded });
        assert.ok(readyElements.length > 0, 'Ready library inserts populated native content, unlike Add Section');
        assert.ok(readyElements.some(element => element.text || element.title || element.image_id || element.block_id || element.type === 'categories' || element.items?.length));
        const afterH1 = allElements(afterLibraryDoc).filter(element => element.type === 'heading' && element.level === 1);
        assert.deepEqual(afterH1.map(element => ({ id: element.id, text: element.text })), originalH1.map(element => ({ id: element.id, text: element.text })), 'Section insertion preserves the merchant H1 instead of changing it');
        assert.equal(readyElements.filter(element => element.type === 'heading' && element.level === 1).length, 0, 'Inserted intro headings are adapted to H2 when the page already has H1');
        assert.equal(await frame.locator('.main h1').count(), 1, 'No duplicate H1 and no Library 422 regression');
        assert.deepEqual(blockedWrites, [], 'Editor structure test never attempts publication/business POSTs');
        assert.deepEqual(errors, []);
        await tree(page);
        await page.screenshot({ path: path.join(output, 'native-structure-desktop.png') });
        const finalGeneration = generation();
        const completedAt = new Date().toISOString();
        fs.writeFileSync(path.join(output, 'report.json'), JSON.stringify({ fixture: fixture.store, startedAt, completedAt, generationHash, loadedGeneration, finalGeneration, stableGeneration: JSON.stringify(loadedGeneration) === JSON.stringify(finalGeneration), sections: (await state(page)).sections.length, errors, blockedWrites }, null, 2));
        assert.deepEqual(finalGeneration, loadedGeneration, 'Editor generation changed during the run; rerun final screenshots after fields/UI settle');
        fs.writeFileSync(path.join(output, 'run-status.json'), JSON.stringify({ status: 'PASS', startedAt, completedAt, generationHash, report: 'report.json' }, null, 2));
        await context.close();
        console.log('PASS cross-section rows, empty elements, product source configuration and separate ready library at 1440/390/320');
    } catch (error) {
        if (activePage && !activePage.isClosed()) await activePage.screenshot({ path: path.join(output, 'failure.png'), fullPage: true }).catch(() => {});
        fs.writeFileSync(path.join(output, 'failure-report.json'), JSON.stringify({ startedAt, completedAt: new Date().toISOString(), generationHash, loadedGeneration, finalGeneration: generation(), error: error.message }, null, 2));
        fs.writeFileSync(path.join(output, 'run-status.json'), JSON.stringify({ status: 'FAILED', startedAt, completedAt: new Date().toISOString(), generationHash, error: error.message, report: 'failure-report.json' }, null, 2));
        throw error;
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
