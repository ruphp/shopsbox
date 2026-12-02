const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18090';
const production = origin === 'https://shopsbox.ru';
const forbidden = /10 дней|на 10 дней|Начать пробный период|В остальных случаях возврат не предусмотрен|Возврат средств при блокировке не производится/;
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const c = await browser.newContext();
        await c.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const page = await c.newPage();
        for (const route of ['/payments', '/terms', '/pricing', '/pricing/free', '/pricing/start', '/pricing/business', '/pricing/start/checkout', '/pricing/business/checkout', '/privacy', '/cookies']) {
            assert.equal((await page.goto(origin + route)).status(), 200, route);
            const text = await page.locator('main').innerText();
            assert.ok(!forbidden.test(text), 'Outdated conditions: ' + route);
            if (['/payments', '/terms', '/pricing', '/pricing/free'].includes(route)) assert.ok(text.includes('без ограничения срока'), route);
            if (route === '/payments') {
                assert.ok(text.includes('Возврат не ограничивается'));
                assert.ok(text.includes('расчет и обоснование'));
                assert.ok(text.includes('независимых продавцов'));
            }
            if (route === '/pricing/business') assert.ok(text.includes('от 990'));
        }
        assert.equal((await c.request.get(origin + '/service', { maxRedirects: 0 })).status(), 302);
        if (!production) {
            const fixture = JSON.parse(execFileSync('docker', ['compose', '-p', 'shopsbox-legal-verify', '-f', 'backend/var/legal-preview.compose.yaml', 'exec', '-T', 'backend', 'php', 'tests/Support/checkout-fixture.php'], { encoding: 'utf8' }));
            await page.goto(origin + '/auth/login');
            const accept = page.locator('[data-cookie-accept]');
            if (await accept.isVisible()) await accept.click();
            await page.locator('[name=email]').fill(fixture.a.email);
            await page.locator('[name=password]').fill('Workflow-local-2026!');
            await page.getByRole('button', { name: 'Войти', exact: true }).click();
            await page.waitForURL(origin + '/owner');
            for (const route of ['/service', '/service/terms', '/service/details']) {
                const response = await page.goto(origin + route);
                assert.equal(response.status(), 200);
                assert.ok(response.headers()['cache-control'].includes('no-store'));
                assert.ok(!forbidden.test(await page.locator('main').innerText()));
            }
            const output = path.resolve(__dirname, '../../var/free-terms-qa');
            fs.mkdirSync(output, { recursive: true });
            for (const width of [320, 390, 1440]) {
                await page.setViewportSize({ width, height: 900 });
                for (const route of ['/payments', '/pricing/free']) {
                    await page.goto(origin + route);
                    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Horizontal overflow: ' + width + route);
                    await page.screenshot({ path: path.join(output, width + route.replaceAll('/', '-') + '.png'), fullPage: true });
                }
            }
        }
        console.log('PASS public policy/tariff consistency, refund rights and business starting price; closed service access' + (production ? ' on production.' : ', authenticated private copy and responsive 320/390/1440 screenshots.'));
    } finally { await browser.close(); }
}
run().catch(e => { console.error(e); process.exitCode = 1; });
