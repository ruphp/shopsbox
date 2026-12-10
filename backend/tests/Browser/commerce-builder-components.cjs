const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18103';
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(origin)) throw new Error('This fixture test must target a local server.');
const fixture = JSON.parse(execFileSync('make', ['backend-exec',
    'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml',
    'BACKEND_COMMAND=php tests/Support/catalog-template-fixture.php'], {encoding:'utf8'})).a;
const base = origin + '/s/' + fixture.slug;
const ready = page => page.waitForFunction(() => {
    const status = document.querySelector('[data-preview-status]')?.textContent;
    return ['Готово', 'Не сохранено'].includes(status) && document.querySelector('[data-appearance-frame].is-ready');
});
const state = async page => JSON.parse(await page.locator('form.appearance-layout [data-layout-document]').inputValue()).sections;

(async () => {
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe', headless:true});
    try {
        const context = await browser.newContext({viewport:{width:1440,height:960}});
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        const login = await context.request.post(origin + '/auth/login', {form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});
        assert.ok([302,303].includes(login.status()));
        const page = await context.newPage(), errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const owner = origin + '/owner/store/appearance?legacy=1';
        await page.goto(owner); await ready(page);
        const screen = page.locator('[data-navigation-screen]');
        const frame = page.frameLocator('[data-appearance-frame]');
        const back = () => page.locator('[data-navigation-back]').click();
        const editorTitle = () => page.locator('[data-navigation-title]').innerText();
        const type = async (column, name) => {
            const plus = screen.locator('[data-structure-column="'+column+'"] > .structure-insert');
            await plus.focus(); await plus.click();
            const dialog = page.locator('[data-layout-element-dialog]');
            await dialog.locator('[data-layout-add-type="'+name+'"]').click(); await ready(page);
            assert.equal(await page.locator('[data-appearance-editor]').getAttribute('data-navigation-kind'), 'tree');
            return (await state(page)).flatMap(section=>section.rows.flatMap(row=>row.columns)).find(item=>item.id===column).elements.at(-1);
        };
        const node = id => screen.locator('[data-structure-element="'+id+'"] .structure-element-handle');
        const fill = async (id, value) => {
            await node(id).click(); await page.locator('[data-layout-field=text]:visible').fill(value);
            await ready(page); await back();
        };
        const sections = {};
        await screen.getByRole('button',{name:'Макет шаблона',exact:true}).click();
        await screen.getByRole('button',{name:'Мини-корзина',exact:true}).click();
        assert.equal(await editorTitle(),'Мини-корзина');
        await back(); await back();
        await screen.getByRole('button',{name:'Основные страницы',exact:true}).click();
        for (const [surface, title, elementTitle] of [['catalog','Каталог','Каталог товаров'],['product','Карточка товара','Товар и покупка'],['cart','Корзина','Корзина и оформление заказа']]) {
            await screen.getByRole('button',{name:title,exact:true}).click();
            const id = 'shopsbox-system-' + surface;
            const anchor = screen.locator('[data-navigation-section="layout:'+id+'"]');
            const component = frame.locator('[data-layout-element="'+id+'-element"] [data-'+surface+'-component]');
            await component.waitFor();
            if (surface === 'cart') {
                const mode = screen.getByRole('combobox',{name:'Состояние корзины в предпросмотре'});
                await component.locator('#checkout-form[inert]').waitFor();
                assert.equal(await component.locator('#checkout-form').getAttribute('action'),'#');
                assert.equal(await component.locator('form :is([name=_token],[name=checkout_key])').count(),0);
                await mode.selectOption('empty');
                await component.getByRole('heading',{name:'Корзина пуста',exact:true}).waitFor();
                await mode.selectOption('filled');
                await component.locator('#checkout-form[inert]').waitFor();
            }
            assert.equal(await page.locator('[data-help="editor.add-block"]:visible').count(),0);
            assert.equal(await anchor.locator('[data-structure-column]').count(),1);
            assert.equal(await anchor.locator('[data-structure-element]').count(),1);
            assert.equal(await anchor.getByRole('button',{name:/^(Удалить|Копировать|Скрыть)/}).count(),0);
            assert.equal(await node(id+'-element').innerText(),elementTitle);
            await node(id+'-element').click();
            assert.equal(await editorTitle(),elementTitle);
            if (surface === 'catalog') {
                await page.locator('[name="commerce_templates[catalog][columns]"]').selectOption('3');
                for (const name of ['search_enabled','sort_enabled','filters_enabled']) await page.locator('input[type=checkbox][name="commerce_templates[catalog]['+name+']"]').check();
            } else if (surface === 'product') await page.locator('[name="commerce_templates[product][layout]"]').selectOption('reverse');
            else await page.locator('input[type=checkbox][name="storefront_tools[delivery_progress]"]').check();
            await ready(page); await back();
            sections[surface] = {};
            for (const position of ['before','after']) {
                const ids = new Set((await state(page)).map(section=>section.id));
                const plus = anchor.locator(':scope > .structure-section-insert'+(position==='before'?'.structure-section-insert-before':':not(.structure-section-insert-before)'));
                await plus.focus(); await plus.click(); await ready(page);
                const section = (await state(page)).find(item=>!ids.has(item.id));
                assert.equal(section.surface,surface); assert.equal(section.placement,position);
                const added = await type(section.rows[0].columns[0].id,'heading');
                await node(added.id).waitFor();
                await fill(added.id,surface+' '+position);
                sections[surface][position] = section.id;
            }
            assert.deepEqual(await screen.locator('[data-navigation-section]').evaluateAll(nodes=>nodes.map(node=>node.dataset.navigationSection)), [sections[surface].before,id,sections[surface].after].map(key=>'layout:'+key));
            await back();
        }
        await screen.getByRole('button',{name:'Главная',exact:true}).click();
        const previous = new Set((await state(page)).map(section=>section.id));
        const homeSections = screen.locator('[data-navigation-section]');
        const homeAdd = await homeSections.count() ? homeSections.last().locator(':scope > .structure-section-insert') : screen.getByRole('button',{name:'Добавить секцию',exact:true});
        await homeAdd.focus(); await homeAdd.click(); await ready(page);
        const home = (await state(page)).find(section=>!previous.has(section.id));
        const column = home.rows[0].columns[0].id;
        const catalog = await type(column,'catalog');
        await frame.locator('[data-layout-element="'+catalog.id+'"] [data-catalog-component]').waitFor();
        await node(catalog.id).click();
        assert.equal(await page.locator('[data-preview-surface]').inputValue(),'home');
        assert.ok(await page.locator('[name="commerce_templates[catalog][columns]"]').isVisible());
        await frame.locator('[data-layout-element="'+catalog.id+'"] > .layout-element-add').dispatchEvent('click');
        await page.locator('[data-layout-element-dialog] [data-layout-add-type=text]').click();
        await ready(page);
        assert.equal(await page.locator('[data-appearance-editor]').getAttribute('data-navigation-kind'), 'tree');
        assert.equal(await screen.locator('[data-structure-column="'+column+'"] .structure-element-handle').count(),2);
        const add = screen.locator('[data-structure-column="'+column+'"] > .structure-insert');
        await add.focus(); await add.click();
        assert.equal(await page.locator('[data-layout-element-dialog] [data-layout-add-type=catalog]').count(),0);
        await page.locator('[data-layout-dialog-close]').click();

        const saved = page.waitForResponse(response => response.url().endsWith('/owner/store/appearance') && response.request().method()==='POST');
        await page.evaluate(() => document.querySelector('form.appearance-layout').requestSubmit(document.querySelector('button[name=appearance_action][value=publish]')));
        const response = await saved;
        assert.ok([200,303].includes(response.status()), 'Unexpected save status: '+response.status());
        await page.goto(owner); await ready(page);
        assert.ok((await state(page)).find(section=>section.id===home.id).rows[0].columns[0].elements.some(item=>item.id===catalog.id));
        await page.goto(owner + '&page=' + fixture.page);
        const infoEditor = page.locator('[data-page-layout-editor]');
        const infoTree = page.locator('[data-page-composition-tree]');
        const infoContent = infoTree.locator('[data-page-section="shopsbox-system-page-content"]');
        await infoContent.waitFor();
        const addBelow = infoContent.locator(':scope > .structure-section-insert:not(.structure-section-insert-before)');
        await addBelow.focus(); await addBelow.click();
        const infoSection = infoTree.locator('[data-page-section]:not([data-navigation-required])');
        const infoPlus = infoSection.locator('[data-structure-column] > .structure-insert');
        await infoPlus.focus(); await infoPlus.click();
        assert.equal(await infoEditor.locator('[data-layout-add-type=catalog]').count(),0);
        await infoEditor.locator('[data-layout-add-type=text]').click();
        const infoText = infoSection.locator('[data-structure-element] .structure-element-handle');
        await infoText.waitFor();
        assert.equal(await infoEditor.locator('[data-layout-field=text]:visible').count(),0);
        await infoText.click();
        assert.ok(await infoEditor.locator('[data-layout-field=text]:visible').isVisible());

        const shop = await context.newPage();
        await shop.goto(base);
        const embedded = shop.locator('[data-layout-element="'+catalog.id+'"] [data-catalog-component]');
        await embedded.waitFor();
        assert.equal(await embedded.locator('.product-card').count(),12);
        assert.equal(await embedded.locator('[data-catalog-filters]').getAttribute('action'),'/s/'+fixture.slug+'/products');
        for (const [surface, url] of [['catalog',base+'/products'],['product',base+'/products/test-product'],['cart',base+'/cart']]) {
            await shop.goto(url);
            const cookie = shop.locator('[data-cookie-necessary]');
            if (await cookie.isVisible()) await cookie.click();
            assert.deepEqual(await shop.locator('[data-commerce-page] > [data-layout-section]').evaluateAll(nodes=>nodes.map(node=>node.dataset.layoutSection)), [sections[surface].before,'shopsbox-system-'+surface,sections[surface].after]);
            assert.equal(await shop.locator('[data-'+surface+'-component]').count(),1);
            if (surface === 'catalog') {
                await shop.locator('.catalog-pagination a[rel=next]').click(); await shop.waitForURL(/page=2/);
                assert.equal(await shop.locator('[data-catalog-component]').getAttribute('data-catalog-page'),'2');
                assert.equal(await shop.locator('[data-layout-section="'+sections.catalog.before+'"]').isVisible(),false);
                await shop.locator('[data-catalog-filters] [name=q]').fill('Товар каталога 22');
                await shop.locator('[data-catalog-filters] [name=sort]').selectOption('name');
                await shop.locator('[data-catalog-filters] button').click();
                await shop.waitForURL(url=>url.searchParams.get('q')==='Товар каталога 22');
                assert.equal(await shop.locator('.catalog-product-grid .product-card').count(),1);
            } else if (surface === 'product') {
                assert.ok(await shop.locator('.template-product-reverse [data-product-gallery]').isVisible());
                assert.ok(await shop.locator('form.add-to-cart button[type=submit]').isVisible());
            } else {
                assert.ok(await shop.getByRole('heading',{name:'Корзина пуста',exact:true}).isVisible());
                await shop.goto(base+'/products/catalog-item-1');
                const adding = shop.waitForResponse(response => response.request().method()==='POST' && response.url().endsWith('/cart/add'));
                await shop.locator('form.add-to-cart button[type=submit]').click();
                assert.ok((await adding).status()<400);
                await shop.goto(url);
                const cart = shop.locator('[data-cart-component]');
                assert.ok(await cart.locator('.cart-row').isVisible());
                assert.equal(await cart.locator('#checkout-form').getAttribute('action'),'/s/'+fixture.slug+'/checkout');
                assert.ok(await cart.locator('#checkout-form input[name=checkout_key]').inputValue());
                assert.equal(await cart.locator('form[inert]').count(),0);
                const quantity = cart.locator('.cart-row input[type=number]');
                await quantity.fill('2');
                const update = shop.waitForResponse(response => response.request().method()==='POST' && response.url().endsWith('/cart/update'));
                await cart.getByRole('button',{name:'Обновить корзину',exact:true}).click();
                assert.ok((await update).status()<400);
                await shop.goto(url);
                assert.equal(await quantity.inputValue(),'2');
            }
            await shop.setViewportSize({width:390,height:900});
            assert.ok(await shop.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1));
            await shop.setViewportSize({width:1440,height:960});
        }
        assert.deepEqual(errors,[]);
        console.log('PASS required Catalog/Product/Cart nodes, contextual order, optional Home catalog, read-only empty/filled Cart preview, editor save/reload and real cart update.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
