const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18102';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture = JSON.parse(execFileSync('docker', [...compose, 'exec', '-T', 'backend', 'php', 'tests/Support/preflight-fixture.php'], { encoding: 'utf8' }));
const theme = () => execFileSync('docker', [...compose, 'exec', '-T', 'postgres', 'psql', '-XAtq', '-U', 'shopsbox', '-d', 'shopsbox_workflow', '-c', "SELECT theme_settings::text FROM stores WHERE id='" + fixture.a.store + "'"], { encoding: 'utf8' }).trim();
const ready = async p => { await p.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent)); await p.locator('[data-appearance-frame].is-ready').waitFor(); };
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1100 } });
        await context.addInitScript(id => { if (window === window.top) localStorage.setItem('shopsbox-appearance-autosave:' + id, 'off'); }, fixture.a.store);
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const p = await context.newPage(), errors = []; p.on('pageerror', error => errors.push(error.message)); p.on('dialog', dialog => dialog.accept());
        await p.goto(origin + '/auth/login'); if (await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
        await p.locator('[name=email]').fill(fixture.a.email); await p.locator('[name=password]').fill('Workflow-local-2026!'); await p.getByRole('button', { name: 'Войти', exact: true }).click(); await p.waitForURL(origin + '/owner');
        await p.goto(origin + '/owner/store/appearance'); await ready(p);
        const count = value => p.waitForFunction(value => document.querySelector('[data-preflight-count]').textContent === String(value), value);
        const modal = p.locator('[data-preflight-dialog]'), open = () => p.locator('[data-preflight-open]').click();
        const jump = async code => { await open(); await modal.locator('[data-preflight-code=' + code + '] button').first().click(); };
        const source = () => p.locator('form.appearance-layout [data-layout-document]').inputValue();
        const beforeTheme = theme(), beforeSource = await source();
        await count(5); await open(); assert.equal(await modal.locator('[data-preflight-code]').count(), 5);
        assert.equal(await modal.locator('img[src=x]').count(), 0); assert.ok((await modal.innerText()).includes('<img src=x onerror=alert(1)>'));
        const output = path.resolve(__dirname, '../../var/layout-preflight-qa'); fs.mkdirSync(output, { recursive: true });
        for (const width of [1440, 390, 320]) {
            await p.setViewportSize({ width, height: 900 }); assert.ok(await modal.evaluate(node => node.scrollWidth <= node.clientWidth));
            await p.screenshot({ path: path.join(output, 'issues-' + width + '.png') });
        }
        await p.setViewportSize({ width: 1440, height: 1100 });
        await modal.locator('[data-preflight-refresh]').click(); assert.equal(await source(), beforeSource); assert.equal(theme(), beforeTheme);
        await modal.locator('[data-preflight-code=missing_alt] button').click();
        const alt = () => p.locator('[data-layout-field=alt]:visible'), decorative = () => p.locator('[data-layout-field=decorative]:visible');
        assert.equal(await alt().evaluate(node => document.activeElement === node), true);
        await alt().fill('Saved photo description'); await count(4); await decorative().check(); await ready(p);
        assert.equal(await alt().isDisabled(), true); assert.equal(await p.frameLocator('[data-appearance-frame]').locator('.layout-image').getAttribute('alt'), '');
        await decorative().uncheck(); await ready(p); assert.equal(await alt().inputValue(), 'Saved photo description');
        assert.equal(await p.frameLocator('[data-appearance-frame]').locator('.layout-image').getAttribute('alt'), 'Saved photo description');
        await alt().fill(''); await count(5); await decorative().check(); await count(4); await ready(p);
        await p.locator('[data-history-undo]').click(); await count(5); await ready(p); await open(); await modal.locator('[data-preflight-close]').click();
        await p.locator('[data-history-redo]').click(); await count(4); await ready(p);
        await jump('empty_button'); assert.ok(await p.locator('[data-layout-field=label]:visible').evaluate(node => document.activeElement === node));
        await p.locator('[data-layout-field=label]:visible').fill('Browse catalog'); await count(3);
        await jump('empty_text'); await p.locator('[data-layout-field=text]:visible').fill('Ready heading'); await count(2);
        await jump('empty_html'); await p.locator('[data-layout-field=html]:visible').fill('<p>Ready HTML</p>'); await count(1);
        await jump('empty_text'); assert.equal(await p.locator('[data-preview-surface]').inputValue(), 'catalog');
        await p.locator('[data-layout-field=text]:visible').fill('Catalog introduction'); await count(0); await ready(p); assert.equal(theme(), beforeTheme);
        await open();
        for (const width of [1440, 390, 320]) {
            await p.setViewportSize({ width, height: 900 });
            assert.ok(await modal.evaluate(node => node.scrollWidth <= node.clientWidth));
            const box = await modal.boundingBox(); assert.ok(box.x >= 0 && box.x + box.width <= width + 1);
            await p.screenshot({ path: path.join(output, 'preflight-' + width + '.png') });
        }
        await p.keyboard.press('Escape'); await p.setViewportSize({ width: 1440, height: 1100 });
        const document = JSON.parse(await source());
        document.sections = [document.sections[0]]; document.sections[0].surface = 'page'; document.sections[0].placement = 'before';
        document.sections[0].rows[0].columns[0].elements[0].text = '';
        const token = await p.locator('[data-appearance-editor]').getAttribute('data-page-editor-token');
        const endpoint = origin + '/owner/store/page-editor/check';
        assert.equal((await context.request.post(endpoint, { form: { _token: token, action: 'save', title: 'Check page', body: 'Body', layout_document: JSON.stringify(document) } })).status(), 200);
        await p.goto(origin + '/owner/store/appearance?page=check'); await p.locator('[data-page-content-edit]').waitFor(); await ready(p); await count(1);
        await jump('empty_text'); assert.ok(await p.locator('[data-page-layout-editor] [data-layout-field=text]:visible').evaluate(node => document.activeElement === node));
        assert.equal(await modal.isVisible(), false);
        await p.locator('[data-page-actions] [value=save]').click(); await p.waitForFunction(() => document.querySelector('[data-page-status]').textContent === 'Черновик страницы сохранён'); await ready(p); await count(1);
        const publicUrl = origin + '/s/' + fixture.a.slug + '/pages/check'; assert.equal((await context.request.get(publicUrl)).status(), 404);
        await p.locator('[data-page-actions] [value=publish]').click(); await p.waitForFunction(() => document.querySelector('[data-page-status]').textContent === 'Страница опубликована'); await ready(p);
        const published = await context.newPage(); await published.goto(publicUrl); assert.equal(await published.locator('.layout-image').getAttribute('alt'), '');
        assert.equal(await published.getByRole('link', { name: 'Browse catalog', exact: true }).count(), 1); await published.close();
        assert.equal(theme(), beforeTheme, 'page checks/save/publication never save theme');
        const invalid = structuredClone(document); invalid.sections[0].rows[0].columns[0].elements[2].url = 'javascript:alert(1)';
        const revision = (await (await context.request.get(endpoint)).json()).revision;
        assert.equal((await context.request.post(endpoint, { form: { _token: token, action: 'publish', revision, title: 'Check page', body: 'Body', layout_document: JSON.stringify(invalid) } })).status(), 422);
        await p.goto(origin + '/owner/store/appearance'); await ready(p); await count(5);
        const hidden = p.locator('[data-section-control="layout:section-hidden"] input[type=checkbox]'); assert.equal(await hidden.isChecked(), false);
        await p.locator('button[name=appearance_action][value=draft]').first().click(); await p.waitForURL(/draft_saved=1/); await ready(p); await count(5);
        assert.equal(await hidden.isChecked(), false);
        await p.locator('button[name=appearance_action][value=publish]').first().click(); await p.waitForURL(/published=1/); await ready(p); await count(5);
        assert.equal(await hidden.isChecked(), false);
        assert.deepEqual(errors, []);
        console.log('PASS preflight theme/page scope, hidden-section exclusion, field/surface navigation, safe labels, no writes, undo/redo and 320-1440px dialogs');
        console.log('PASS decorative alt preservation/preview/publication, advisory draft/publish flow, empty-link catalog fallback and unchanged unsafe-link rejection');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
