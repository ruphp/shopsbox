const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium, firefox} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const {resolve} = require('node:path');
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18103';
assert.match(origin, /^http:\/\/127\.0\.0\.1:\d+$/);
const fixture = JSON.parse(execFileSync('make', ['backend-exec',
    'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml',
    'BACKEND_COMMAND=php tests/Support/catalog-template-fixture.php'], {encoding:'utf8'})).a;
const useFirefox = process.env.SHOPSBOX_QA_BROWSER === 'firefox';

(async () => {
    const browser = await (useFirefox ? firefox : chromium).launch({executablePath:useFirefox ? resolve(__dirname,'../../var/firefox-1495-qa/firefox/firefox.exe') : 'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const context = await browser.newContext({viewport:{width:1440,height:960}});
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        const login = await context.request.post(origin + '/auth/login', {form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});
        assert.ok([302,303].includes(login.status()));
        const editor = await context.newPage(), errors = [];
        editor.on('pageerror', e => errors.push(e.message));
        await editor.goto(origin+'/owner/store/appearance?legacy=1');
        await editor.locator('[data-appearance-frame].is-ready').waitFor();
        const menu = editor.locator('[data-navigation-screen]');
        const frame = editor.frameLocator('[data-appearance-frame]');
        const click = name => menu.getByRole('button',{name,exact:true}).click();
        const back = () => editor.locator('[data-navigation-back]').click();
        const config = (device,key) => editor.locator('[name="chrome[header][positions]['+device+']['+key+']"]');
        const openPosition = key => editor.locator('[data-edit-header-position="'+key+'"]:visible').click();
        const addToPosition = async (type, create = true) => {
            if (create) await click('Добавить секцию');
            const column = menu.locator('[data-structure-column]').last();
            const plus = column.locator('.structure-insert').last();
            await plus.focus(); await plus.click();
            await editor.locator('[data-layout-add-type="'+type+'"]:visible').click();
            return column.locator('[data-structure-element]').last();
        };
        const scheme = async (device,value) => {
            const option = config(device,'scheme').and(editor.locator('[value="'+value+'"]'));
            await editor.locator('[data-header-scheme-open]:visible').click();
            await option.locator('xpath=ancestor::dialog').waitFor();
            await option.locator('..').click();
            assert.ok(await option.isChecked());
            assert.equal(await option.locator('xpath=ancestor::dialog').isVisible(),false);
        };
        await click('Макет шаблона'); await click('Шапка компьютера');
        await editor.getByRole('button',{name:'Настройки шапки',exact:true}).click();
        await editor.locator('[data-header-scheme-open]:visible').click();
        const chooser = editor.getByRole('dialog',{name:'Выбрать макет шапки'});
        assert.equal(await chooser.locator('.header-scheme-choice:visible').count(),13);
        await chooser.screenshot({path:resolve(__dirname,'../../var/header-scheme-picker.png')});
        await chooser.getByRole('button',{name:'Закрыть',exact:true}).click();
        await scheme('desktop','horizontal-right');
        for (const [key,value] of Object.entries({menu:'navbar',search:'header',search_view:'icon',width:'960',behavior:'scroll-up',navbar_style:'accent'})) await config('desktop',key).selectOption(value);
        const desktop = frame.locator('.chrome-positioned[data-positioned-device=desktop][data-positioned-scheme=horizontal-right][data-positioned-behavior=scroll-up]');
        await desktop.locator('[data-chrome-position=navbar] .chrome-position-links').waitFor();
        await desktop.locator('[data-chrome-position=header] .chrome-position-search-popup').waitFor();
        assert.equal(await desktop.locator('.storefront-header-row').evaluate(el=>getComputedStyle(el).maxWidth),'960px');
        await config('desktop','search_view').selectOption('input');
        await config('desktop','search').selectOption('logo');
        await desktop.locator('[data-chrome-position=logo] > .brand + form[role=search]').waitFor();
        await config('desktop','search').selectOption('navbar-start');
        await desktop.locator('[data-chrome-position=navbar] > form[role=search]:first-child').waitFor();
        await config('desktop','search').selectOption('header');
        await config('desktop','search_view').selectOption('icon');
        await openPosition('header-desktop-header');
        await addToPosition('header_cart');
        await desktop.locator('[data-chrome-module-target=header_cart] [data-header-cart]').waitFor();
        assert.equal(await desktop.locator('[data-header-cart]').count(),1);
        await back();
        await back(); await click('Мобильная шапка');
        await editor.getByRole('button',{name:'Настройки шапки',exact:true}).click();
        await scheme('mobile','center-logo');
        for (const [key,value] of Object.entries({menu:'dialog',search:'dialog',tools:'header',toggle:'navbar',dialog:'offcanvas-left',switch_at:'960'})) await config('mobile',key).selectOption(value);
        const mobile = frame.locator('.chrome-positioned[data-positioned-device=mobile][data-positioned-scheme=center-logo][data-positioned-dialog=offcanvas-left]');
        await mobile.locator('[data-chrome-position=logo] .brand').waitFor();
        assert.equal(await mobile.locator('[data-header-cart]').count(),1);
        await openPosition('header-mobile-dialog');
        await addToPosition('header_cart');
        const textNode = await addToPosition('text',false);
        await textNode.locator('.structure-element-handle').click();
        await editor.locator('[data-layout-field=text]:visible').fill('Содержимое Offcanvas');
        await back();
        await mobile.locator('[data-responsive-menu] [data-chrome-module-target=header_cart] [data-header-cart]').waitFor();
        await mobile.getByText('Содержимое Offcanvas',{exact:true}).waitFor();
        const save = editor.locator('.appearance-actions-top button[name=appearance_action]');
        await save.click(); await editor.waitForURL(/saved=1/);

        const shop = await context.newPage();
        shop.on('pageerror', e => errors.push(e.message));
        const url = origin+'/s/'+fixture.slug;
        await shop.goto(url);
        await shop.locator('.chrome-positioned[data-positioned-device=desktop]').waitFor();
        const chrome = shop.locator('[data-storefront-chrome]');
        const accept = shop.locator('[data-cookie-necessary]');
        if (await accept.isVisible()) await accept.click();
        await chrome.getByLabel('Открыть поиск',{exact:true}).click();
        const input = chrome.getByRole('searchbox');
        await input.fill('Товар каталога 22'); await input.press('Enter');
        await shop.waitForURL(location=>location.pathname.endsWith('/products') && location.searchParams.get('q')==='Товар каталога 22');
        await shop.goto(url);
        await shop.evaluate(()=>window.scrollTo(0,600));
        await chrome.locator('xpath=self::*[contains(@class,"position-scroll-hidden")]').waitFor();
        await shop.evaluate(()=>window.scrollTo(0,350));
        await shop.waitForFunction(()=>!document.querySelector('[data-storefront-chrome]').classList.contains('position-scroll-hidden'));
        for (const width of [390,320,1024,1440]) {
            await shop.setViewportSize({width,height:900});
            const isMobile = width < 960;
            await shop.locator('[data-positioned-device="'+(isMobile?'mobile':'desktop')+'"]').waitFor();
            assert.equal(await chrome.locator('[data-header-cart]').count(),1);
            assert.equal(await chrome.locator('a[data-position-menu-link]').count(),2);
            assert.ok(await shop.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1));
            if (isMobile) {
                assert.ok((await chrome.locator('[data-chrome-position=logo] > .brand').boundingBox()).width >= 85);
                const toggle = chrome.getByRole('button',{name:'Открыть меню',exact:true});
                await toggle.click();
                await chrome.locator('[data-responsive-menu]').getByRole('searchbox').waitFor();
                await chrome.locator('[data-responsive-menu]').getByText('Содержимое Offcanvas',{exact:true}).waitFor();
                assert.equal(await chrome.locator('[data-responsive-menu] [data-chrome-module-target=header_cart] [data-header-cart]').count(),1);
                const cart = chrome.locator('[data-responsive-menu] [data-header-cart]');
                await cart.locator('summary[aria-label^="Корзина"]').click();
                await cart.locator('.header-cart-panel').waitFor();
                assert.equal(await cart.locator('.header-cart-panel').evaluate(el=>getComputedStyle(el).position),'static');
                await cart.getByRole('button',{name:'Закрыть корзину',exact:true}).click();
                assert.equal(await chrome.locator('[data-responsive-menu]').evaluate(el=>getComputedStyle(el).left),'0px');
                await shop.keyboard.press('Escape');
                assert.equal(await toggle.getAttribute('aria-expanded'),'false');
            }
        }
        assert.deepEqual(errors,[]);
        console.log('PASS desktop/mobile schemes, live position editing, built-in modules, Offcanvas content, search and no duplicated cart/navigation at 320-1440 px');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
