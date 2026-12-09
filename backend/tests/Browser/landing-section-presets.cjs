const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path'), {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18103', compose = 'docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml';
const out = path.resolve(__dirname, '../../var/landing-sections'); fs.mkdirSync(out, {recursive:true});
const fixturePath = path.join(out, 'fixture.json');
const fixture = process.argv.includes('--reuse') ? JSON.parse(fs.readFileSync(fixturePath,'utf8')) : JSON.parse(execFileSync('make',['backend-exec','COMPOSE='+compose,'BACKEND_COMMAND=php tests/Support/storefront-kits-fixture.php flowers'],{encoding:'utf8'}));
fs.writeFileSync(fixturePath, JSON.stringify(fixture,null,2));
const store = fixture.flowers;
const ready = async p => { await p.waitForFunction(()=>['Готово','Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent)); await p.locator('[data-appearance-frame].is-ready').waitFor(); };
const doc = p => p.locator('form.appearance-layout [data-layout-document]').inputValue().then(JSON.parse);
const ids = section => [section.id,...section.rows.flatMap(row=>[row.id,...row.columns.flatMap(column=>[column.id,...column.elements.map(element=>element.id)])])];
const elements = section => section.rows.flatMap(row=>row.columns.flatMap(column=>column.elements));
async function rootMenu(p) {
    const menu=p.locator('[data-navigation-screen]');
    for(let i=0;i<8&&!await menu.getByRole('button',{name:'Страницы',exact:true}).isVisible();i++) await p.locator('[data-navigation-back]').click();
    return menu;
}
async function login(browser, width=1440) {
    const context = await browser.newContext({viewport:{width,height:950}});
    await context.addInitScript(id=>{try{localStorage.setItem('shopsbox-appearance-autosave:'+id,'off');}catch{}},store.store);
    await context.route('**/*',route=>new URL(route.request().url()).origin===origin ? route.continue() : route.abort());
    const p = await context.newPage(); p.on('dialog',dialog=>dialog.accept());
    await p.goto(origin+'/auth/login'); if(await p.locator('[data-cookie-accept]').isVisible()) await p.locator('[data-cookie-accept]').click();
    await p.locator('[name=email]').fill(store.email);await p.locator('[name=password]').fill('Workflow-local-2026!');await p.getByRole('button',{name:'Войти',exact:true}).click();await p.waitForURL(origin+'/owner');
    await p.goto(origin+'/owner/store/appearance');await ready(p);return {context,p};
}
async function insert(p, key, page=false) {
    if(page) await p.locator('[data-page-ready-sections]').click();
    else await p.evaluate(()=>window.ShopsBoxEditor.readySectionLibrary.open(document.querySelector('[data-appearance-editor]')));
    await p.locator('[data-ready-theme]').selectOption('common');
    await p.locator('[data-ready-section='+key+']').click();await p.locator('[data-ready-library]').waitFor({state:'hidden',timeout:5000}).catch(async()=>{throw new Error(key+': '+await p.locator('[data-ready-sections-status]').textContent());});await ready(p);
}
(async()=>{
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const {context,p} = await login(browser), errors=[];p.on('pageerror',e=>errors.push(e.message));
        const baseline = await doc(p), recipeResponse = await context.request.get(origin+'/owner/store/section-library?catalog=ready');
        assert.equal(recipeResponse.status(),200); const catalog=await recipeResponse.json(),recipes=catalog.items.filter(item=>item.theme==='common');assert.equal(recipes.length,13);assert.equal(catalog.styles.filter(item=>item.theme==='flowers').length,5);assert.ok(catalog.items.every(item=>!item.id.endsWith('-video')&&item.id!=='video'));
        const guest=await browser.newContext();assert.equal((await guest.request.get(origin+'/owner/store/section-library?catalog=ready')).status(),401);await guest.close();
        for(const recipe of recipes.filter(item=>!process.argv.includes('--skip-recipes')&&(!process.argv.includes('--products-only')||item.id==='products'))){
            await p.goto(origin+'/owner/store/appearance');await ready(p);await insert(p,recipe.id);
            const value=await doc(p);assert.deepEqual(value.sections.slice(0,baseline.sections.length),baseline.sections);const added=value.sections.at(-1);
            assert.equal(added.label,recipe.title);assert.ok(ids(added).every(id=>!ids(recipe.section).includes(id)));assert.equal(new Set(value.sections.flatMap(ids)).size,value.sections.flatMap(ids).length);
            console.log('PASS ready recipe insertion, fresh IDs and preservation',recipe.id);
        }
        await p.goto(origin+'/owner/store/appearance');await ready(p);
        for(const type of ['inquiry','quiz','promotion']) await insert(p,type);
        const value=await doc(p), promotion=elements(value.sections.at(-1)).find(element=>element.type==='promotion');
        await p.evaluate(id=>window.ShopsBoxEditor.layoutFocus(id),promotion.id);
        await p.locator('[data-layout-field=title]:visible').fill('READY-PROMOTION');await p.locator('[data-layout-field=coupon_code]:visible').fill('FLOWERS10');await ready(p);
        await p.locator('button[name=appearance_action][value=draft]').first().click();await p.waitForURL(/draft_saved=1/);await ready(p);
        assert.equal(elements((await doc(p)).sections.at(-1)).find(element=>element.type==='promotion').title,'READY-PROMOTION');
        const live=await context.newPage();await live.goto(origin+'/s/'+store.slug);assert.ok(!(await live.locator('body').textContent()).includes('READY-PROMOTION'),'draft must not leak');await live.close();
        await p.locator('button[name=appearance_action][value=publish]').first().click();await p.waitForURL(/published=1|\/owner#launch-details/);
        for(const width of [1440,390,320]){
            const page=await context.newPage();await page.setViewportSize({width,height:950});
            await page.goto(origin+'/s/'+store.slug);assert.ok((await page.locator('body').textContent()).includes('READY-PROMOTION'));assert.equal(await page.locator('video').count(),0);
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
            await page.screenshot({path:path.join(out,'public-'+width+'.png'),fullPage:true});await page.close();console.log('PASS published editable sections, no deferred video, responsive',width);
        }
        await p.goto(origin+'/owner/store/appearance');await ready(p);
        const editor=p.locator('[data-appearance-editor]'),pageToken=await editor.getAttribute('data-page-editor-token');
        assert.equal((await context.request.post(origin+'/owner/store/page-editor/sections-test',{form:{_token:pageToken,title:'Sections test',body:'Original page text',action:'save'}})).status(),200);
        const menu=await rootMenu(p);await menu.getByRole('button',{name:'Страницы',exact:true}).click();await menu.locator('[data-merchant-page-slug=sections-test]').click();await p.locator('[data-page-ready-sections]').waitFor();await ready(p);
        await insert(p,'story',true);let pageDoc=JSON.parse(await p.locator('[data-page-layout-editor] [data-layout-document]').inputValue());assert.equal(pageDoc.sections.length,1);assert.equal(pageDoc.sections[0].surface,'page');assert.equal(await p.locator('[data-page-body]').inputValue(),'Original page text');
        const text=elements(pageDoc.sections[0]).find(element=>element.type==='text');await p.locator('[data-page-composition-path]').getByRole('button',{name:'Структура страницы',exact:true}).click();await p.locator('[data-page-element="'+text.id+'"]').click();await p.locator('[data-page-layout-editor] [data-layout-field=text]:visible').fill('PAGE-SECTION-EDITED');await ready(p);
        await p.locator('[data-page-actions] [value=publish]').click();await p.waitForFunction(()=>document.querySelector('[data-page-status]').textContent==='Страница опубликована');await ready(p);
        const published=await context.request.get(origin+'/s/'+store.slug+'/pages/sections-test');assert.equal(published.status(),200);assert.ok((await published.text()).includes('PAGE-SECTION-EDITED'));
        await p.screenshot({path:path.join(out,'page-editor.png')});assert.deepEqual(errors,[]);await context.close();
        console.log('PASS native main draft/publish and merchant-page insertion/edit/publish');
        for(const width of [1440,390,320]) for(const surface of ['catalog','product']) {
            const {context:c,p:screen}=await login(browser,width),before=await doc(screen),menu=await rootMenu(screen);
            await menu.getByRole('button',{name:'Шаблоны',exact:true}).click();await menu.getByRole('button',{name:surface==='catalog'?'Каталог':'Карточка товара',exact:true}).click();await ready(screen);
            await menu.getByRole('button',{name:'Добавить секцию',exact:true}).click();await screen.locator('[data-ready-theme]').selectOption('common');await screen.locator('[data-ready-section=cta]').waitFor();
            assert.ok(await screen.locator('[data-ready-library]').evaluate(node=>node.scrollWidth<=node.clientWidth+1),'library width');
            await screen.screenshot({path:path.join(out,'library-'+width+'-'+surface+'.png')});
            await screen.locator('[data-ready-section=cta]').click();await ready(screen);
            let current=await doc(screen);const section=current.sections.at(-1);assert.equal(section.surface,surface);assert.deepEqual(current.sections.slice(0,before.sections.length),before.sections);
            await screen.locator('[data-history-undo]').click();await ready(screen);assert.deepEqual(await doc(screen),before,'undo preserves prior page');
            await screen.locator('[data-history-redo]').click();await ready(screen);assert.deepEqual(await doc(screen),current,'redo restores section');
            await screen.locator('[data-section-control="layout:'+section.id+'"] input[type=checkbox]').evaluate(node=>node.click());await ready(screen);
            assert.equal(await screen.frameLocator('[data-appearance-frame]').locator('[data-layout-section="'+section.id+'"]').count(),0,'hidden section absent from canvas');
            assert.ok(await screen.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'editor width');await c.close();
            console.log('PASS catalog/product library, undo/redo/remount, hidden section and mobile editor',surface,width);
        }
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
