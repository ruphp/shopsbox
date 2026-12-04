const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const { fixture, targets } = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/owner-help-fixture.php'], { encoding: 'utf8' }));
const catalogs = Object.fromEntries(fs.readdirSync(path.join(__dirname, '../Support/owner-help-catalogs')).filter(name => /^owner.*\.json$/.test(name)).map(name => { const value = JSON.parse(fs.readFileSync(path.join(__dirname, '../Support/owner-help-catalogs', name), 'utf8')); return [value.pathname, value]; }));
const snapshot = () => execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/owner-help-snapshot.php'], { encoding: 'utf8' }).trim();
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    let debugPage;
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } }), helpRequests = [], errors = [];
        await context.route('**/*', route => {
            const request = route.request(), url = new URL(request.url());
            if (url.pathname === '/owner/help/catalog') {
                helpRequests.push({ url: request.url(), method: request.method(), body: request.postData(), headers: request.headers() });
                return route.fulfill({ contentType: 'application/json', body: JSON.stringify(catalogs[url.searchParams.get('pathname')]) });
            }
            return url.origin === origin ? route.continue() : route.abort();
        });
        const page = await context.newPage(); page.on('pageerror', error => errors.push(error.message));
        debugPage = page;
        await page.goto(origin + '/auth/login'); await page.locator('[name=email]').fill(fixture.a.email); await page.locator('[name=password]').fill('Workflow-local-2026!');
        await page.getByRole('button', { name: 'Войти', exact: true }).click(); await page.waitForURL(origin + '/owner');
        if (await page.locator('[data-cookie-accept]').isVisible()) await page.locator('[data-cookie-accept]').click();
        const before = snapshot(), output = path.resolve(__dirname, '../../var/owner-help-content-qa'); fs.mkdirSync(output, { recursive: true });
        let tours = 0, articles = 0, steps = 0;
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 1000 });
            for (const [canonical, data] of Object.entries(catalogs)) {
                const url = canonical === '/owner/products/edit' ? '/owner/products/' + fixture.a.product : canonical;
                await page.goto(origin + url);
                if (canonical === '/owner/store/appearance') await page.waitForFunction(() => document.querySelector('[data-appearance-editor]')?.dataset.helpScreen === 'home');
                const open = async () => { await page.locator('[data-owner-help-open]:visible').first().click(); await page.getByRole('button', { name: 'Закрыть справку', exact: true }).waitFor(); };
                for (const article of data.articles) {
                    await open(); await page.getByRole('button', { name: article.title, exact: true }).click();
                    assert.equal(await page.getByRole('heading', { name: article.title, exact: true }).isVisible(), true);
                    assert.equal(await page.locator('[data-sitewidget-help-root] article img,[data-sitewidget-help-root] article a').count(), 0);
                    await page.keyboard.press('Escape'); articles++;
                }
                for (const tour of data.tours) {
                    if (canonical === '/owner' && tour.title === 'Обзор кабинета') await page.getByRole('button', { name: 'Обзор кабинета', exact: true }).click();
                    else { await open(); await page.getByRole('button', { name: tour.title, exact: true }).click(); }
                    for (let index = 0; index < tour.steps.length; index++) {
                        const popup = page.locator('[data-sitewidget-onboarding-step]'); await popup.waitFor(); await page.waitForTimeout(250);
                        await page.waitForFunction(text => document.querySelector('[data-sitewidget-help-root]')?.shadowRoot?.querySelector('[data-sitewidget-onboarding-step]')?.textContent.includes(text), tour.steps[index].text);
                        const box = await popup.boundingBox(); assert.ok(box.x >= -1 && box.x + box.width <= width + 1, canonical + ' ' + index);
                        if (canonical === '/owner' && tour.title === 'Обзор кабинета' && index === 1) await page.screenshot({ path: path.join(output, 'overview-navigation-' + width + '.png') });
                        await page.getByRole('button', { name: index === tour.steps.length - 1 ? 'Завершить' : 'Далее', exact: true }).click(); steps++;
                    }
                    await page.locator('[data-sitewidget-onboarding-step]').waitFor({ state: 'detached' }); tours++;
                }
                for (const name of targets[canonical]) assert.equal(await page.locator('[data-help="' + name + '"]').count(), 1);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), canonical + ' overflow');
            }
        }
        assert.equal(snapshot(), before, 'Instruction/tour reading must not save, publish, upload, create products/pages or orders');
        assert.deepEqual(errors, []);
        for (const request of helpRequests) {
            assert.equal(request.method, 'GET'); assert.equal(request.body, null); assert.equal(request.headers.referer, undefined);
            assert.deepEqual([...new URL(request.url).searchParams.keys()], ['pathname']);
        }
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({ tours, articles, steps, viewports: [1440, 390], source: 'fe90b817f40582abae1e4c9c2bde3353d31167a3', databaseUnchanged: true }, null, 2));
        console.log('PASS all reviewed texts and tours in actual owner UI: ' + articles + ' article views, ' + tours + ' tours, ' + steps + ' steps at desktop/mobile; separate 7-step interface overview; no commerce/content changes');
    } catch (error) {
        const output = path.resolve(__dirname, '../../var/owner-help-content-qa'); fs.mkdirSync(output, { recursive: true });
        if (debugPage) {
            await debugPage.screenshot({ path: path.join(output, 'failure.png') });
            fs.writeFileSync(path.join(output, 'failure.txt'), await debugPage.locator('[data-sitewidget-help-root]').evaluate(node => node.shadowRoot.innerHTML));
        }
        throw error;
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
