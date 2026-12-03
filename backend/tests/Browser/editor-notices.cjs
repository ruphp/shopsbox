const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/appearance-preview-fixture.php'], { encoding: 'utf8' }));
const theme = () => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', "SELECT theme_settings::text FROM stores WHERE id='" + fixture.a.store + "'"], { encoding: 'utf8' });
const ready = async p => { await p.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent)); await p.locator('[data-appearance-frame].is-ready').waitFor(); };
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        await context.addInitScript(id => localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off'), fixture.a.store);
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const p = await context.newPage(), errors = []; p.on('pageerror', error => errors.push(error.message));
        await p.goto(origin + '/auth/login'); if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
        await p.locator('[name=email]').fill(fixture.a.email); await p.locator('[name=password]').fill('Workflow-local-2026!'); await p.getByRole('button', { name: 'Войти', exact: true }).click(); await p.waitForURL(origin + '/owner');
        await p.goto(origin + '/owner/store/appearance'); await ready(p);
        const edit = value => p.locator('[data-hero-slide] [data-slide-field=title]').first().evaluate((input, value) => { input.value = value; input.dispatchEvent(new Event('input', { bubbles: true })); }, value);
        await edit('Notice draft'); await ready(p); await p.locator('button[name=appearance_action][value=draft]').first().click(); await p.waitForURL(/draft_saved=1/); await ready(p);
        await p.locator('[data-editor-notice=saved] [data-editor-notice-close]').click(); assert.equal(await p.locator('[data-editor-notice]').count(), 0);
        await p.goto(origin + '/owner/store/appearance?published=1'); await ready(p); assert.equal(await p.locator('[data-editor-notice]').count(), 2);
        const before = theme(), output = path.resolve(__dirname, '../../var/editor-notices-qa'); fs.mkdirSync(output, { recursive: true });
        for (const width of [1440, 390, 320]) {
            await p.setViewportSize({ width, height: 1000 });
            const boxes = await p.locator('[data-editor-notice]').evaluateAll(nodes => nodes.map(node => { const box = node.getBoundingClientRect(); return { x: box.x, right: box.right, top: box.top, bottom: box.bottom, fits: node.scrollWidth <= node.clientWidth }; }));
            assert.ok(boxes.every(box => box.x >= 0 && box.right <= width && box.fits)); assert.ok(boxes[0].bottom <= boxes[1].top);
            const centers = await p.locator('[data-editor-notice]').evaluateAll(nodes => nodes.map(node => {
                const message = node.getBoundingClientRect(), button = node.querySelector('[data-editor-notice-close]').getBoundingClientRect(), image = node.querySelector('[data-editor-notice-close] img').getBoundingClientRect();
                return { x: Math.abs(button.x + button.width / 2 - image.x - image.width / 2), y: Math.abs(button.y + button.height / 2 - image.y - image.height / 2), noticeY: Math.abs(message.y + message.height / 2 - button.y - button.height / 2), imageWidth: image.width, imageHeight: image.height };
            }));
            assert.ok(centers.every(value => value.x < 0.5 && value.y < 0.5 && value.noticeY < 0.5 && value.imageWidth === 18 && value.imageHeight === 18), 'close icons and buttons stay centered');
            await p.screenshot({ path: path.join(output, 'notices-' + width + '.png') });
        }
        await p.locator('[data-editor-notice=published] [data-editor-notice-close]').focus(); await p.keyboard.press('Enter');
        await p.locator('[data-editor-notice=draft] [data-editor-notice-close]').click(); assert.equal(await p.locator('[data-editor-notice]').count(), 0);
        assert.equal(await p.locator('[data-navigation-title]').evaluate(node => node === document.activeElement), true);
        await edit('Temporary change'); await ready(p); await p.locator('[data-history-undo]').click(); await ready(p);
        assert.equal(await p.locator('[data-editor-notice]').count(), 0, 'undo does not reopen a dismissed notice');
        assert.equal(theme(), before, 'closing notices and undo do not alter the saved draft or publication'); assert.deepEqual(errors, []);
        console.log('PASS dismissible editor notices, stacked mobile layout, keyboard/focus, no resurrection after undo and no content writes');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
