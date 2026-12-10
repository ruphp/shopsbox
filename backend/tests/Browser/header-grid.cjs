const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {resolve} = require('node:path');
const {chromium, firefox} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18103';
assert.match(origin, /^http:\/\/127\.0\.0\.1:\d+$/);
const fixture = JSON.parse(execFileSync('make', ['backend-exec',
    'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml',
    'BACKEND_COMMAND=php tests/Support/catalog-template-fixture.php'], {encoding:'utf8'})).a;

(async () => {
    const useFirefox = process.env.SHOPSBOX_QA_BROWSER === 'firefox';
    const browser = await (useFirefox ? firefox : chromium).launch({executablePath:useFirefox ? resolve(__dirname,'../../var/firefox-1495-qa/firefox/firefox.exe') : 'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const context = await browser.newContext({viewport:{width:1440,height:960}});
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        const login = await context.request.post(origin + '/auth/login',{form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});
        assert.ok([302,303].includes(login.status()));
        const editor = await context.newPage(), errors = [];
        editor.on('pageerror', e => errors.push(e.stack));
        await editor.goto(origin+'/owner/store/appearance?legacy=1');
        await editor.locator('[data-appearance-frame].is-ready').waitFor();
        const tree = editor.locator('[data-navigation-screen]');
        const click = name => tree.getByRole('button',{name,exact:true}).click();
        const back = () => editor.locator('[data-navigation-back]').click();
        const documentState = async () => JSON.parse(await editor.locator('[data-layout-document]').inputValue());
        const grid = device => editor.frameLocator('[data-appearance-frame]').locator('[data-position-surface="header-'+device+'-grid"]');
        const row = rank => tree.locator('[data-structure-row]').nth(rank);
        const add = async (rank, columnRank, type) => {
            const column = row(rank).locator('[data-structure-column]').nth(columnRank);
            const plus = column.locator(':scope > .structure-insert');
            await plus.focus(); await plus.click();
            await editor.locator('[data-layout-element-dialog]').getByRole('heading',{name:'Модули шапки'}).waitFor();
            await editor.locator('[data-layout-add-type="'+type+'"]:visible').click();
        };
        const setPreset = async (rank, value) => {
            const handle = row(rank).locator('.structure-row-handle');
            await handle.focus(); await handle.click();
            await editor.locator('[data-layout-field=preset]:visible').selectOption(value);
            await back();
        };
        const verifyGrid = async (device, widths) => {
            const sections = (await documentState()).sections.filter(section => section.surface === 'header-'+device+'-grid');
            assert.equal(sections.length,1);
            assert.deepEqual(sections[0].rows.map(row=>row.columns.map(col=>col.span)),widths);
            assert.equal(await tree.locator('.structure-section-insert,.structure-empty-section').count(),0);
            assert.equal(await editor.locator('.navigation-header-library button').count(),0);
            return sections[0];
        };
        await click('Макет шаблона'); await click('Шапка компьютера');
        await editor.getByRole('button',{name:'Собрать шапку',exact:true}).click();
        assert.equal(await tree.locator('.header-grid-choice').count(),12);
        await tree.locator('.header-grid-choices').screenshot({path:resolve(__dirname,'../../var/header-grid-picker.png')});
        await click('Широкий центр');
        const empty = await verifyGrid('desktop',[[3,6,3]]);
        assert.ok(empty.rows.every(row=>row.columns.every(col=>col.elements.length===0)));
        await add(0,0,'header_logo'); await add(0,1,'header_search'); await add(0,2,'header_cart');
        await grid('desktop').locator('summary[aria-label^="Корзина"]').waitFor();
        const insert = row(0).locator('.structure-add-row');
        await row(0).locator('.navigation-tree-columns').hover();
        await insert.click(); await setPreset(1,'two');
        await add(1,0,'header_menu');
        await grid('desktop').locator('.chrome-position-links').waitFor();
        await verifyGrid('desktop',[[3,6,3],[6,6]]);
        assert.equal(await tree.locator('.structure-element-handle').filter({hasText:'Мини-корзина'}).count(),1);
        await back();
        await editor.locator('[name="chrome[header][positions][desktop][search_view]"]').selectOption('input');
        await back(); await click('Мобильная шапка');
        await editor.getByRole('button',{name:'Собрать шапку',exact:true}).click();
        await click('С нуля'); await setPreset(0,'wideCenter');
        await add(0,0,'header_logo'); await add(0,1,'header_menu'); await add(0,2,'header_cart');
        await grid('mobile').locator('summary[aria-label^="Корзина"]').waitFor();
        await verifyGrid('mobile',[[3,6,3]]);
        await back();
        await editor.locator('[data-edit-header-position=header-mobile-dialog]').click();
        await click('Добавить секцию');
        await add(0,0,'button');
        await row(0).locator('.structure-element-handle').click();
        await editor.locator('[data-layout-field=label]:visible').fill('Позвонить в магазин');
        await editor.locator('[data-layout-field=url]:visible').fill('tel:+79001112233');
        await editor.locator('[data-navigation-node-tabs]').getByRole('tab',{name:'Настройки',exact:true}).click();
        await editor.locator('[data-layout-field=style]:visible').selectOption('link');
        await back();
        await add(0,0,'contacts');
        await row(0).locator('.structure-element-handle').filter({hasText:'Контакты магазина'}).click();
        await editor.getByRole('button',{name:'Добавить номер телефона',exact:true}).click();
        await editor.locator('[data-layout-field=extra_phone]:visible').fill('+7 (900) 444-55-66');
        await editor.locator('[data-navigation-node-tabs]').getByRole('tab',{name:'Настройки',exact:true}).click();
        const contactGap = editor.locator('[data-layout-field=contact_gap]:visible');
        await contactGap.fill('3'); await contactGap.press('Tab');
        await editor.locator('.appearance-actions-top button[name=appearance_action]').click();
        await editor.waitForURL(/saved=1/);

        const shop = await context.newPage();
        shop.on('pageerror', e => errors.push(e.stack));
        const demo = origin+'/s/'+fixture.slug;
        await shop.goto(demo);
        const cookie = shop.locator('[data-cookie-necessary]');
        if (await cookie.isVisible()) await cookie.click();
        for (const [width,device,rowCount] of [[1440,'desktop',2],[390,'mobile',1],[320,'mobile',1],[1280,'desktop',2]]) {
            await shop.setViewportSize({width,height:960});
            const header = shop.locator('[data-positioned-scheme=grid][data-positioned-device='+device+']');
            const active = header.locator('.chrome-header-grid > [data-position-surface]');
            await active.locator('.brand').waitFor();
            const cells = active.locator('[data-layout-row]').first().locator('[data-layout-column]');
            const [left,center,right] = await Promise.all((await cells.all()).map(el=>el.boundingBox()));
            assert.ok(left.x < center.x && center.x < right.x && center.width > left.width * 1.8);
            assert.equal(await active.locator('[data-layout-row]').count(),rowCount);
            assert.equal(await active.locator('[data-header-cart]').count(),1);
            assert.equal(await active.locator('input[type=search]:visible').count(),Number(device === 'desktop'));
            assert.ok(await shop.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1));
            if (width === 1440 || width === 390) await header.screenshot({path:resolve(__dirname,'../../var/header-grid-'+device+'.png')});
            if (device === 'mobile') {
                assert.equal(await active.locator('.chrome-position-links').count(),0);
                const toggle = active.getByRole('button',{name:'Открыть меню',exact:true});
                await toggle.click();
                const panel = header.locator('[data-responsive-menu]');
                await panel.locator('.chrome-position-links a').first().waitFor();
                assert.equal(await panel.getByRole('link',{name:'Позвонить в магазин'}).getAttribute('href'),'tel:+79001112233');
                const contacts = panel.locator('.layout-contacts address');
                assert.equal(await contacts.getByRole('link',{name:'+7 (900) 444-55-66'}).getAttribute('href'),'tel:+79004445566');
                assert.equal(await contacts.evaluate(node=>getComputedStyle(node).gap),'3px');
                await shop.keyboard.press('Escape');
                assert.equal(await toggle.getAttribute('aria-expanded'),'false');
            }
        }
        assert.deepEqual(errors,[]);
        console.log('PASS empty header presets, from scratch, one section per device, editable widths and rows, native modules, save and mobile rendering');
        console.log('Local demo: '+demo);
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
