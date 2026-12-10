const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.argv[2] || process.env.SHOPSBOX_HEADER_QA_ORIGIN || 'http://127.0.0.1:18103';
if (!['http://127.0.0.1:18103', 'https://shopsbox.ru'].includes(origin)) throw Error('Unsupported QA origin');
const output = path.resolve(__dirname, '../../var/header-style-matrix');
fs.mkdirSync(output, { recursive: true });

(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext(), page = await context.newPage(), errors = [];
        await context.route('**/*', route => new URL(route.request().url()).origin === origin && route.request().method() === 'GET' ? route.continue() : route.abort());
        page.on('pageerror', error => errors.push(error.message));
        for (const theme of ['flowers', 'gifts', 'cosmetics']) {
            const styles = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../resources/storefront-kits', theme, 'styles.json'), 'utf8')).styles;
            for (const style of Object.keys(styles)) {
                for (const width of [1440, 320]) {
                    await page.setViewportSize({ width, height: 900 });
                    const response = await page.goto(origin + '/templates/demo/' + theme + '--' + style, { waitUntil: 'networkidle' });
                    assert.equal(response.status(), 200);
                    await page.waitForFunction(() => [...document.querySelectorAll('.storefront-header img')].every(image => image.complete && image.naturalWidth > 0));
                    assert.equal(await page.locator('.storefront-menu .chrome-phone').count(), 0);
                    assert.equal(await page.locator('.chrome-header-contacts .chrome-phone').count(), 1);
                    assert.equal(await page.locator('.chrome-header-contacts a[href^="tel:"]').count(), 0, 'demo telephone is not actionable');
                    assert.ok(await page.locator('.chrome-header-contacts .chrome-phone').isVisible());
                    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                    const overlap = await page.locator('.storefront-header-row').evaluate(row => {
                        const nodes = [...row.querySelectorAll(':scope > [data-header-module],:scope > [data-responsive-menu-toggle]')].filter(node => node.getClientRects().length);
                        const boxes = nodes.map(node => ({ name: node.dataset.headerModule || 'toggle', box: node.getBoundingClientRect() }));
                        const failures = [];
                        for (let i = 0; i < boxes.length; i++) {
                            const a = boxes[i];
                            if (a.box.left < -1 || a.box.right > innerWidth + 1) failures.push('outside: ' + a.name);
                            for (const b of boxes.slice(i + 1)) {
                                const x = Math.min(a.box.right, b.box.right) - Math.max(a.box.left, b.box.left);
                                const y = Math.min(a.box.bottom, b.box.bottom) - Math.max(a.box.top, b.box.top);
                                if (x > 1 && y > 1) failures.push(a.name + '/' + b.name);
                            }
                        }
                        return failures;
                    });
                    assert.deepEqual(overlap, [], theme + '/' + style + '/' + width);
                    const buyer = page.locator('[data-buyer-header]');
                    await buyer.locator('summary').click();
                    await page.waitForFunction(() => { const box=document.querySelector('.buyer-header-menu').getBoundingClientRect();return box.left>=15&&box.right<=innerWidth-15; });
                    assert.equal(await buyer.locator('[data-buyer-caption]').textContent(), 'Войти');
                    await page.keyboard.press('Escape');
                    assert.equal(await buyer.getAttribute('open'), null);
                    const examples = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../resources/storefront-kits', theme, 'kit.json'), 'utf8')).pages;
                    if (width === 1440) for (const example of examples) {
                        const link = page.locator('.storefront-footer a[href$="/pages/' + example.slug + '"]');
                        assert.ok(await link.count());
                        const response = await context.request.get(new URL(await link.first().getAttribute('href'), origin).href);
                        assert.equal(response.status(), 200);
                        assert.ok((await response.text()).includes(example.title));
                    }
                    if (width === 320) {
                        await page.locator('[data-responsive-menu-toggle]').click();
                        await page.locator('.chrome-menu-close').waitFor({ state: 'visible' });
                        await page.keyboard.press('Escape');
                        assert.equal(await page.locator('[data-responsive-menu-toggle]').getAttribute('aria-expanded'), 'false');
                    }
                    await page.screenshot({ path: path.join(output, theme + '-' + style + '-' + width + '.png') });
                }
            }
            console.log('PASS ' + theme + ': all five styles at 1440/320, separate contacts, loaded icons, no header overlap and mobile menu');
        }
        assert.deepEqual(errors, []);
        await context.close();
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
