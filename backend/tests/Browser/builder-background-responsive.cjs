const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');

const origin = process.env.BUILDER_QA_ORIGIN || 'http://127.0.0.1:18103';
if (!['http://127.0.0.1:18103', 'http://localhost:18103'].includes(origin)) {
    throw new Error('Local QA only: BUILDER_QA_ORIGIN must be the isolated localhost service on port 18103.');
}
const fixture = JSON.parse(execFileSync('make', ['backend-exec',
    'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml',
    'BACKEND_COMMAND=php tests/Support/landing-builder-fixture.php'], {encoding: 'utf8'}));
const output = path.resolve(__dirname, '../../var/builder-background-responsive');
const ready = async page => {
    await page.waitForFunction(() => ['\u0413\u043e\u0442\u043e\u0432\u043e', '\u041d\u0435 \u0441\u043e\u0445\u0440\u0430\u043d\u0435\u043d\u043e'].includes(document.querySelector('[data-preview-status]')?.textContent));
    await page.locator('[data-appearance-frame].is-ready').waitFor();
};
const documentState = page => page.locator('[data-layout-document]').evaluate(node => JSON.parse(node.value));
const sectionByLabel = async (page, label) => (await documentState(page)).sections.find(section => section.label === label);
const focus = async (page, id, tab = 'settings') => {
    await page.evaluate(id => window.ShopsBoxEditor.layoutFocus(id), id);
    await page.locator('[data-navigation-tab=' + tab + ']').click();
};
const choose = async (page, key, value) => {
    await page.locator('[data-layout-field="' + key + '"]:visible').selectOption(String(value));
    await ready(page);
};
const toggle = async (page, key, value) => {
    await page.locator('[data-layout-field="' + key + '"]:visible').setChecked(value);
    await ready(page);
};
const metrics = locator => locator.evaluate(node => {
    const style = getComputedStyle(node);
    return {display: style.display, height: node.getBoundingClientRect().height, minHeight: style.minHeight, pointerEvents: style.pointerEvents,
        background: style.backgroundImage, padding: style.padding, order: style.order, span: style.gridColumn, color: style.color};
});

(async () => {
    fs.mkdirSync(output, {recursive: true});
    const browser = await chromium.launch({executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true});
    try {
        const context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        await context.request.post(origin + '/auth/login', {form: {email: fixture.email, password: 'Workflow-local-2026!', _token: token}, maxRedirects: 0});
        const page = await context.newPage(), publicPage = await context.newPage(), errors = [];
        page.on('pageerror', error => errors.push(error.message));
        publicPage.on('pageerror', error => errors.push(error.message));
        page.on('dialog', dialog => dialog.accept());
        await page.goto(origin + '/owner/store/appearance'); await ready(page);
        const original = (await documentState(page)).sections.find(section => section.id === 'our-story');
        const image = original.rows[0].columns.find(column => column.id === 'story-photo').elements[0];

        await focus(page, 'story-text');
        await page.locator('[data-layout-field=background_image_id]:visible').click();
        const picker = page.locator('[data-layout-media-dialog]');
        await picker.locator('[data-layout-media-source=uploads]').click();
        await picker.locator('[data-layout-media-id="' + image.image_id + '"]').click();
        await picker.locator('[data-layout-media-confirm]').click(); await ready(page);
        await choose(page, 'column-padding', 16);
        await choose(page, 'column-min-height', 'regular');
        await choose(page, 'column-tablet-span', 5);
        await choose(page, 'column-tablet-order', 2);
        await toggle(page, 'column-tablet-hidden', true);
        assert.equal(await page.locator('[data-layout-field=column-mobile-hidden]:visible').isChecked(), true);
        await choose(page, 'column-mobile-span', 6);
        await choose(page, 'column-mobile-span', 0);
        await choose(page, 'column-mobile-order', 3);
        await choose(page, 'column-mobile-order', 0);
        await toggle(page, 'column-mobile-hidden', false);

        await focus(page, 'story-heading');
        const color = page.locator('.layout-color:visible');
        await color.locator('input[type=checkbox]').uncheck();
        await color.locator('input[type=color]').fill('#123456'); await ready(page);
        await focus(page, 'story-copy', 'advanced');
        await page.locator('[data-layout-device-visibility=tablet]:visible').check(); await ready(page);
        await page.locator('[data-layout-device-visibility=mobile]:visible').uncheck(); await ready(page);
        await focus(page, 'our-story'); await choose(page, 'text_tone', 'light');
        console.log('Native column and element controls configured.');

        const column = fields => ({id: 'seed-column', span: 12, align: 'top', elements: [], ...fields});
        const section = (label, fields = {}, columnFields = {}) => ({id: 'seed-section', label, background: '', padding: 32,
            rows: [{id: 'seed-row', gap: 24, columns: [column(columnFields)]}], ...fields});
        const seeds = [
            section('Background only', {background_image_id: image.image_id, background_image_url: image.image_url, min_height: 'regular'}),
            section('Column background only', {}, {background_image_id: image.image_id, background_image_url: image.image_url, min_height: 'regular'}),
            section('Legacy empty'),
            section('Legacy empty with height', {min_height: 'regular'}),
            section('Column color only', {}, {background: '#abcdef', min_height: 'compact'}),
            section('Section color only', {background: '#abcdee', min_height: 'compact'}),
        ];
        for (const seed of seeds) {
            const result = await page.evaluate(section => {
                const editor = document.querySelector('[data-appearance-editor]'); let result;
                editor.addEventListener('appearance:section-inserted', event => { result = event.detail; }, {once: true});
                editor.dispatchEvent(new CustomEvent('appearance:insert-layout-section', {detail: {section}}));
                return result;
            }, seed);
            assert.equal(result.success, true, result.message); await ready(page);
        }
        const ids = {};
        for (const seed of seeds) ids[seed.label] = (await sectionByLabel(page, seed.label)).id;
        const frame = page.frameLocator('[data-appearance-frame]');
        const canvasSection = label => frame.locator('[data-layout-section="' + ids[label] + '"]');
        const publicSection = label => publicPage.locator('[data-layout-section="' + ids[label] + '"]');
        const save = async () => {
            const response = page.waitForResponse(response => response.url() === origin + '/owner/store/appearance' && response.request().method() === 'POST');
            const navigation = page.waitForNavigation({url: origin + '/owner/store/appearance?saved=1', waitUntil: 'load'});
            await page.evaluate(() => document.querySelector('form.appearance-layout').requestSubmit(document.querySelector('button[name=appearance_action][value=publish]')));
            assert.equal((await response).status(), 200);
            await navigation; await ready(page);
            await page.reload(); await ready(page);
            const publicResponse = await publicPage.goto(origin + '/s/' + fixture.slug);
            assert.equal(publicResponse.status(), 200);
        };
        const checkBackgrounds = async () => {
            for (const label of ['Background only', 'Column background only', 'Column color only', 'Section color only']) {
                const canvas = await metrics(canvasSection(label)), published = await metrics(publicSection(label));
                assert.notEqual(canvas.display, 'none', label + ' canvas');
                assert.notEqual(published.display, 'none', label + ' public');
                assert.ok(canvas.height >= 160 && published.height >= 160, label + ' height');
                assert.equal(canvas.height, published.height, label + ' preview/public height');
                assert.notEqual(canvas.pointerEvents, 'none', label + ' editable canvas');
            }
            for (const label of ['Legacy empty', 'Legacy empty with height']) {
                assert.equal((await metrics(canvasSection(label))).display, 'none', label + ' canvas');
                assert.equal((await metrics(publicSection(label))).display, 'none', label + ' public');
            }
            const columnSection = await sectionByLabel(page, 'Column background only');
            for (const root of [frame, publicPage]) {
                const row = root.locator('[data-layout-row="' + columnSection.rows[0].id + '"]');
                assert.equal((await metrics(row)).display, 'grid'); assert.ok((await metrics(row)).height >= 280);
            }
            for (const locator of [canvasSection('Background only'), publicSection('Background only')]) {
                await locator.evaluate(node => node.hidden = true);
                assert.equal((await metrics(locator)).display, 'none', 'explicit hidden wins over background and min-height');
                await locator.evaluate(node => node.hidden = false);
            }
        };

        for (const overlay of [0, 45, 90]) {
            await focus(page, ids['Background only']);
            const input = page.locator('[data-layout-field=background_overlay]:visible');
            await input.fill(String(overlay)); await input.dispatchEvent('change'); await ready(page);
            await save(); await checkBackgrounds();
            assert.equal((await sectionByLabel(page, 'Background only')).background_overlay, overlay);
            for (const locator of [canvasSection('Background only'), publicSection('Background only')]) {
                const background = await metrics(locator);
                assert.match(background.background, /linear-gradient\(/); assert.match(background.background, /url\(/);
                assert.equal(await locator.evaluate(node => Number(getComputedStyle(node).getPropertyValue('--layout-section-overlay'))), overlay / 100);
                const alpha = await locator.evaluate(node => {
                    const gradient = getComputedStyle(node).backgroundImage.split('), url(')[0];
                    const match = gradient.match(/rgba\(0, 0, 0, ([\d.]+)\)/);
                    return match ? Number(match[1]) : gradient.includes('rgb(0, 0, 0)') ? 1 : NaN;
                });
                assert.equal(alpha, overlay / 100, 'actual rendered gradient alpha');
            }
            console.log('Preview/save/reload/public PASS for overlay ' + overlay + '.');
        }
        const state = await documentState(page), savedColumn = state.sections.find(section => section.id === 'our-story').rows[0].columns.find(column => column.id === 'story-text');
        assert.deepEqual(savedColumn.responsive.tablet, {span: 5, order: 2, hidden: true});
        assert.deepEqual(savedColumn.responsive.mobile, {span: 0, order: 0, hidden: false});
        assert.equal(savedColumn.background_image_id, image.image_id); assert.equal(savedColumn.padding, 16); assert.equal(savedColumn.min_height, 'regular');
        assert.equal(savedColumn.background_image_url, image.image_url);
        const savedText = savedColumn.elements.find(element => element.id === 'story-copy');
        assert.equal(savedText.responsive.tablet.hidden, true); assert.equal(savedText.responsive.mobile.hidden, false);
        for (const [device, width] of [['desktop', 1440], ['tablet', 800], ['mobile', 390]]) {
            await page.locator('button[data-preview-device=' + device + ']').click(); await ready(page);
            await publicPage.setViewportSize({width, height: 1000});
            for (const root of [frame, publicPage]) {
                const actual = await metrics(root.locator('[data-layout-column=story-text]'));
                assert.equal(actual.display, device === 'tablet' ? 'none' : 'flex');
                assert.equal(actual.order, device === 'tablet' ? '2' : '0');
                assert.equal(actual.minHeight, '280px'); assert.equal(actual.padding, '16px');
                assert.ok(actual.background.includes(new URL(image.image_url, origin).href));
                if (device === 'tablet') assert.equal(actual.span, 'span 5');
                if (device === 'mobile') assert.equal(actual.span, 'auto', 'mobile auto retains the legacy one-column row');
                assert.equal(await root.locator('[data-layout-element=story-copy]').evaluate(node => getComputedStyle(node).display), device === 'tablet' ? 'none' : 'block');
                assert.equal(await root.locator('[data-layout-element=story-heading] .layout-heading').evaluate(node => getComputedStyle(node).color), 'rgb(18, 52, 86)');
            }
        }
        await publicPage.screenshot({path: path.join(output, 'public-mobile.png'), fullPage: true});
        assert.deepEqual(errors, []);
        console.log('PASS native column controls -> preview/save/reload; mobile zero/false overrides; background-only section/row and legacy/hidden guards; overlay 0/45/90; inline color; desktop/tablet/mobile Twig rendering');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
