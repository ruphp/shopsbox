const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make', ['backend-exec',
    'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml',
    'BACKEND_COMMAND=php tests/Support/landing-builder-fixture.php'], {encoding:'utf8'}));
const ready = async page => {
    try { await page.waitForFunction(()=>['Готово','Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent)); }
    catch(error) { throw new Error('Preview failed: '+await page.locator('[data-preview-status]').textContent(),{cause:error}); }
    await page.locator('[data-appearance-frame].is-ready').waitFor();
};
const documentState = page => page.locator('form.appearance-layout [data-layout-document]').inputValue().then(JSON.parse);
const focus = async (page, id) => page.evaluate(id=>window.ShopsBoxEditor.layoutFocus(id), id);
const tree = async page => {
    for (let i=0;i<8 && await page.locator('[data-appearance-editor]').getAttribute('data-help-screen')!=='tree';i++) await page.locator('[data-navigation-back]').click();
};
(async()=>{
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const context = await browser.newContext({viewport:{width:1440,height:1000}});
        await context.route('**/*',route=>new URL(route.request().url()).origin===origin ? route.continue() : route.abort());
        const token = (await(await context.request.get(origin+'/auth/login/csrf')).json()).token;
        await context.request.post(origin+'/auth/login',{form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});
        const page = await context.newPage(), errors=[];
        page.on('pageerror',error=>errors.push(error.message));
        await page.goto(origin+'/owner/store/appearance'); await ready(page);
        const menu=page.locator('[data-navigation-screen]');
        await menu.getByRole('button',{name:'Основные страницы',exact:true}).click();
        await menu.getByRole('button',{name:'Главная',exact:true}).click();
        let libraryRequests=0;
        page.on('request',request=>{if(new URL(request.url()).searchParams.get('catalog')==='ready') libraryRequests++;});
        await menu.getByRole('button',{name:'Добавить секцию',exact:true}).click(); await ready(page);
        const section=(await documentState(page)).sections.at(-1), column=section.rows[0].columns[0];
        assert.equal(section.rows.length,1); assert.equal(section.rows[0].columns.length,1);
        assert.equal(column.span,12); assert.deepEqual(column.elements,[]); assert.ok(!section.source_preset);
        assert.equal(await page.locator('[data-ready-library-dialog]').count(),0); assert.equal(libraryRequests,0);
        const add = async type => {
            await tree(page);
            const plus=page.locator('[data-structure-column="'+column.id+'"] > .structure-insert');
            await plus.focus();await plus.click();
            const dialog=page.locator('[data-layout-element-dialog]');
            assert.equal(await dialog.locator('[data-layout-picker-tab], [data-layout-preset-element], .layout-preset-library').count(),0);
            assert.equal(await dialog.locator('[data-layout-add-type]').count(),25);
            await dialog.locator('[data-layout-add-type='+type+']').click(); await ready(page);
            const node = (await documentState(page)).sections.at(-1).rows[0].columns[0].elements.at(-1);
            assert.equal(await page.locator('[data-appearance-editor]').getAttribute('data-help-screen'),'tree');
            await page.locator('[data-structure-element="'+node.id+'"] .structure-element-handle').click();
            return node;
        };
        const heading=await add('heading'); assert.equal(heading.text,'');
        await page.locator('[data-layout-field=text]:visible').fill('Собрано с нуля'); await ready(page);
        await page.locator('[data-navigation-node-tabs] [data-navigation-tab=settings]').click();
        await page.locator('[data-layout-field=font_weight]:visible').selectOption('400'); await ready(page);
        const textElement=await add('text'); assert.equal(textElement.text,''); assert.equal(textElement.format,'plain');
        assert.equal(await page.locator('[data-layout-field=text]:visible').getAttribute('maxlength'),'5000');
        await page.locator('[data-layout-field=format]:visible').selectOption('html');
        await page.locator('[data-layout-field=text]:visible').fill('<p><strong>Форматированный текст</strong></p>'); await ready(page);
        const image = await add('image');
        const decorative = page.getByRole('checkbox', {name:'Декоративное изображение (как часть дизайнерской задумки)', exact:true});
        const alt = page.locator('[data-layout-field=alt]:visible');
        assert.notEqual(image.decorative, true);
        assert.equal(await decorative.isChecked(), false);
        assert.ok(await alt.isEnabled());
        await decorative.check();
        assert.ok(await alt.isDisabled());
        await decorative.uncheck();
        assert.ok(await alt.isEnabled());
        await page.locator('[data-navigation-node-tabs] [data-navigation-tab=advanced]').click();
        assert.equal(await page.getByText('Переместить в колонку', {exact:true}).count(), 0);
        const contacts=await add('contacts'); assert.equal(contacts.title,'');
        for(const key of ['show_phone','show_email','show_address'])assert.equal(contacts[key],true);
        await page.locator('[data-layout-field=title]:visible').fill('Связаться с магазином');
        await page.locator('[data-layout-field=show_address]:visible').uncheck(); await ready(page);
        const products=await add('products');
        await page.locator('[data-navigation-node-tabs] [data-navigation-tab=settings]').click();
        const columnsInput=page.locator('[data-layout-field=columns]:visible');
        assert.equal(await columnsInput.getAttribute('max'),'5');
        for(const count of [4,5]){await columnsInput.fill(String(count));await columnsInput.dispatchEvent('change');await ready(page);}
        const button=await add('button'); assert.equal(button.label,''); assert.equal(button.url,'');
        await page.locator('[data-layout-field=label]:visible').fill('Открыть каталог'); await ready(page);
        const html=await add('html'); assert.equal(html.html,'');
        const accordion=await add('accordion'); assert.deepEqual(accordion.items,[]);
        await page.getByRole('button',{name:'Добавить пункт',exact:true}).click(); await ready(page);
        const item=page.locator('[data-accordion-item]:visible');
        assert.equal(await item.locator('[data-layout-field=title]').inputValue(),'');
        assert.equal(await item.locator('[data-layout-field=text]').inputValue(),'');
        await item.locator('[data-layout-field=title]').fill('Как оформить заказ?');
        await item.locator('[data-layout-field=text]').fill('Выберите товары в каталоге.'); await ready(page);
        const saved=page.waitForResponse(response=>response.url().endsWith('/owner/store/appearance')&&response.request().method()==='POST');
        await page.evaluate(()=>document.querySelector('form.appearance-layout').requestSubmit(document.querySelector('button[name=appearance_action][value=publish]')));
        assert.equal((await saved).status(),200);
        await page.goto(origin+'/owner/store/appearance'); await ready(page);
        const restored=(await documentState(page)).sections.find(candidate=>candidate.id===section.id);
        assert.equal(restored.rows[0].columns[0].elements[0].text,'Собрано с нуля');
        assert.equal(restored.rows[0].columns[0].elements[0].font_weight,400);
        assert.equal(restored.rows[0].columns[0].elements.find(element=>element.id===textElement.id).format,'html');
        const restoredContacts=restored.rows[0].columns[0].elements.find(element=>element.id===contacts.id);
        assert.equal(restoredContacts.title,'Связаться с магазином');assert.equal(restoredContacts.show_address,false);
        assert.equal(restoredContacts.show_phone,true);assert.equal(restoredContacts.show_email,true);
        assert.equal(restored.rows[0].columns[0].elements.find(element=>element.id===products.id).columns,5);
        assert.equal(restored.rows[0].columns[0].elements.find(element=>element.type==='accordion').items[0].title,'Как оформить заказ?');
        const publicPage=await context.newPage(); await publicPage.goto(origin+'/s/'+fixture.slug);
        await publicPage.locator('[data-layout-element='+accordion.id+'] summary').click();
        assert.ok(await publicPage.getByText('Выберите товары в каталоге.',{exact:true}).isVisible());
        assert.equal(await publicPage.locator('[data-layout-element='+textElement.id+'] strong').innerText(),'Форматированный текст');
        await focus(page,heading.id);
        assert.equal(await page.locator('[data-layout-field=text]:visible').inputValue(),'Собрано с нуля');
        assert.deepEqual(errors,[]);
        console.log('PASS type-only library, insert without opening, clean contacts switches and plain/html text, font weight, native save/reload/public rendering');
        await context.close();
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
