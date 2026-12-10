const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium, firefox } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const styles = require('../../resources/storefront-kits/flowers/styles.json').styles;
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18103';
const out = path.resolve(__dirname, '../../var/flowers-v2');
fs.mkdirSync(out, { recursive: true });
const isFirefox = process.argv.includes('--firefox');
const publicOnly = process.argv.includes('--public-only') || origin !== 'http://127.0.0.1:18103';
const ready = async p => {
    await p.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));
    await p.locator('[data-appearance-frame].is-ready').waitFor();
};
const completeImages = async p => {
    await p.locator('img').evaluateAll(nodes => nodes.forEach(n => n.loading = 'eager'));
    await p.waitForFunction(() => [...document.images].every(i => !i.getAttribute('src') || (i.complete && i.naturalWidth)));
};
(async () => {
    const browser = await (isFirefox ? firefox : chromium).launch({
        executablePath: isFirefox ? path.resolve(__dirname, '../../var/firefox-1495-qa/firefox/firefox.exe') : 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true,
    });
    try {
        for (const [id, style] of Object.entries(styles)) for (const width of (isFirefox ? [390] : [1440, 390, 320])) {
            const height = process.argv.includes('--short') ? 700 : 900;
            const c = await browser.newContext({ viewport: { width, height } });
            await c.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
            const p = await c.newPage(), errors = [];
            p.on('pageerror', e => errors.push(e.message));
            const response = await p.goto(origin + '/templates/demo/flowers--' + id);
            assert.equal(response.status(), 200, id);
            await completeImages(p);
            assert.equal(await p.locator('.home-layout-' + style.home_layout).count(), 1);
            assert.equal(await p.locator('.chrome-' + style.header_layout).count(), 1);
            assert.equal(await p.locator('h1').count(), 1);
            assert.equal(await p.locator('.product-card').count(), Math.min(style.featured_limit || 6, 6) + 4);
            assert.equal(await p.locator('.home-mosaic-panel').count(), style.hero_presentation === 'mosaic' ? 3 : 0);
            assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), id + ' fits ' + width);
            const overflow = await p.locator('h1,h2,h3,.button').evaluateAll(nodes => nodes.filter(n => n.getBoundingClientRect().width && n.scrollWidth > n.clientWidth + 2).map(n => n.textContent.trim()));
            assert.deepEqual(overflow, [], id + ' text fits ' + width);
            const first = await p.locator('.home-section-stream > [data-storefront-section]').first().getAttribute('data-storefront-section');
            assert.equal(first, style.sections[0]);
            if (width <= 600) {
                const hero = p.locator(style.hero_presentation === 'mosaic' ? '.home-mosaic-panel' : '.storefront-hero').first();
                assert.ok((await hero.boundingBox()).height >= 360, id + ' mobile hero keeps its height');
                if (style.hero_presentation === 'mosaic') assert.equal(await hero.locator('img').evaluate(n => getComputedStyle(n).objectFit), 'cover');
                else assert.ok(await hero.evaluate(n => getComputedStyle(n).backgroundSize.includes('cover')));
            }
            if (height === 700) {
                const next = style.hero_presentation === 'mosaic'
                    ? p.locator('.home-mosaic-panel').nth(1)
                    : p.locator('.home-section-stream > [data-storefront-section]').nth(1).locator('h2,img').first();
                assert.ok(await next.evaluate(n => n.getBoundingClientRect().top < innerHeight), id + ' next content hint ' + width);
            }
            if (style.header_layout === 'drawer' || width < 769) {
                const toggle = p.locator('[data-responsive-menu-toggle]');
                if (await toggle.isVisible()) {
                    await toggle.click();
                    await p.waitForFunction(() => document.querySelector('[data-responsive-menu-toggle]').getAttribute('aria-expanded') === 'true');
                    await p.keyboard.press('Escape');
                    assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
                }
            }
            if (style.home_layout === 'catalog' && width < 1001) {
                const categories = p.locator('[data-home-categories]');
                assert.equal(await categories.getAttribute('open'), null);
                await categories.locator('summary').click();
                assert.ok(await categories.locator('nav').isVisible());
                await categories.locator('summary').click();
            }
            await p.screenshot({ path: path.join(out, (isFirefox ? 'ff-' : '') + id + '-' + width + '.png') });
            if (width === 1440) {
                await p.screenshot({ path: path.join(out, id + '-1440-full.png'), fullPage: true });
                await p.locator('.template-demo-bar').evaluate(n => n.hidden = true);
                await p.screenshot({ path: path.join(out, id + '-preview.png') });
            }
            await p.goto(origin + '/templates/demo/flowers--' + id + '/products');
            assert.equal(await p.locator('.product-card').count(), 10);
            assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await p.locator('.product-media').first().click();
            await p.locator('[data-product-component]').waitFor();
            await completeImages(p);
            assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'PDP fits ' + id + ' ' + width);
            assert.deepEqual(errors, []);
            await c.close();
            console.log('PASS native demo/home/catalog/PDP', id, width, isFirefox ? 'Firefox' : 'Chrome');
        }
        if (!isFirefox) {
            const p = await browser.newPage();
            for (const id of ['botanical', 'powder', 'gallery', 'garden', 'orchid']) {
                assert.equal((await p.goto(origin + '/templates/demo/flowers--' + id)).status(), 200);
                assert.equal(await p.locator('.home-layout-classic').count(), 1);
            }
            await p.close();
        }
        if (!publicOnly && !isFirefox) {
            const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/storefront-kits-fixture.php flowers'], { encoding: 'utf8' })).flowers;
            const c = await browser.newContext({ viewport: { width: 1440, height: 900 } });
            await c.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
            const token = (await (await c.request.get(origin + '/auth/login/csrf')).json()).token;
            await c.request.post(origin + '/auth/login', { form: { email: fixture.email, password: 'Workflow-local-2026!', _token: token }, maxRedirects: 0 });
            const p = await c.newPage();
            for (const [id, style] of Object.entries(styles)) {
                await p.goto(origin + '/owner/store/appearance?kit=flowers&kit_style=' + id);
                await ready(p);
                assert.equal(await p.locator('[name=home_layout]').inputValue(), style.home_layout);
                assert.equal(await p.locator('[name=hero_presentation]').inputValue(), style.hero_presentation);
                const frame = p.frameLocator('[data-appearance-frame]');
                assert.equal(await frame.locator('.home-layout-' + style.home_layout).count(), 1);
                const text = 'Проверка редактирования ' + id;
                await p.evaluate(value => {
                    const input = document.querySelector('[name="hero_slides[0][title]"]');
                    input.value = value; input.dispatchEvent(new Event('input', { bubbles: true }));
                }, text);
                await ready(p);
                const saved = p.waitForResponse(r => r.url().endsWith('/owner/store/appearance') && r.request().method() === 'POST');
                await p.evaluate(() => document.querySelector('form.appearance-layout').requestSubmit(document.querySelector('button[name=appearance_action][value=publish]')));
                assert.equal((await saved).status(), 200);
                await p.goto(origin + '/owner/store/appearance');
                await ready(p);
                assert.equal(await p.locator('[name=home_layout]').inputValue(), style.home_layout);
                assert.equal(await p.locator('[name=hero_presentation]').inputValue(), style.hero_presentation);
                assert.equal(await p.locator('[name="hero_slides[0][title]"]').inputValue(), text);
                const actual = await c.request.get(origin + '/s/' + fixture.slug);
                assert.equal(actual.status(), 200);
                assert.ok((await actual.text()).includes(text));
                assert.ok((await actual.text()).includes('home-layout-' + style.home_layout));
                console.log('PASS admin edit/save/reload/live appearance', id);
            }
            await c.close();
        }
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
