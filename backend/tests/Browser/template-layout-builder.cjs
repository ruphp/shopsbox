const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {resolve} = require('node:path');
const {chromium, firefox} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18103';
assert.match(origin, /^http:\/\/127\.0\.0\.1:\d+$/);
const accounts = JSON.parse(execFileSync('make', ['backend-exec',
    'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml',
    'BACKEND_COMMAND=php tests/Support/catalog-template-fixture.php footer-menu'], {encoding:'utf8'}));
const fixture = accounts.a;
const owner = origin + '/owner/store/appearance';
const base = origin + '/s/' + fixture.slug;
const footerText = 'Раздел подвала из конструктора';
const sidebarText = 'Общий блок боковой колонки';
const topText = 'Общий блок над содержимым';
const bottomText = 'Общий блок под содержимым';

(async () => {
    const useFirefox = process.env.SHOPSBOX_QA_BROWSER === 'firefox';
    const browser = await (useFirefox ? firefox : chromium).launch({executablePath:useFirefox ? resolve(__dirname,'../../var/firefox-1495-qa/firefox/firefox.exe') : 'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const context = await browser.newContext({viewport:{width:1440,height:960}});
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        const login = await context.request.post(origin + '/auth/login', {form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});
        assert.ok([302,303].includes(login.status()));
        const page = await context.newPage(), errors = [];
        page.on('pageerror', e => errors.push(e.stack));
        const menu = page.locator('[data-navigation-screen]');
        const frame = page.frameLocator('[data-appearance-frame]');
        const header = frame.locator('.storefront-header');
        const click = name => menu.getByRole('button',{name,exact:true}).click();
        const back = () => page.locator('[data-navigation-back]').click();
        const open = async () => { await page.goto(owner + '?legacy=1'); await page.locator('[data-appearance-frame].is-ready').waitFor(); };
        const save = async () => {
            await page.locator('.appearance-actions-top button[name=appearance_action]').click();
            await page.waitForURL(/saved=1/);
        };
        const appendText = async value => {
            const existing = menu.locator('[data-navigation-section]');
            const add = await existing.count() ? existing.last().locator(':scope > .structure-section-insert:not(.structure-section-insert-before)') : menu.getByRole('button',{name:'Добавить секцию',exact:true});
            await add.focus(); await add.click();
            const treeSection = menu.locator('[data-navigation-section]').last();
            const id = (await treeSection.getAttribute('data-navigation-section')).slice(7);
            const plus = treeSection.locator('[data-structure-column] > .structure-insert');
            await plus.focus(); await plus.click();
            const picker = page.locator('[data-layout-element-dialog]');
            assert.equal(await picker.locator('[data-layout-add-type=catalog], [data-layout-add-type=products]').count(),0);
            await picker.locator('[data-layout-add-type=text]').click();
            await treeSection.locator('[data-structure-element] .structure-element-handle').click();
            await page.locator('[data-layout-field=text]:visible').fill(value);
            await back();
            return {id, treeSection};
        };
        await open();
        await click('Макет шаблона'); await click('Подвал');
        assert.ok(await menu.locator('[data-structure-element]').count(), 'existing footer is shown in the tree');
        assert.equal(await menu.getByRole('button',{name:'Добавить секцию',exact:true}).count(),0);
        assert.equal(await menu.getByRole('button',{name:'Настройки подвала',exact:true}).count(),0);
        assert.equal(await page.locator('select[name="chrome[footer][layout]"]').count(),0);
        assert.ok(await page.locator('.appearance-actions-top button[name=appearance_action]').isDisabled());
        const footerMenu = menu.locator('[data-structure-element="legacy-footer-menu"]');
        const footerNode = frame.locator('[data-layout-element="legacy-footer-menu"]');
        const footerLink = footerNode.getByRole('link',{name:'О магазине из меню',exact:true});
        await footerLink.waitFor();
        assert.equal(await frame.locator('.merchant-footer-links a').filter({hasText:'О магазине'}).count(),0);
        assert.equal(await frame.locator('.storefront-platform-credit').evaluate(el=>getComputedStyle(el).borderTopWidth),'0px');
        await footerMenu.getByRole('button',{name:'Меню',exact:true}).hover();
        await frame.locator('[data-layout-element="legacy-footer-menu"].navigation-highlight').waitFor();
        assert.equal(await footerNode.evaluate(el=>getComputedStyle(el).outlineColor),'rgb(30, 135, 240)');
        assert.equal(await footerMenu.locator('img[src$="/list.svg"]').count(),1);
        assert.equal(await footerNode.locator('.layout-element-tools').evaluate(el=>getComputedStyle(el).opacity),'0');
        await footerLink.hover({position:{x:4,y:4}});
        await menu.locator('[data-structure-element="legacy-footer-menu"].navigation-tree-highlight').waitFor();
        assert.equal(await footerMenu.evaluate(el=>getComputedStyle(el).outlineColor),'rgb(30, 135, 240)');
        assert.equal(await footerMenu.locator('.structure-tools').evaluate(el=>getComputedStyle(el).opacity),'0');
        await back(); await click('Сайт');
        await page.locator('[name="chrome[header][tagline]"]').fill('Изменение только в шапке');
        await save();
        const untouched = await (await context.request.get(base)).text();
        assert.match(untouched,/chrome-footer-grid/);
        assert.doesNotMatch(untouched,/data-layout-section="legacy-footer"/);
        await page.goto(owner + '?kit=cosmetics&kit_style=dew');
        await page.locator('[data-appearance-frame].is-ready').waitFor();
        const color = page.locator('[data-design-field=text_color]');
        const inherit = color.locator('[data-design-inherit]');
        const swatch = color.locator('[data-design-value]');
        const colorPanel = async () => { await click('Стиль'); await click('Цвета'); };
        await colorPanel();
        const defaultColor = await swatch.inputValue();
        assert.notEqual(defaultColor,'#10263d','the kit uses its own palette');
        assert.ok(await inherit.isChecked());
        await swatch.fill('#123456');
        assert.ok(!(await inherit.isChecked()));
        await page.waitForFunction(() => document.querySelector('[data-appearance-frame]').contentDocument?.querySelector('.storefront-shell')?.style.getPropertyValue('--design-text-color') === '#123456');
        await save();
        await open(); await colorPanel();
        assert.equal(await swatch.inputValue(),'#123456');
        assert.ok(!(await inherit.isChecked()));
        await inherit.check();
        assert.equal(await swatch.inputValue(),defaultColor);
        assert.ok(await color.locator('[data-design-override]').isDisabled());
        await save();
        await open();

        await click('Макет шаблона');
        await click('Шапка компьютера');
        await page.getByRole('button',{name:'Настройки шапки',exact:true}).click();
        await page.locator('select[name="chrome[header][layout]"]').selectOption('centered');
        await page.locator('input[type=checkbox][name="chrome[header][sticky]"]').uncheck();
        await back(); await back(); await click('Мобильная шапка');
        await page.getByRole('button',{name:'Настройки шапки',exact:true}).click();
        await page.locator('[data-preview-device="mobile"][aria-pressed=true]').waitFor();
        await page.locator('select[name="chrome[header][mobile_layout]"]').selectOption('compact');
        await page.locator('select[name="chrome[header][mobile_sticky]"]').selectOption('sticky');
        await page.locator('input[name="chrome[header][mobile_logo_height]"]').fill('32');
        await frame.locator('.storefront-header.chrome-centered[data-mobile-layout=compact][data-mobile-sticky=sticky]').waitFor();
        assert.equal(await header.evaluate(el=>getComputedStyle(el).position),'sticky');
        assert.equal(await header.locator('.storefront-logo').evaluate(el=>getComputedStyle(el).height),'32px');
        await back(); await back(); await click('Подвал');
        assert.equal(await page.locator('[data-preview-surface]').inputValue(),'footer');
        await appendText(footerText);
        await frame.locator('.storefront-footer [data-layout-section]').getByText(footerText,{exact:true}).waitFor();
        const position = async (label, text, target) => {
            await back(); await click(label);
            const {treeSection} = await appendText(text);
            await treeSection.locator('.navigation-tree-heading .navigation-item').click();
            assert.equal(await page.getByRole('button',{name:'Добавить строку',exact:true}).count(),0);
            await page.locator('[data-navigation-node-tabs]').getByRole('tab',{name:'Настройки',exact:true}).click();
            assert.equal(await page.locator('[data-position-assignment]:visible .layout-position-pages').evaluate(el=>getComputedStyle(el).display),'grid');
            await page.locator('[data-position-page="'+target+'"]:visible').check();
            await back();
        };
        await position('Над содержимым',topText,'home');
        await position('Под содержимым',bottomText,'cart');
        await position('Боковая колонка',sidebarText,'catalog');
        await click('Настройки колонки');
        await page.locator('[data-sidebar-field=width]').selectOption('30');
        await page.locator('[data-sidebar-field=side]').selectOption('right');
        await page.locator('[data-sidebar-field=divider]').check();
        await frame.locator('[data-sidebar-side=right][data-sidebar-divider="1"]').waitFor();
        await save();

        await open(); await colorPanel();
        assert.equal(await swatch.inputValue(),defaultColor);
        assert.ok(await inherit.isChecked());
        const shop = await context.newPage();
        for (const [width, position] of [[1440,'static'],[390,'sticky']]) {
            await shop.setViewportSize({width,height:900});
            for (const path of ['', '/products', '/cart']) {
                assert.equal((await shop.goto(base + path)).status(),200);
                assert.equal(await shop.locator('.storefront-header').evaluate(el=>getComputedStyle(el).position),position);
                assert.equal(await shop.locator('.storefront-footer').getByText(footerText,{exact:true}).count(),1);
                assert.equal(await shop.locator('main').getByText(footerText,{exact:true}).count(),0);
                assert.equal(await shop.locator('.storefront-footer [data-store-cookie-open]').count(),1);
                assert.equal(await shop.locator('[data-storefront-position=top]').getByText(topText).count(),Number(path === ''));
                assert.equal(await shop.locator('[data-storefront-position=bottom]').getByText(bottomText).count(),Number(path === '/cart'));
                assert.equal(await shop.locator('[data-storefront-position=sidebar]').getByText(sidebarText).count(),Number(path === '/products'));
                assert.equal(await shop.locator('.storefront-content-grid').count(),Number(path === '/products'));
                if (path === '/products') {
                    const grid = shop.locator('.storefront-content-grid');
                    assert.equal(await grid.getAttribute('data-sidebar-side'),'right');
                    const [aside,main] = await Promise.all([grid.locator(':scope > aside').boundingBox(),grid.locator(':scope > main').boundingBox()]);
                    assert.ok(width === 390 ? aside.y > main.y : aside.x > main.x);
                }
                assert.ok(await shop.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1));
            }
        }
        await open(); await click('Настройки'); await click('Ссылка на ShopsBox');
        const credit = page.getByRole('checkbox', {name:'Убрать ссылку на ShopsBox внизу сайта'});
        assert.ok(await credit.isDisabled());
        await frame.locator('.storefront-platform-credit').waitFor();
        const paid = await browser.newContext({viewport:{width:1440,height:960}});
        try {
            await paid.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
            const paidUrl = origin + '/s/' + accounts.b.slug;
            const paidToken = (await (await paid.request.get(origin + '/auth/login/csrf')).json()).token;
            const paidLogin = await paid.request.post(origin + '/auth/login',{ form:{email:accounts.b.email,password:'Workflow-local-2026!',_token:paidToken},maxRedirects:0 });
            assert.ok([302,303].includes(paidLogin.status()));
            assert.doesNotMatch(await (await paid.request.get(paidUrl)).text(), /storefront-platform-credit"/);
            const paidEditor = await paid.newPage();
            await paidEditor.goto(owner+'?legacy=1');
            await paidEditor.locator('[data-appearance-frame].is-ready').waitFor();
            for (const label of ['Настройки','Ссылка на ShopsBox']) {
                await paidEditor.locator('[data-navigation-screen]').getByRole('button',{name:label,exact:true}).click();
            }
            const hide = paidEditor.getByRole('checkbox',{name:'Убрать ссылку на ShopsBox внизу сайта'});
            assert.ok(await hide.isChecked());
            await hide.uncheck();
            await paidEditor.frameLocator('[data-appearance-frame]').locator('.storefront-platform-credit').waitFor();
            await paidEditor.locator('.appearance-actions-top button[name=appearance_action]').click();
            await paidEditor.waitForURL(/saved=1/);
            assert.match(await (await paid.request.get(paidUrl)).text(), /storefront-platform-credit"/);
        } finally { await paid.close(); }
        assert.deepEqual(errors,[]);
        console.log('PASS direct native footer, assigned Top/Sidebar/Bottom, responsive columns, preserved cookie links and style inheritance');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
