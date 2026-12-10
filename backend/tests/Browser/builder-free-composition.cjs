const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make',['backend-exec','COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml','BACKEND_COMMAND=php tests/Support/landing-builder-fixture.php'],{encoding:'utf8'}));
const ready = async p => { await p.waitForFunction(()=>['Готово','Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent)); await p.locator('[data-appearance-frame].is-ready').waitFor(); };
const save = async p => {
    const response = p.waitForResponse(r=>r.url().endsWith('/owner/store/appearance')&&r.request().method()==='POST');
    await p.evaluate(()=>document.querySelector('form.appearance-layout').requestSubmit(document.querySelector('button[name=appearance_action][value=publish]')));
    assert.equal((await response).status(),200);
    await p.goto(origin+'/owner/store/appearance'); await ready(p);
};
(async()=>{
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const c = await browser.newContext({viewport:{width:1440,height:1000}});
        await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
        const token = (await(await c.request.get(origin+'/auth/login/csrf')).json()).token;
        await c.request.post(origin+'/auth/login',{form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});
        const p = await c.newPage(); await p.goto(origin+'/owner/store/appearance'); await ready(p);
        const menu = p.locator('[data-navigation-screen]');
        await menu.getByRole('button',{name:'Стиль',exact:true}).click();
        await menu.getByRole('button',{name:'Композиция главной',exact:true}).click();
        await p.locator('[name=home_layout]').selectOption('free'); await ready(p); await save(p);
        await menu.getByRole('button',{name:'Основные страницы',exact:true}).click();
        await menu.getByRole('button',{name:'Главная',exact:true}).click();
        await menu.locator('[data-navigation-section=hero] button[title="Скрыть секцию"]').click(); await ready(p);
        await p.evaluate(()=>window.ShopsBoxEditor.layoutFocus('story-heading'));
        await p.locator('[data-navigation-tab=settings]').click();
        await p.locator('[data-layout-field=level]:visible').selectOption('1'); await ready(p);
        assert.equal(await p.frameLocator('[data-appearance-frame]').locator('h1').count(),1);
        assert.equal(await p.frameLocator('[data-appearance-frame]').locator('[data-hero-slider]').count(),0);
        await save(p);
        assert.equal(await p.locator('[name=home_layout]').inputValue(),'free');
        const data = JSON.parse(await p.locator('[data-layout-document]').inputValue());
        assert.equal(data.sections[0].rows[0].columns[0].elements[0].level,1);
        const response = await c.request.get(origin+'/s/'+fixture.slug);
        assert.equal(response.status(),200); const html = await response.text();
        assert.ok(!html.includes('data-hero-slider')); assert.ok(html.includes('<h1 class="layout-heading'));
        console.log('PASS native free composition: optional hero, editable H1, preview/save/reload/live; local only');
        await c.close();
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
