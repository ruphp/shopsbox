const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const {execFileSync} = require('node:child_process');
const {chromium, firefox} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const assetDir = process.argv[2], jsHash = process.argv[3], cssHash = process.argv[4];
if (!assetDir || !/^[a-f0-9]{64}$/.test(jsHash || '') || !/^[a-f0-9]{64}$/.test(cssHash || '')) throw new Error('Verified ordinary SDK directory and both SHA256 values required');
const assets = {};
for (const [name, hash] of [['lib.js', jsHash], ['lib.css', cssHash]]) {
    assets[name] = fs.readFileSync(path.join(assetDir, name));
    assert.equal(crypto.createHash('sha256').update(assets[name]).digest('hex'), hash);
}
const docker = 'C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml', 'exec', '-T', 'backend'];
const localPhp = args => execFileSync(docker, [...compose, 'php', ...args], {encoding: 'utf8', maxBuffer: 3000000});
const origin = 'https://shopsbox.ru', backend = 'http://127.0.0.1:18102', provider = 'https://sitewidget.ru';
const output = path.resolve(__dirname, '../../var/interactive-launch');
fs.mkdirSync(output, {recursive: true});
const fixturePath = process.env.SITEWIDGET_TEST_TOUR_FIXTURE || path.join(assetDir, 'first-steps.fixture.json');
const [tour] = JSON.parse(fs.readFileSync(fixturePath, 'utf8'));
assert.equal(tour.id, 6);
const stepIds = {details: 24, products: 25, appearance: 26, publication: 27};
assert.deepEqual(tour.data[0].content.map(step => step.id), Object.values(stepIds));
assert.deepEqual(tour.data[0].content.map(step => step.selector), ['details', 'products', 'appearance', 'publication'].map(key => `[data-help="overview.${key}"]`));
(async () => {
    const isFirefox = process.env.SHOPSBOX_BROWSER === 'firefox';
    const browser = await (isFirefox ? firefox : chromium).launch({executablePath: isFirefox ? path.resolve(__dirname, '../../var/firefox-1495-qa/firefox/firefox.exe') : 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true});
    const results = [];
    let debugPage;
    try {
        for (const width of process.argv[5] ? [Number(process.argv[5])] : [1440, 390, 320]) {
            console.log('Checking actual launch forms', width);
            const fixture = JSON.parse(localPhp(['tests/Support/interactive-launch-fixture.php']));
            const context = await browser.newContext({viewport: {width, height: 1000}});
            const errors = [], requests = [], logs = [], hostRequests = [];
            await context.route('**/*', async route => {
                const request = route.request(), url = new URL(request.url());
                if (url.origin === provider) {
                    requests.push(url.toString() + (request.postData() || ''));
                    if (url.pathname === '/static/lib.js') return route.fulfill({contentType: 'application/javascript', body: assets['lib.js']});
                    if (url.pathname === '/static/lib.css') return route.fulfill({contentType: 'text/css', body: assets['lib.css']});
                    if (url.pathname.startsWith('/custom/')) return route.fulfill({contentType: 'text/css', body: ''});
                    let body = [];
                    if (url.pathname === '/api/configuration') body = {domain: ['shopsbox.ru'], modules: ['onboarding'], position: 'right', run: true, theme: 'dark', type_tickets: 0, text_contacts: ''};
                    if (['/api/onboardings', '/api/tooltip'].includes(url.pathname)) body = url.searchParams.get('pathname') === '/owner' ? [tour] : [];
                    if (url.pathname === '/api/onboarding_log') {logs.push(Object.fromEntries(url.searchParams)); body = {ok: true};}
                    return route.fulfill({contentType: 'application/json', headers: {'Access-Control-Allow-Origin': '*'}, body: JSON.stringify(body)});
                }
                if (url.origin === origin) {
                    const originalHeaders = await request.allHeaders();
                    const response = await route.fetch({url: backend + url.pathname + url.search, headers: {...originalHeaders, cookie: originalHeaders.cookie || ''}, maxRedirects: 0});
                    const headers = {...response.headers()};
                    hostRequests.push({method: request.method(), path: url.pathname, cookiePresent: Boolean(originalHeaders.cookie), status: response.status(), location: headers.location || null});
                    fs.writeFileSync(path.join(output, 'host-trace.json'), JSON.stringify(hostRequests, null, 2));
                    if (headers.location?.startsWith(backend)) headers.location = headers.location.replace(backend, origin);
                    if ([302, 303].includes(response.status()) && headers.location) {
                        // A fresh navigation remains intercepted instead of following a redirect to production.
                        const destination = new URL(headers.location, origin);
                        assert.equal(destination.origin, origin);
                        const escaped = destination.toString().replaceAll('&', '&amp;').replaceAll('"', '&quot;');
                        return route.fulfill({status: 200, contentType: 'text/html', body: '<!doctype html><meta http-equiv="refresh" content="0;url=' + escaped + '">'});
                    }
                    return route.fulfill({response, headers});
                }
                if (url.origin === backend) return route.continue();
                return route.abort();
            });
            const page = await context.newPage();
            debugPage = page;
            page.on('pageerror', error => {errors.push({message: error.message, stack: error.stack}); fs.writeFileSync(path.join(output, 'page-errors.json'), JSON.stringify(errors, null, 2));});
            const popup = step => page.locator('[data-sitewidget-onboarding-step="' + stepIds[step] + '"]');
            const state = key => page.locator('[data-onboarding="store-launch"]').getAttribute('data-launch-' + key);
            const noPopup = async () => {
                await page.waitForFunction(() => Boolean(window.SiteWidget?.api));
                await page.waitForTimeout(400);
                assert.equal(await page.locator('[data-sitewidget-onboarding-step]').count(), 0, 'Navigation tour stays in overview, not inside working sections');
            };
            const fill = async (selector, value) => {const field = page.locator(selector); await field.click(); await field.fill(value);};
            await page.goto(backend + '/auth/login');
            const cookie = page.locator('[data-cookie-accept]');
            if (await cookie.isVisible()) await cookie.click();
            await page.locator('[name=email]').fill(fixture.a.email);
            await page.locator('[name=password]').fill('Workflow-local-2026!');
            await page.getByRole('button', {name: 'Войти', exact: true}).click();
            await page.waitForURL(backend + '/owner');
            await context.addCookies((await context.cookies(backend)).map(value => ({...value, domain: 'shopsbox.ru', secure: true})));
            await page.goto(origin + '/owner');
            if (await cookie.isVisible()) await cookie.click();
            await popup('details').waitFor({state: 'visible'});
            assert.equal(await page.locator('[data-help="overview.products"] .launch-step-title span').evaluate(node => getComputedStyle(node).color), 'rgb(180, 35, 24)', 'Unfinished status is clearly red');
            assert.equal(await page.getByText('Далее', {exact: true}).count(), 0);
            await page.locator('[data-help="overview.details"]').getByRole('link', {name: 'Заполнить данные', exact: true}).click();
            await page.waitForURL(origin + '/owner/store/settings');
            await noPopup();
            await fill('#store-description', 'LOCAL_OWNER_DESCRIPTION_NOT_FOR_WIDGET');
            await fill('#store-email', 'local-owner-only@example.test');
            await fill('#store-phone', '+70000000000');
            assert.equal(await state('details'), 'pending', 'Input alone cannot complete a step');
            await page.getByRole('button', {name: 'Сохранить', exact: true}).click();
            await page.waitForURL(origin + '/owner');
            await popup('products').waitFor({state: 'visible'});
            assert.equal(await state('details'), 'done');
            console.log('PASS saved details', width);
            await page.locator('[data-help="overview.products"]').getByRole('link', {name: 'Перейти к товарам', exact: true}).click();
            await page.waitForURL(origin + '/owner/products');
            await noPopup();
            await page.goBack({waitUntil: 'domcontentloaded'});
            await popup('products').waitFor({state: 'visible'});
            await popup('products').locator('button').first().click();
            await page.reload();
            await popup('products').waitFor({state: 'visible'});
            await popup('products').getByRole('button', {name: `Не проходить тур - ${tour.title}`, exact: true}).click();
            await page.reload();
            await page.waitForFunction(() => Boolean(window.SiteWidget?.api));
            await page.waitForTimeout(500);
            assert.equal(await page.locator('[data-sitewidget-onboarding-step]').count(), 0);
            assert.equal(await state('products'), 'pending');
            await page.evaluate(() => window.SiteWidget.api.getTooltipById(6));
            await popup('products').waitFor({state: 'visible'});
            await page.locator('[data-help="overview.products"]').getByRole('link', {name: 'Перейти к товарам', exact: true}).click();
            await page.waitForURL(origin + '/owner/products');
            await noPopup();
            await page.locator('[data-help="products.create"]').click();
            await page.waitForURL(origin + '/owner/products/new');
            await noPopup();
            await page.locator('#product-name').click();
            await page.goBack({waitUntil: 'domcontentloaded'});
            await noPopup();
            await page.goBack({waitUntil: 'domcontentloaded'});
            await popup('products').waitFor({state: 'visible'});
            assert.equal(await state('products'), 'pending');
            await page.locator('[data-help="overview.products"]').getByRole('link', {name: 'Перейти к товарам', exact: true}).click();
            await page.waitForURL(origin + '/owner/products');
            await page.locator('[data-help="products.create"]').click();
            await page.waitForURL(origin + '/owner/products/new');
            await noPopup();
            await fill('#product-name', 'LOCAL_PRODUCT_NOT_FOR_WIDGET');
            await fill('#product-slug', 'local-product');
            await fill('#product-price', '1000');
            assert.equal(await state('products'), 'pending');
            await page.getByRole('button', {name: 'Создать товар', exact: true}).click();
            await page.waitForURL(url => /^\/owner\/products\/[a-f0-9-]+$/.test(url.pathname));
            assert.equal(await state('products'), 'pending', 'Saved draft product does not complete publication readiness');
            const createdProductUrl = page.url();
            await page.goto(origin + '/owner/store/publication');
            assert.equal(await page.getByRole('button', {name: 'Отправить на публикацию', exact: true}).isDisabled(), true);
            const draftToken = await page.locator('form[action="/owner/store/publication"] input[name=_token]').inputValue();
            const blocked = await context.request.post(backend + '/owner/store/publication', {
                headers: {cookie: (await context.cookies(origin)).map(cookie => cookie.name + '=' + cookie.value).join('; ')},
                form: {_token: draftToken, owner_name: 'Local owner', publication_email: 'owner@example.test', publication_phone: '+70000000000', public_subdomain: fixture.a.slug, terms: '1'},
            });
            assert.equal(blocked.status(), 422, 'Server rejects submission with only a draft product');
            await page.goto(createdProductUrl);
            await page.getByRole('button', {name: 'Опубликовать', exact: true}).click();
            await page.waitForURL(url => /^\/owner\/products\/[a-f0-9-]+$/.test(url.pathname) && url.searchParams.get('notice') === 'status');
            assert.equal(await state('products'), 'done', 'Only a published active product completes this step');
            console.log('PASS saved product', width);
            await page.goto(origin + '/owner');
            await popup('appearance').waitFor({state: 'visible'});
            const appearancePopup = await popup('appearance').boundingBox();
            const appearanceTarget = await page.locator('[data-help="overview.appearance"]').boundingBox();
            assert.ok(appearancePopup && appearanceTarget);
            assert.ok(appearancePopup.y >= 0 && appearancePopup.y + appearancePopup.height <= 1000, 'Full appearance card fits the viewport');
            assert.ok(appearancePopup.y + appearancePopup.height <= appearanceTarget.y || appearancePopup.y >= appearanceTarget.y + appearanceTarget.height || appearancePopup.x + appearancePopup.width <= appearanceTarget.x || appearancePopup.x >= appearanceTarget.x + appearanceTarget.width, 'Appearance card does not cover its action target');
            await page.locator('[data-help="overview.appearance"]').getByRole('link', {name: 'Настроить вид', exact: true}).click();
            await page.waitForURL(origin + '/owner/store/appearance');
            await noPopup();
            await page.getByRole('button', {name: 'Опубликовать', exact: true}).click();
            await page.waitForURL(origin + '/owner/store/appearance?published=1');
            assert.equal(await state('appearance'), 'done');
            console.log('PASS published appearance', width);
            await page.goto(origin + '/owner');
            await popup('publication').waitFor({state: 'visible'});
            await page.locator('[data-help="overview.publication"]').getByRole('link', {name: 'Настроить публикацию', exact: true}).click();
            await page.waitForURL(origin + '/owner/store/publication');
            await noPopup();
            await fill('#owner-name', 'Local QA owner');
            await fill('#publication-email', 'local-owner-only@example.test');
            await fill('#publication-phone', '+70000000000');
            await page.locator('[name=terms]').check();
            const publicationToken = await page.locator('form[action="/owner/store/publication"] input[name=_token]').inputValue();
            await page.getByRole('button', {name: 'Отправить на публикацию', exact: true}).click();
            await page.getByRole('heading', {name: 'Заявка отправлена на проверку', exact: true}).waitFor();
            assert.equal(await page.locator('[data-publication-support-activation]').count(), 1, 'Successful submission gets one server-issued activation');
            assert.equal(await page.locator('form[action="/owner/store/publication"]').count(), 0);
            const duplicate = await context.request.post(backend + '/owner/store/publication', {
                headers: {cookie: (await context.cookies(origin)).map(cookie => cookie.name + '=' + cookie.value).join('; ')},
                form: {_token: publicationToken, owner_name: 'Unexpected replacement', publication_email: 'replace@example.test', publication_phone: '+70000000001', public_subdomain: 'replace-' + width, terms: '1'},
            });
            assert.equal(duplicate.status(), 409, 'Stale form must not replace the pending request');
            assert.equal(await state('publication'), 'done');
            await noPopup();
            await page.reload();
            assert.equal(await page.locator('[data-publication-support-activation]').count(), 0, 'Reload cannot replay the support activation');
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Pending form must fit the viewport');
            await page.screenshot({path: path.join(output, 'publication-pending-' + width + '.png'), fullPage: true});
            await page.goto(origin + '/owner');
            await page.waitForFunction(() => Boolean(window.SiteWidget?.api));
            await page.waitForTimeout(500);
            assert.equal(await page.locator('[data-sitewidget-onboarding-step]').count(), 0);
            assert.equal(logs.filter(row => row.is_end === '1').length, 1, 'Submitting the request completes the owner action, not actual publication');
            await page.getByText('4 из 4', {exact: true}).waitFor();
            await page.getByText('Заявка у модератора. Дождитесь решения, повторная отправка не нужна.', {exact: true}).waitFor();
            assert.equal(await page.locator('[data-help="overview.publication"] .launch-step-title span').evaluate(node => getComputedStyle(node).color), 'rgb(128, 84, 0)', 'Awaiting moderation is not a red failure');
            console.log('PASS pending publication', width);
            await page.screenshot({path: path.join(output, 'interactive-real-forms-' + width + '.png')});
            localPhp(['tests/Support/interactive-launch-approve.php', fixture.a.store]);
            await page.goto(origin + '/owner');
            await page.waitForFunction(() => Boolean(window.SiteWidget?.api));
            await page.waitForTimeout(500);
            assert.equal(await state('publication'), 'done');
            assert.equal(await page.locator('[data-sitewidget-onboarding-step]').count(), 0);
            assert.equal(logs.filter(row => row.is_end === '1').length, 1, 'Actual published state completes the tour once');
            await page.reload();
            await page.waitForFunction(() => Boolean(window.SiteWidget?.api));
            await page.waitForTimeout(500);
            assert.equal(logs.filter(row => row.is_end === '1').length, 1, 'Reload must not duplicate completion');
            assert.equal(await page.locator('[data-onboarding="store-launch"]').count(), 1);
            localPhp(['tests/Support/interactive-launch-approve.php', fixture.a.store, 'reject']);
            await page.goto(origin + '/owner');
            await popup('publication').waitFor({state: 'visible'});
            assert.equal(await state('publication'), 'pending', 'Rejection requires a corrected submission');
            await page.locator('[data-help="overview.publication"]').getByRole('link', {name: 'Настроить публикацию', exact: true}).click();
            await page.waitForURL(origin + '/owner/store/publication');
            await page.locator('form[action="/owner/store/publication"]').waitFor({state: 'visible'});
            await page.getByText('Причина решения модерации: Уточните данные заявки', {exact: true}).waitFor();
            assert.ok(requests.every(value => !value.includes('LOCAL_OWNER_DESCRIPTION_NOT_FOR_WIDGET') && !value.includes('LOCAL_PRODUCT_NOT_FOR_WIDGET') && !value.includes('local-owner-only@example.test')), 'Form values must not be sent to the widget');
            assert.deepEqual(errors, []);
            results.push({width, actualForms: ['settings', 'product', 'appearance', 'publication'], submittedActionCompleted: true, duplicateSubmissionBlocked: true, localModerationDoesNotDuplicateCompletion: true, formValuesNotSent: true, errors});
            await context.unrouteAll({behavior: 'wait'});
            await context.close();
        }
        fs.writeFileSync(path.join(output, 'real-forms-result.json'), JSON.stringify({results, jsHash, cssHash, source: 'Real isolated local backend forms and verified standard SDK with API fixture; no production writes'}, null, 2));
        console.log('PASS actual interactive launch forms at ' + results.map(result => result.width).join('/') + '; no production writes');
    } catch (error) {
        if (debugPage && !debugPage.isClosed()) {
            await debugPage.screenshot({path: path.join(output, 'real-forms-failure.png')});
            fs.writeFileSync(path.join(output, 'real-forms-failure-url.txt'), debugPage.url());
        }
        throw error;
    } finally {await browser.close();}
})().catch(error => {console.error(error); process.exitCode = 1;});
