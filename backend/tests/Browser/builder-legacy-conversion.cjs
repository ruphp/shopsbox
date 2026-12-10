const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make', ['backend-exec',
    'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml',
    'BACKEND_COMMAND=php tests/Support/legacy-layout-fixture.php'], {encoding:'utf8'}));
const ready = async page => {
    await page.waitForFunction(()=>['Готово','Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));
    await page.locator('[data-appearance-frame].is-ready').waitFor();
};
const state = async page => ({
    layout: JSON.parse(await page.locator('form.appearance-layout [data-layout-document]').inputValue()),
    home: await page.locator('[name=home_layout]').inputValue(),
    sections: await page.locator('[data-section-control] input[type=checkbox]:checked').evaluateAll(nodes=>nodes.map(node=>node.value)),
});
(async()=>{
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const context = await browser.newContext({viewport:{width:1440,height:1000}});
        await context.route('**/*',route=>new URL(route.request().url()).origin===origin ? route.continue() : route.abort());
        const token = (await(await context.request.get(origin+'/auth/login/csrf')).json()).token;
        assert.ok([302,303].includes((await context.request.post(origin+'/auth/login',{form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0})).status()));
        const page = await context.newPage(), errors=[];
        page.on('pageerror',error=>errors.push(error.message));
        await page.goto(origin+'/owner/store/appearance?legacy=1'); await ready(page);
        const initial = await state(page);
        assert.ok(initial.sections.includes('hero'));
        assert.ok(initial.sections.includes('product:featured'));
        await page.goto(origin+'/owner/store/appearance'); await ready(page);
        const converted = await state(page);
        assert.equal(converted.home,'free');
        assert.ok(converted.sections.every(key=>key.startsWith('layout:')));
        assert.equal(converted.sections.length,initial.sections.length);
        assert.ok(converted.layout.sections.find(section=>section.id==='our-story'));
        assert.equal(converted.layout.sections.find(section=>section.id==='our-story').rows[0].columns[0].elements[0].text,initial.layout.sections[0].rows[0].columns[0].elements[0].text);
        assert.ok(await page.locator('[data-editor-notice=native]').isVisible());
        assert.equal(await page.evaluate(()=>window.ShopsBoxEditor.hasUncommittedAppearance()),false);
        assert.equal(await page.locator('button[name=appearance_action][value=publish]').first().isDisabled(),true);
        const nav=page.locator('[data-navigation-screen]');
        await nav.getByRole('button',{name:'Информационные страницы',exact:true}).click();
        await page.locator('[data-navigation-back]').click();
        assert.equal(await page.locator('[data-editor-exit-dialog]').isVisible(),false);
        assert.equal(await page.locator('[data-appearance-editor]').getAttribute('data-help-screen'),'home');
        const dialogs=[];
        page.on('dialog',dialog=>{dialogs.push(dialog.type());return dialog.accept();});
        await page.goto(origin+'/owner/store/appearance?legacy=1'); await ready(page);
        assert.deepEqual(dialogs,[]);
        assert.deepEqual(await state(page),initial,'Conversion GET must not persist the layout');
        await page.goto(origin+'/owner/store/appearance?native=1'); await ready(page);
        const saved=page.waitForResponse(response=>response.url().endsWith('/owner/store/appearance')&&response.request().method()==='POST');
        await page.getByRole('button',{name:'Применить перенос',exact:true}).click();
        const response=await saved;
        if(response.status()!==200) throw new Error('Save failed '+response.status()+': '+await response.text());
        await page.waitForURL('**/owner/store/appearance?saved=1'); await ready(page);
        const restored=await state(page);
        assert.equal(restored.home,'free');
        assert.deepEqual(restored.sections,converted.sections);
        assert.equal(await page.locator('[data-appearance-initial-change]').count(),0);
        const publicPage=await context.newPage(); await publicPage.goto(origin+'/s/'+fixture.slug);
        assert.equal(await publicPage.locator('.home-section-stream > :not([data-layout-section])').count(),0);
        assert.equal(await publicPage.locator('.home-section-stream > [data-layout-section]').count(),initial.sections.length);
        assert.equal(await publicPage.locator('.main h1').count(),1);
        assert.ok(await publicPage.getByRole('heading',{name:'Подарки с вниманием к деталям',exact:true}).isVisible());
        assert.ok(await publicPage.getByRole('heading',{name:'Небольшие радости',exact:true}).isVisible());
        const responsiveImage=publicPage.locator('.layout-picture > img');
        assert.equal(await responsiveImage.count(),1);
        await responsiveImage.scrollIntoViewIfNeeded();
        await publicPage.waitForFunction(url=>document.querySelector('.layout-picture > img')?.currentSrc.endsWith(url),fixture.desktopImage);
        await publicPage.setViewportSize({width:390,height:900});
        await publicPage.waitForFunction(url=>document.querySelector('.layout-picture > img')?.currentSrc.endsWith(url),fixture.mobileImage);
        assert.equal(await publicPage.evaluate(()=>window.untrustedLayoutScript),undefined);
        assert.equal(await publicPage.locator('.layout-text script').count(),0);
        assert.equal(Math.round((await publicPage.locator('#section-legacy-benefits .layout-image').boundingBox()).width),48);
        assert.equal(Math.round((await publicPage.locator('#section-legacy-reviews .layout-image').boundingBox()).width),64);
        assert.deepEqual(errors,[]);
        console.log('PASS explicit legacy conversion: GET is not persisted; native rows/columns/elements; manual save/reload/public rendering; original native nodes preserved');
        await context.close();
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
