const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const { chromium, firefox } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');

const stylePath = path.resolve(__dirname, '../../resources/storefront-kits/flowers/styles.json');
const styleSource = fs.readFileSync(stylePath, 'utf8');
const styles = JSON.parse(styleSource).styles;
const entries = Object.entries(styles);
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18103';
const local = /^http:\/\/127\.0\.0\.1:\d+$/.test(origin);
const adminOnly = process.argv.includes('--admin-only');
const admin = process.argv.includes('--admin') || adminOnly;
const homeOnly = process.argv.includes('--home-only');
const fixtureArg = process.argv.find(arg => arg.startsWith('--fixture-file='));
const output = process.env.SHOPSBOX_QA_OUTPUT ? path.resolve(process.env.SHOPSBOX_QA_OUTPUT) : path.resolve(__dirname, '../../var/flowers-native');
const contractFiles = [
    'resources/storefront-kits/flowers/styles.json',
    'src/Tenant/Application/Service/NativeFlowerKitComposition.php',
    'src/Tenant/Application/Service/StorefrontKitStyle.php',
    'src/Tenant/Application/Service/LayoutDocumentNormalizer.php',
    'src/Tenant/Application/Service/LegacyThemeLayoutConverter.php',
    'src/Tenant/Presentation/Http/Controller/StoreAppearanceController.php',
    'src/Tenant/Application/Service/NativeMediaElementNormalizer.php',
    'src/Tenant/Application/Service/StoreChromeNormalizer.php',
    'templates/storefront/home.html.twig',
    'templates/storefront/_layout_section.html.twig',
    'templates/storefront/_layout_media_element.html.twig',
    'templates/storefront/_chrome_header.html.twig',
    'templates/tenant/_appearance_chrome_fields.html.twig',
    'templates/tenant/_layout_media_picker.html.twig',
    'public/assets/layout-blocks.css',
    'public/assets/layout-media-elements.css',
    'public/assets/layout-media-picker.js',
    'public/assets/layout-media-picker.css',
    'public/assets/layout-preflight.js',
    'public/assets/store-chrome.css',
    'public/assets/store-chrome.js',
];
const generation = () => Object.fromEntries(contractFiles.map(file => [file, crypto.createHash('sha256').update(fs.readFileSync(path.resolve(__dirname, '../..', file))).digest('hex')]));
const report = { stylesSha256: crypto.createHash('sha256').update(styleSource).digest('hex'), generation: generation(), origin, scope: adminOnly ? 'admin-only' : homeOnly ? 'home-only' : 'home-catalog-product', public: [], admin: [], signatures: {}, failures: [] };
report.startedAt = new Date().toISOString();
report.generationHash = crypto.createHash('sha256').update(JSON.stringify(report.generation)).digest('hex');
report.testSha256 = crypto.createHash('sha256').update(fs.readFileSync(__filename)).digest('hex');
assert.equal(entries.length, 5, 'The active flower catalog must contain exactly five definitions');
for (const [id, style] of entries) assert.equal(style.home_layout, 'free', id + ': native blueprint contract is not ready');
assert.equal(new Set(entries.map(([, style]) => style.native_composition)).size, 5, 'Five distinct native composition families');
for (const [id, style] of entries) assert.ok(style.sections.length && style.sections.every(section => section.startsWith('layout:')), id + ': definitions contain only native section keys');
assert.equal(new Set(entries.map(([, style]) => style.header_layout)).size, 5, 'Five distinct header compositions, not palette variants');
if (admin) {
    assert.ok(local && process.env.SHOPSBOX_QA_ALLOW_FIXTURE_WRITES === '1' && fixtureArg, 'Admin QA requires explicit local fixture-write permission and --fixture-file=...');
    assert.ok(!process.argv.includes('--public-only'), '--admin and --public-only are exclusive');
}
fs.mkdirSync(output, { recursive: true });
fs.writeFileSync(path.join(output, 'run-status.json'), JSON.stringify({ status: 'RUNNING', startedAt: report.startedAt, generationHash: report.generationHash, testSha256: report.testSha256 }, null, 2));

const ready = async page => {
    await page.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));
    await page.locator('[data-appearance-frame].is-ready').waitFor();
};
const state = async page => JSON.parse(await page.locator('form.appearance-layout [data-layout-document]').inputValue());
const homeSections = doc => doc.sections.filter(section => !section.surface || section.surface === 'home');
const homeTree = async page => {
    for (let i = 0; i < 10; i++) {
        const kind = await page.locator('[data-appearance-editor]').getAttribute('data-help-screen');
        if (kind === 'tree') return;
        if (kind === 'home') break;
        await page.locator('[data-navigation-back]').click();
    }
    await page.locator('[data-help="editor.menu.templates"]').click();
    await page.locator('[data-help="editor.pages.home"]').click();
    await page.locator('[data-navigation-section]').first().waitFor();
};

async function nativeHome(scope, label) {
    assert.equal(await scope.locator('.home-layout-free').count(), 1, label + ': free root');
    const roots = scope.locator('.home-section-stream > [data-storefront-section]');
    const names = await roots.evaluateAll(nodes => nodes.map(node => node.dataset.storefrontSection));
    assert.ok(names.length >= 3, label + ': populated native page');
    assert.ok(names.every(name => name.startsWith('layout:')), label + ': legacy root: ' + names.join(','));
    assert.equal(await scope.locator('.home-section-stream [data-storefront-section]:not([data-layout-section])').count(), 0, label + ': no legacy nested section');
    assert.equal(await scope.locator('.home-section-stream > :not([data-layout-section])').count(), 0, label + ': every root belongs to the native tree');
    assert.equal(await scope.locator('.storefront-hero-slider,.home-hero-mosaic,[data-storefront-section="benefits"],[data-storefront-section="content"],[data-storefront-section="faq"],[data-storefront-section="featured"],[data-storefront-section^="product:"]').count(), 0, label + ': legacy blocks absent');
    assert.equal(await scope.locator('.main h1').count(), 1, label + ': one native H1');
    assert.equal(await scope.locator('.main h1').evaluate(node => !!node.closest('[data-layout-element]')), true, label + ': H1 is editable');
    for (const root of await roots.all()) {
        assert.ok(await root.locator('[data-layout-row]').count(), label + ': section has native rows');
        assert.ok(await root.locator('[data-layout-column]').count(), label + ': section has native columns');
        assert.ok(await root.locator('[data-layout-element]').count(), label + ': section has native elements');
        const box = await root.boundingBox();
        assert.ok(box && box.width > 0 && box.height > 0, label + ': section is not blank/hidden');
    }
    return names;
}

async function assets(page) {
    await page.locator('img').evaluateAll(nodes => nodes.forEach(node => { node.loading = 'eager'; }));
    await page.waitForFunction(() => [...document.images].every(image => !image.getAttribute('src') || image.complete && image.naturalWidth > 0), null, { timeout: 30000 });
    const result = await page.evaluate(async () => {
        await document.fonts.ready;
        const urls = new Set([...document.querySelectorAll('.main img')].map(image => image.currentSrc || image.src).filter(Boolean));
        for (const node of document.querySelectorAll('.main *')) {
            if (!node.getClientRects().length) continue;
            const background = getComputedStyle(node).backgroundImage;
            for (const match of background.matchAll(/url\(["']?(.*?)["']?\)/g)) urls.add(new URL(match[1], location.href).href);
        }
        const checked = [];
        for (const url of urls) {
            const image = new Image();
            image.src = url;
            await image.decode();
            if (image.naturalWidth < 64 || image.naturalHeight < 64 || /\.svg(?:[?#]|$)/i.test(url) || url.startsWith('data:')) continue;
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 16;
            const context = canvas.getContext('2d', { willReadFrequently: true });
            context.drawImage(image, 0, 0, 16, 16);
            const pixels = context.getImageData(0, 0, 16, 16).data;
            const colors = new Set();
            for (let i = 0; i < pixels.length; i += 4) if (pixels[i + 3] > 16) colors.add([pixels[i], pixels[i + 1], pixels[i + 2]].map(value => value >> 4).join(','));
            checked.push({ url, width: image.naturalWidth, height: image.naturalHeight, colors: colors.size });
        }
        return checked;
    });
    assert.ok(result.length > 0, 'Native page has real photo assets');
    assert.ok(result.some(item => item.colors >= 8), 'At least one photo has nonblank pixels');
    for (const item of result) assert.ok(item.colors > 1, 'Blank asset: ' + item.url);
    return result;
}

async function geometry(page, label) {
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), label + ': horizontal overflow');
    const failures = await page.locator('.main h1,.main h2,.main h3,.main .button,.storefront-header-row').evaluateAll(nodes => {
        const failures = [];
        for (const node of nodes) {
            const box = node.getBoundingClientRect();
            if (!box.width || !box.height) continue;
            const track = node.closest('[data-carousel-track]');
            if (track) {
                const clip = track.getBoundingClientRect();
                if (box.right <= clip.left || box.left >= clip.right) continue;
            }
            if (!track && (box.left < -1 || box.right > innerWidth + 1)) failures.push('outside: ' + node.tagName + ' ' + node.textContent.trim().slice(0, 60));
            if (node.scrollWidth > node.clientWidth + 2) failures.push('text: ' + node.textContent.trim().slice(0, 60));
        }
        const modules = [...document.querySelectorAll('.storefront-header-row > [data-header-module],.storefront-header-row > [data-responsive-menu-toggle]')]
            .filter(node => node.getClientRects().length).map(node => ({ name: node.dataset.headerModule || 'toggle', box: node.getBoundingClientRect() }));
        for (let i = 0; i < modules.length; i++) for (const b of modules.slice(i + 1)) {
            const a = modules[i];
            if (Math.min(a.box.right, b.box.right) - Math.max(a.box.left, b.box.left) > 1 && Math.min(a.box.bottom, b.box.bottom) - Math.max(a.box.top, b.box.top) > 1) failures.push(a.name + '/' + b.name);
        }
        return failures;
    });
    assert.deepEqual(failures, [], label + ': overlap/text clipping');
}

async function settledHeader(page) {
    await page.waitForFunction(() => {
        const header = document.querySelector('[data-storefront-chrome]');
        return header && !header.classList.contains('is-menu-open') && header.querySelector('[data-responsive-menu-toggle]').getAttribute('aria-expanded') === 'false';
    });
    await page.evaluate(async () => {
        const header = document.querySelector('[data-storefront-chrome]');
        const finite = header.getAnimations({ subtree: true }).filter(animation => Number.isFinite(animation.effect?.getComputedTiming().endTime));
        await Promise.all(finite.map(animation => animation.finished.catch(() => {})));
        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    });
    assert.equal(await page.locator('[data-responsive-menu-toggle]').getAttribute('aria-expanded'), 'false');
    assert.equal(await page.locator('.storefront-header.is-menu-open').count(), 0, 'Screenshot captures the closed, settled header');
}

const signature = page => page.locator('.home-section-stream > [data-layout-section]').evaluateAll(sections => sections.map(section => ({
    width: section.dataset.sectionWidth || 'inherit',
    height: section.dataset.sectionHeight || 'auto',
    background: getComputedStyle(section).backgroundImage !== 'none',
    rows: [...section.querySelectorAll('[data-layout-row]')].map(row => ({
        tablet: row.dataset.rowTabletGrid || '', mobile: row.dataset.rowMobileGrid || '',
        columns: [...row.querySelectorAll(':scope > [data-layout-column]')].map(column => ({
            span: column.style.getPropertyValue('--layout-span').trim(),
            background: getComputedStyle(column).backgroundImage !== 'none',
            elements: [...column.querySelectorAll(':scope > [data-layout-element]')].map(element => ({
                type: element.dataset.layoutType,
                heading: element.querySelector('h1,h2,h3,h4')?.tagName || '',
                align: [...element.classList].filter(value => /^(text-|columns-|layout-element-)/.test(value)),
                productLayout: element.querySelector('[data-product-carousel]') ? 'carousel' : '',
            })),
        })),
    })),
})));

async function publicMatrix(browser, engine) {
    const signatures = new Map();
    for (const [id, style] of entries) for (const width of engine === 'firefox' ? [390] : [1440, 390, 320]) {
        const context = await browser.newContext({ viewport: { width, height: 900 } });
        context.setDefaultNavigationTimeout(60000);
        await context.route('**/*', route => new URL(route.request().url()).origin === origin && ['GET', 'HEAD'].includes(route.request().method()) ? route.continue() : route.abort());
        const page = await context.newPage(), errors = [];
        page.on('pageerror', error => errors.push(error.message));
        try {
            const response = await page.goto(origin + '/templates/demo/flowers--' + id, { waitUntil: 'domcontentloaded' });
            assert.equal(response.status(), 200, id);
            const roots = await nativeHome(page, id);
            assert.deepEqual(roots, style.sections, id + ': native blueprint section order');
            assert.equal(await page.locator('.chrome-' + style.header_layout).count(), 1, id + ': header layout');
            const phoneStructure = await page.locator('.storefront-header .chrome-phone').evaluateAll(nodes => nodes.every(node => {
                const link = node.closest('a');
                const address = node.closest('address[data-header-module="header-contacts"]');
                return !!address && !address.closest('a') && (!link || link.matches('.chrome-phone[href^="tel:"]'));
            }));
            assert.ok(phoneStructure, 'Phone stays in the contacts module, never in a navigation link');
            assert.equal(await page.locator('.storefront-menu > a[href^="tel:"], .storefront-menu > a[href^="mailto:"], .storefront-menu > a .chrome-phone').count(), 0, 'Contacts never become drawer menu links');
            if (width <= 900 && await page.locator('.storefront-header').getAttribute('data-mobile-show-contacts') === '0') {
                assert.equal(await page.locator('.storefront-header .chrome-header-contacts').isVisible(), false, 'Mobile contacts option hides the contacts module, including in the drawer');
            }
            const photos = await assets(page);
            await geometry(page, id + '/' + width);
            const shape = await signature(page);
            if (width === 1440 || engine === 'firefox') signatures.set(id, JSON.stringify(shape));
            const toggle = page.locator('[data-responsive-menu-toggle]');
            if (style.header_layout === 'drawer' || width <= 900) {
                assert.ok(await toggle.isVisible(), id + ': drawer toggle available');
                await toggle.click();
                await page.locator('.chrome-menu-close').waitFor({ state: 'visible' });
                if (width <= 900 && await page.locator('.storefront-header').getAttribute('data-mobile-show-contacts') === '0') {
                    assert.equal(await page.locator('.storefront-header .chrome-header-contacts').isVisible(), false, 'Disabled mobile contacts stay hidden in the open drawer');
                }
                await page.keyboard.press('Escape');
                assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
            }
            await settledHeader(page);
            const headerState = await page.locator('.storefront-header').evaluate(header => ({
                mobileLayout: header.dataset.mobileLayout,
                mobileShowContacts: header.dataset.mobileShowContacts,
                open: header.classList.contains('is-menu-open'),
                expanded: header.querySelector('[data-responsive-menu-toggle]').getAttribute('aria-expanded'),
                toggleTransforms: [...header.querySelectorAll('[data-responsive-menu-toggle] > span')].map(node => getComputedStyle(node).transform),
                contactsVisible: [...header.querySelectorAll('.chrome-header-contacts')].some(node => node.getClientRects().length > 0),
            }));
            const prefix = engine + '-' + id + '-' + width;
            await page.screenshot({ path: path.join(output, prefix + '.png'), animations: 'disabled' });
            await page.screenshot({ path: path.join(output, prefix + '-full.png'), fullPage: true, animations: 'disabled' });
            const capturedAt = new Date().toISOString();
            const screenshot = prefix + '.png';
            const screenshotSha256 = crypto.createHash('sha256').update(fs.readFileSync(path.join(output, screenshot))).digest('hex');
            report.public.push({ engine, id, family: style.native_composition, width, roots, photos, signature: shape, headerState, capturedAt, screenshot, screenshotSha256 });
            if (!homeOnly) {
                await page.goto(origin + '/templates/demo/flowers--' + id + '/products', { waitUntil: 'domcontentloaded' });
                assert.ok(await page.locator('.product-card').count(), id + ': real catalog');
                const product = await page.locator('.product-media').first().getAttribute('href');
                await page.goto(new URL(product, origin).href, { waitUntil: 'domcontentloaded' });
                await page.locator('[data-product-component]').waitFor();
                await assets(page);
                await geometry(page, id + ': PDP/' + width);
            }
            assert.deepEqual(errors, [], id);
            console.log('PASS native ' + (homeOnly ? 'home' : 'home/catalog/PDP'), engine, id, width);
        } catch (error) {
            await page.screenshot({ path: path.join(output, engine + '-' + id + '-' + width + '-failure.png'), fullPage: true }).catch(() => {});
            report.failures.push({ engine, id, width, error: error.message });
            console.error('FAIL', engine, id, width, error.message);
        } finally { await context.close(); }
    }
    if (new Set(signatures.values()).size !== 5) report.failures.push({ engine, error: 'Content structures must differ without palette/text/image URLs/header; observed ' + new Set(signatures.values()).size + '/5' });
    report.signatures[engine] = Object.fromEntries(signatures);
}

async function adminMatrix(browser) {
    const fixtures = JSON.parse(fs.readFileSync(path.resolve(fixtureArg.slice('--fixture-file='.length)), 'utf8'));
    for (const [id, style] of entries) {
        const fixture = fixtures[id];
        assert.ok(fixture?.store && /^kit-flowers-/.test(fixture.slug) && fixture.email === fixture.slug + '@example.test', 'Fresh dedicated flower fixture required for ' + id);
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        await context.addInitScript(store => localStorage.setItem('shopsbox-appearance-autosave:' + store, 'off'), fixture.store);
        await context.route('**/*', route => {
            const request = route.request(), url = new URL(request.url());
            const allowedPost = request.method() === 'POST' && ['/owner/store/appearance/canvas', '/owner/store/appearance'].includes(url.pathname);
            return url.origin === origin && (['GET', 'HEAD'].includes(request.method()) || allowedPost) ? route.continue() : route.abort();
        });
        try {
            const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
            const login = await context.request.post(origin + '/auth/login', { form: { email: fixture.email, password: 'Workflow-local-2026!', _token: token }, maxRedirects: 0 });
            assert.equal(login.status(), 302);
            const page = await context.newPage(), errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.goto(origin + '/owner/store/appearance?kit=flowers&kit_style=' + id);
            await ready(page);
            assert.equal(await page.locator('[name=home_layout]').inputValue(), 'free');
            const doc = await state(page), sections = homeSections(doc);
            const frame = page.frameLocator('[data-appearance-frame]');
            const roots = await nativeHome(frame, id + ': admin');
            assert.deepEqual(roots, sections.map(section => 'layout:' + section.id), 'All native home sections rendered in document order');
            await homeTree(page);
            const treeKeys = await page.locator('.navigation-tree > [data-navigation-section]').evaluateAll(nodes => nodes.map(node => node.dataset.navigationSection));
            assert.deepEqual(treeKeys, roots, id + ': free admin tree has no unchecked legacy sections');
            for (const section of sections) {
                const entry = page.locator('[data-navigation-section="layout:' + section.id + '"]');
                assert.ok(await entry.isVisible(), 'Section exposed in tree: ' + section.id);
                for (const row of section.rows) {
                    const rowNode = entry.locator('[data-structure-row="' + row.id + '"]');
                    assert.ok(await rowNode.isVisible(), 'Row exposed in tree: ' + row.id);
                    for (const column of row.columns) assert.ok(await rowNode.locator('[data-structure-column="' + column.id + '"]').isVisible(), 'Column exposed in tree: ' + column.id);
                }
            }
            const heading = sections.flatMap(section => section.rows.flatMap(row => row.columns.flatMap(column => column.elements))).find(element => element.type === 'heading' && element.text);
            assert.ok(heading, 'Native editable heading');
            await page.locator('[data-structure-element="' + heading.id + '"] .structure-element-handle').click();
            const text = 'Проверка native ' + id;
            await page.locator('[data-layout-field=text]:visible').fill(text);
            await ready(page);
            assert.equal(await frame.locator('[data-layout-element="' + heading.id + '"]').innerText(), text);
            const save = page.waitForResponse(response => new URL(response.url()).pathname === '/owner/store/appearance' && response.request().method() === 'POST');
            save.catch(() => {});
            await page.locator('button[name=appearance_action][value=publish]:visible').first().click();
            assert.ok((await save).ok(), id + ': native save');
            await page.waitForURL(url => url.pathname === '/owner/store/appearance' && url.searchParams.get('saved') === '1');
            await ready(page);
            await page.reload();
            await ready(page);
            const reloaded = await state(page);
            const savedHeading = homeSections(reloaded).flatMap(section => section.rows.flatMap(row => row.columns.flatMap(column => column.elements))).find(element => element.id === heading.id);
            assert.equal(savedHeading?.text, text);
            assert.equal(await page.locator('[name=home_layout]').inputValue(), 'free');
            assert.equal(await page.locator('[name="chrome[header][layout]"]').inputValue(), style.header_layout);
            await nativeHome(page.frameLocator('[data-appearance-frame]'), id + ': reload');
            const publicPage = await context.newPage();
            await publicPage.goto(origin + '/s/' + fixture.slug);
            await nativeHome(publicPage, id + ': persisted storefront');
            assert.equal(await publicPage.locator('[data-layout-element="' + heading.id + '"]').innerText(), text);
            assert.deepEqual(errors, []);
            report.admin.push({ id, store: fixture.store, editedElement: heading.id, saved: true });
            console.log('PASS native admin tree/edit/save/reload', id);
        } finally { await context.close(); }
    }
}

(async () => {
    const engines = adminOnly ? ['chromium'] : process.argv.includes('--firefox') ? ['firefox'] : ['chromium', 'firefox'];
    for (const engine of engines) {
        assert.deepEqual(generation(), report.generation, 'Contract generation changed during QA; wait for a stable candidate');
        const browser = await (engine === 'firefox' ? firefox : chromium).launch({ executablePath: engine === 'firefox' ? process.env.SHOPSBOX_QA_FIREFOX_BIN || path.resolve(__dirname, '../../var/firefox-1495-qa/firefox/firefox.exe') : 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
        try {
            if (!adminOnly) await publicMatrix(browser, engine);
            if (admin && engine === 'chromium') await adminMatrix(browser);
        } finally { await browser.close(); }
    }
    report.finalGeneration = generation();
    report.stableGeneration = JSON.stringify(report.finalGeneration) === JSON.stringify(report.generation);
    report.completedAt = new Date().toISOString();
    fs.writeFileSync(path.join(output, adminOnly ? 'admin-report.json' : 'report.json'), JSON.stringify(report, null, 2));
    assert.deepEqual(report.finalGeneration, report.generation, 'Contract generation changed during QA; do not report mixed-generation PASS');
    assert.deepEqual(report.failures, [], 'Public matrix has failures; inspect failure-report.json and screenshots');
    fs.writeFileSync(path.join(output, 'run-status.json'), JSON.stringify({ status: 'FUNCTIONAL_PASS_SCREENSHOTS_READY', startedAt: report.startedAt, completedAt: report.completedAt, generationHash: report.generationHash, report: adminOnly ? 'admin-report.json' : 'report.json', screenshots: report.public.map(item => ({ file: item.screenshot, sha256: item.screenshotSha256, capturedAt: item.capturedAt })) }, null, 2));
})().catch(error => {
    report.completedAt = new Date().toISOString();
    report.finalGeneration = generation();
    report.stableGeneration = JSON.stringify(report.finalGeneration) === JSON.stringify(report.generation);
    report.error = error.message;
    fs.writeFileSync(path.join(output, adminOnly ? 'admin-report.json' : 'report.json'), JSON.stringify(report, null, 2));
    fs.writeFileSync(path.join(output, 'failure-report.json'), JSON.stringify(report, null, 2));
    fs.writeFileSync(path.join(output, 'run-status.json'), JSON.stringify({ status: 'FAILED', startedAt: report.startedAt, completedAt: report.completedAt, generationHash: report.generationHash, stableGeneration: report.stableGeneration, publicCases: report.public.length, adminCases: report.admin.length, failures: report.failures, error: error.message, report: 'failure-report.json', screenshots: report.public.map(item => ({ file: item.screenshot, sha256: item.screenshotSha256, capturedAt: item.capturedAt })) }, null, 2));
    console.error(error); process.exitCode = 1;
});
