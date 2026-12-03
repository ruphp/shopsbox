const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/appearance-preview-fixture.php'], { encoding: 'utf8' }));
const count = () => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', "SELECT count(*) FROM media_files WHERE store_id='" + fixture.a.store + "'"], { encoding: 'utf8' }).trim();
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } }); await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const p = await context.newPage(), errors = []; p.on('pageerror', error => errors.push(error.message)); await p.goto(origin + '/auth/login'); if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
        await p.locator('[name=email]').fill(fixture.a.email); await p.locator('[name=password]').fill('Workflow-local-2026!'); await p.getByRole('button', { name: 'Войти', exact: true }).click(); await p.waitForURL(origin + '/owner'); await p.goto(origin + '/owner/media');
        const filters = p.getByRole('navigation', { name: 'Фильтр медиатеки' }), storage = await p.locator('.media-library-stats > div').last().innerText(), before = count();
        assert.equal(await filters.locator('a').count(), 6); assert.equal(await p.locator('.system-media-library').count(), 0); assert.equal(await p.locator('.media-file-card').count(), 1);
        const output = path.resolve(__dirname, '../../var/media-library-tabs-qa'); fs.mkdirSync(output, { recursive: true });
        for (const [label, kind] of [['Готовые иконки', 'icon'], ['Готовые аватары', 'avatar']]) {
            await filters.getByRole('link', { name: label, exact: true }).click(); assert.equal(await filters.locator('[aria-current=page]').textContent(), label);
            assert.equal(await p.locator('.system-media-card').count(), 10); assert.equal(await p.locator('.system-media-card.is-' + kind).count(), 10); assert.equal(await p.locator('.media-file-card').count(), 0); assert.equal(await p.locator('.media-upload').count(), 0);
            assert.equal(await p.locator('.system-media-selected form').count(), 0); assert.equal(await p.locator('.media-library-stats > div').last().innerText(), storage); assert.equal(await p.locator('.media-library-stats > div').nth(1).locator('dd').innerText(), '0.00 МБ');
            await p.locator('.system-media-card').last().scrollIntoViewIfNeeded(); await p.waitForFunction(() => [...document.querySelectorAll('.system-media-card img')].every(image => image.complete && image.naturalWidth > 0));
            for (const width of [1440, 1078, 390, 320]) {
                await p.setViewportSize({ width, height: 1000 }); await filters.scrollIntoViewIfNeeded(); assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                assert.ok(await filters.locator('a').evaluateAll(nodes => nodes.every(node => node.scrollWidth <= node.clientWidth))); await p.screenshot({ path: path.join(output, kind + '-' + width + '.png'), fullPage: true });
            }
        }
        await filters.getByRole('link', { name: 'Все', exact: true }).click(); assert.equal(await p.locator('.media-file-card').count(), 1); assert.equal(count(), before, 'ready assets never create store uploads or consume storage');
        const plainContext = await browser.newContext({ javaScriptEnabled: false, storageState: await context.storageState() }); await plainContext.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort()); const plain = await plainContext.newPage();
        await plain.goto(origin + '/owner/media?type=icons'); await plain.getByRole('navigation', { name: 'Фильтр медиатеки' }).getByRole('link', { name: 'Готовые аватары', exact: true }).click(); await plain.waitForURL('**/owner/media?type=avatars'); assert.equal(await plain.locator('.system-media-card.is-avatar').count(), 10); await plainContext.close();
        assert.deepEqual(errors, []); console.log('PASS ready icon/avatar tabs, ten real assets each, own-file separation, active navigation, unchanged storage, protected/no-write assets and no-JS/responsive layouts');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
