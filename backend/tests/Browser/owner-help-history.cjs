const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const tree = path.resolve(__dirname, '../../..');
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const { fixture } = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/owner-help-fixture.php'], { encoding: 'utf8' }));
const catalog = JSON.parse(fs.readFileSync(path.join(__dirname, '../Support/owner-help-catalogs/owner.json'), 'utf8'));
const hash = value => crypto.createHash('sha256').update(JSON.stringify(value)).digest('hex');
const revision = tour => hash(tour.steps.map(({ id, selector, position }) => ({ id, selector, position })));
const output = path.join(tree, 'backend/var/owner-help-history-qa');
fs.mkdirSync(output, { recursive: true });
const states = new Map(), receipts = new Map(), requests = [], events = [];
let actor = 'a'.repeat(64), failComplete = false, failArticle = false, failRead = false, delayRead = 0;
const state = () => {
    if (!states.has(actor)) states.set(actor, { version: 2, pathname: '/owner', contextKey: actor,
        tours: catalog.tours.map(tour => ({ id: tour.id, revision: revision(tour), stepId: null, completed: false, stateVersion: 0, updatedAt: null })),
        articles: catalog.articles.map(article => ({ id: article.id, lastViewedAt: null })) });
    return states.get(actor);
};
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    const errors = [];
    async function session(width) {
        const context = await browser.newContext({ viewport: { width, height: 1000 } });
        await context.route('**/*', async route => {
            const request = route.request(), url = new URL(request.url());
            if (url.pathname.startsWith('/owner/help/')) {
                requests.push({ url: request.url(), method: request.method(), headers: request.headers(), body: request.postData() });
                const respond = async (status, data) => { try { await route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(data) }); } catch {} };
                if (url.pathname === '/owner/help/catalog') return respond(200, catalog);
                if (url.pathname === '/owner/help/progress') {
                    const body = structuredClone(state());
                    if (delayRead) await new Promise(resolve => setTimeout(resolve, delayRead));
                    return respond(failRead ? 503 : 200, failRead ? {} : body);
                }
                assert.equal(url.pathname, '/owner/help/events');
                const event = request.postDataJSON(); events.push(event);
                assert.equal(request.method(), 'POST');
                assert.ok(request.headers()['x-csrf-token']);
                assert.deepEqual(Object.keys(event).sort(), ['version', 'pathname', 'eventId', 'event', 'objectId', 'stepId', 'revision', 'expectedStateVersion'].sort());
                assert.equal(event.version, 2); assert.equal(event.pathname, '/owner');
                if (request.headers()['x-shopsbox-help-context'] !== actor) return respond(409, { code: 'context_changed' });
                if ((failComplete && event.event === 'tour_completed') || (failArticle && event.event === 'article_opened')) return respond(503, {});
                const key = actor + event.eventId;
                if (receipts.has(key)) { assert.deepEqual(receipts.get(key).event, event); return respond(200, receipts.get(key).response); }
                const snapshot = state();
                if (event.event === 'article_opened') {
                    assert.equal(event.stepId, null); assert.equal(event.revision, null); assert.equal(event.expectedStateVersion, null);
                    snapshot.articles.find(article => article.id === event.objectId).lastViewedAt = '2026-12-04T16:00:00Z';
                } else {
                    const tour = catalog.tours.find(tour => tour.id === event.objectId), progress = snapshot.tours.find(row => row.id === tour.id);
                    assert.equal(event.revision, revision(tour)); assert.ok(tour.steps.some(step => step.id === event.stepId));
                    if (event.expectedStateVersion !== progress.stateVersion) return respond(409, { code: 'state_conflict' });
                    progress.stateVersion++; progress.updatedAt = '2026-12-04T16:00:00Z';
                    if (event.event !== 'tour_started') progress.stepId = event.stepId;
                    if (event.event === 'tour_restarted') progress.completed = false;
                    if (event.event === 'tour_completed') { assert.equal(event.stepId, tour.steps.at(-1).id); progress.completed = true; }
                }
                const response = structuredClone({ version: 2, eventId: event.eventId, progress: snapshot });
                receipts.set(key, { event, response }); return respond(200, response);
            }
            return url.origin === origin ? route.continue() : route.abort();
        });
        const page = await context.newPage(); page.on('pageerror', error => errors.push(error.message));
        await page.goto(origin + '/auth/login'); await page.locator('[name=email]').fill(fixture.a.email);
        await page.locator('[name=password]').fill('Workflow-local-2026!'); await page.getByRole('button', { name: 'Войти', exact: true }).click();
        await page.waitForURL(origin + '/owner');
        if (await page.locator('[data-cookie-accept]').isVisible()) await page.locator('[data-cookie-accept]').click();
        assert.equal(await page.locator('[data-owner-help-config]').getAttribute('data-help-history'), 'account');
        assert.equal(await page.evaluate(() => window.SiteWidgetHelp.capabilities.accountHistory), true);
        return { page, context };
    }
    const step = page => page.locator('[data-sitewidget-onboarding-step]');
    const intro = page => page.getByRole('button', { name: 'Обзор кабинета', exact: true });
    const open = async page => { await page.locator('[data-owner-help-open]:visible').first().click(); await page.getByRole('button', { name: 'Закрыть справку', exact: true }).waitFor(); };
    try {
        let { page, context } = await session(1440);
        assert.equal(requests.length, 0, 'No automatic catalog/history requests');
        await page.evaluate(() => localStorage.setItem('sitewidget:help-progress:v1:14:2', '{"step":999,"completed":true}'));
        await page.goto(origin + '/owner?private=SECRET-QUERY#SECRET-HASH');
        await intro(page).click(); await step(page).waitFor();
        assert.ok((await step(page).textContent()).includes('ничего создавать или сохранять не нужно'));
        await page.getByRole('button', { name: 'Далее', exact: true }).click();
        await page.waitForFunction(() => document.querySelector('[data-sitewidget-help-root]')?.shadowRoot.textContent.includes('В группе «Продажи»'));
        await page.getByRole('button', { name: 'Закрыть тур', exact: true }).click();
        assert.equal(state().tours[0].completed, false);
        const savedStep = state().tours[0].stepId; assert.equal(savedStep, catalog.tours[0].steps[1].id);
        await context.close();
        // A fresh browser has no local progress, but resumes the server snapshot.
        ({ page, context } = await session(390));
        await open(page); await page.getByRole('button', { name: 'Обзор кабинета - Продолжить', exact: true }).waitFor();
        await page.keyboard.press('Escape'); await intro(page).click(); await step(page).waitFor();
        assert.ok((await step(page).textContent()).includes('В группе «Продажи»'));
        for (let index = 1; index < catalog.tours[0].steps.length - 1; index++) await page.getByRole('button', { name: 'Далее', exact: true }).click();
        failComplete = true; await page.getByRole('button', { name: 'Завершить', exact: true }).click();
        await page.getByText('Историю сохранить не удалось. Завершение не подтверждено.', { exact: true }).waitFor();
        assert.equal(state().tours[0].completed, false);
        await page.waitForTimeout(300); await page.screenshot({ path: path.join(output, 'completion-retry-mobile.png') });
        const failed = events.filter(event => event.event === 'tour_completed').at(-1); failComplete = false;
        await page.getByRole('button', { name: 'Повторить сохранение', exact: true }).click(); await step(page).waitFor({ state: 'detached' });
        assert.equal(events.filter(event => event.event === 'tour_completed').at(-1).eventId, failed.eventId);
        assert.equal(state().tours[0].completed, true);
        const count = events.length; await intro(page).click();
        await page.getByText('Этот тур уже пройден. Выберите «Пройти снова» в справке.', { exact: true }).waitFor();
        assert.equal(events.length, count, 'Direct overview never silently resets completed history');
        await page.getByRole('button', { name: 'Обзор кабинета - Пройти снова', exact: true }).click(); await step(page).waitFor();
        assert.equal(state().tours[0].completed, false); await page.keyboard.press('Escape');
        await open(page); failArticle = true;
        await page.getByRole('button', { name: catalog.articles[0].title, exact: true }).click();
        await page.getByText('Бесплатный тариф не ограничен сроком.', { exact: false }).waitFor();
        await page.getByText('Не удалось сохранить открытие статьи.', { exact: true }).waitFor();
        assert.equal(state().articles[0].lastViewedAt, null); failArticle = false;
        await page.keyboard.press('Escape'); await open(page); await page.getByRole('button', { name: catalog.articles[0].title, exact: true }).click();
        await page.waitForTimeout(100); assert.equal(state().articles[0].lastViewedAt, '2026-12-04T16:00:00Z');
        await page.keyboard.press('Escape'); await intro(page).click(); await step(page).waitFor();
        actor = 'b'.repeat(64); await page.getByRole('button', { name: 'Далее', exact: true }).click();
        await page.getByText('Учётная запись или магазин изменились. Обновите страницу.', { exact: true }).waitFor();
        assert.equal(await step(page).count(), 0); assert.equal(state().tours[0].stateVersion, 0);
        await page.reload(); failRead = true; await intro(page).click();
        assert.equal(await step(page).count(), 0, 'No browser fallback when account history fails');
        failRead = false; await page.reload(); delayRead = 400;
        const pending = page.waitForRequest(request => request.url().includes('/owner/help/progress'));
        await intro(page).click(); await pending;
        await page.locator('[data-help="overview.details"] a').click(); await page.waitForURL(origin + '/owner/store/settings');
        await page.waitForTimeout(500); assert.equal(await page.locator('[data-sitewidget-help-root]').count(), 0, 'Canceled direct intro never reopens help');
        delayRead = 0; await page.goto(origin + '/owner'); await open(page);
        assert.equal(await page.getByRole('button', { name: 'Обзор кабинета - Продолжить', exact: true }).count(), 0);
        await page.keyboard.press('Escape');
        // Cached legacy SDK must fail closed rather than silently recording anonymous progress.
        await page.reload();
        await page.evaluate(() => { window.SiteWidgetHelp = { create() { throw new Error('Legacy must not run'); }, capabilities: {} }; });
        const before = requests.length; await intro(page).click();
        await page.locator('[data-owner-help-notice]:visible').waitFor(); assert.equal(requests.length, before);
        for (const request of requests) {
            assert.equal(new URL(request.url).origin, origin); assert.equal(request.headers.referer, undefined);
            assert.ok(!JSON.stringify({ url: request.url, body: request.body }).includes('SECRET-'));
            assert.ok(!JSON.stringify({ url: request.url, body: request.body }).includes(fixture.a.email));
            if (request.method === 'GET') assert.deepEqual([...new URL(request.url).searchParams.keys()], ['pathname']);
        }
        assert.deepEqual(errors, []);
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({ passed: true, events: events.length, requests: requests.length, widths: [390, 1440], mode: 'account fixture, real owner UI' }, null, 2));
        console.log('PASS real owner account help: server resume in new browser, completion ACK/retry/idempotency, explicit restart, article receipt failure/readability, cross-tab context guard, canceled direct overview, legacy capability fail-closed and no identity/form/URL leakage');
        await context.close();
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
