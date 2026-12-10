const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/landing-builder-fixture.php'], {encoding:'utf8'}));
const ready = async p => {
    await p.waitForFunction(() => ['Готово','Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));
    await p.locator('[data-appearance-frame].is-ready').waitFor();
};
(async () => {
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const c = await browser.newContext({viewport:{width:1440,height:1000}});
        await c.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
        const token = (await (await c.request.get(origin+'/auth/login/csrf')).json()).token;
        await c.request.post(origin+'/auth/login',{form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});
        const p = await c.newPage(), errors = [];
        p.on('pageerror', e => errors.push(e.message));
        await p.goto(origin+'/owner/store/appearance'); await ready(p);
        await p.evaluate(() => window.ShopsBoxEditor.layoutFocus('our-story'));
        await p.locator('[data-navigation-tab=content]').click();
        await p.locator('[data-layout-field=background_image_id]:visible').click();
        const picker = p.locator('[data-layout-media-dialog]');
        await picker.locator('[data-layout-media-source=uploads]').click();
        const photo = picker.locator('[data-layout-media-id]').first(); await photo.waitFor();
        const imageId = await photo.getAttribute('data-layout-media-id');
        await photo.click(); await picker.locator('[data-layout-media-confirm]').click(); await ready(p);
        await p.locator('[data-navigation-tab=settings]').click();
        await p.locator('[data-layout-field=min_height]:visible').selectOption('tall'); await ready(p);
        await p.locator('[data-layout-field=content_width]:visible').selectOption('wide'); await ready(p);
        await p.locator('[data-layout-field=background_position]:visible').selectOption('right'); await ready(p);
        await p.locator('[data-layout-field=text_tone]:visible').selectOption('light'); await ready(p);
        await p.locator('[data-layout-field=background_overlay]:visible').fill('40');
        await p.locator('[data-layout-field=background_overlay]:visible').dispatchEvent('change'); await ready(p);
        const frame = p.frameLocator('[data-appearance-frame]');
        const section = frame.locator('[data-layout-section=our-story]');
        assert.equal(await section.getAttribute('data-section-height'),'tall');
        assert.ok(await section.evaluate(n => getComputedStyle(n).backgroundImage.includes('url(')));
        const saved = p.waitForResponse(r => r.url().endsWith('/owner/store/appearance') && r.request().method()==='POST');
        await p.evaluate(() => document.querySelector('form.appearance-layout').requestSubmit(document.querySelector('button[name=appearance_action][value=publish]')));
        assert.equal((await saved).status(),200);
        await p.goto(origin+'/owner/store/appearance'); await ready(p);
        const data = JSON.parse(await p.locator('[data-layout-document]').inputValue()).sections.find(s => s.id==='our-story');
        assert.equal(data.background_image_id,imageId); assert.equal(data.min_height,'tall');
        assert.equal(data.background_position,'right'); assert.equal(data.background_overlay,40);
        assert.equal(data.text_tone,'light'); assert.equal(data.content_width,'wide');
        const out = path.resolve(__dirname,'../../var/builder-section-media'); fs.mkdirSync(out,{recursive:true});
        for (const width of [1440,390,320]) {
            await p.setViewportSize({width,height:900});
            await p.locator('button[data-preview-device="'+(width<600?'mobile':'desktop')+'"]').evaluate(n=>n.click());
            await ready(p);
            assert.ok(await frame.locator('[data-layout-section=our-story]').evaluate(n=>getComputedStyle(n).backgroundSize.includes('cover')));
            assert.ok(await frame.locator('html').evaluate(n=>n.scrollWidth<=innerWidth));
            await p.screenshot({path:path.join(out,'editor-'+width+'.png')});
        }
        assert.deepEqual(errors,[]);
        console.log('PASS native section image picker/settings/preview/save/reload and responsive cover; local fixture only');
        await c.close();
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode=1; });
