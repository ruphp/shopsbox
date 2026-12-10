const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18103';
assert.match(origin, /^http:\/\/127\.0\.0\.1:\d+$/);
const fixture = JSON.parse(execFileSync('make', ['backend-exec',
    'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml',
    'BACKEND_COMMAND=php tests/Support/catalog-template-fixture.php'], {encoding:'utf8'})).a;
const owner = origin + '/owner/store/appearance';
const base = origin + '/s/' + fixture.slug;
const footerText = 'Раздел подвала из конструктора';

(async () => {
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const context = await browser.newContext({viewport:{width:1440,height:960}});
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        const login = await context.request.post(origin + '/auth/login', {form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});
        assert.ok([302,303].includes(login.status()));
        const page = await context.newPage(), errors = [];
        page.on('pageerror', e => errors.push(e.message));
        const menu = page.locator('[data-navigation-screen]');
        const frame = page.frameLocator('[data-appearance-frame]');
        const header = frame.locator('.storefront-header');
        const section = frame.locator('.storefront-footer [data-layout-section]');
        const click = name => menu.getByRole('button',{name,exact:true}).click();
        const back = () => page.locator('[data-navigation-back]').click();
        const open = async () => { await page.goto(owner + '?legacy=1'); await page.locator('[data-appearance-frame].is-ready').waitFor(); };
        const save = async () => {
            await page.locator('.appearance-actions-top button[name=appearance_action]').click();
            await page.waitForURL(/saved=1/);
        };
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
        await click('Шапка компьютера'); await click('Расположение и фон');
        await page.locator('select[name="chrome[header][layout]"]').selectOption('centered');
        await page.locator('input[type=checkbox][name="chrome[header][sticky]"]').uncheck();
        await back(); await back(); await click('Мобильная шапка');
        await page.locator('[data-preview-device="mobile"][aria-pressed=true]').waitFor();
        await page.locator('select[name="chrome[header][mobile_layout]"]').selectOption('compact');
        await page.locator('select[name="chrome[header][mobile_sticky]"]').selectOption('sticky');
        await page.locator('input[name="chrome[header][mobile_logo_height]"]').fill('32');
        await frame.locator('.storefront-header.chrome-centered[data-mobile-layout=compact][data-mobile-sticky=sticky]').waitFor();
        assert.equal(await header.evaluate(el=>getComputedStyle(el).position),'sticky');
        assert.equal(await header.locator('.storefront-logo').evaluate(el=>getComputedStyle(el).height),'32px');
        await back(); await click('Подвал');
        assert.equal(await page.locator('[data-preview-surface]').inputValue(),'footer');
        await click('Добавить секцию');
        const plus = menu.locator('[data-structure-column] > .structure-insert');
        await plus.focus(); await plus.click();
        const picker = page.locator('[data-layout-element-dialog]');
        assert.equal(await picker.locator('[data-layout-add-type=catalog], [data-layout-add-type=products]').count(),0);
        await picker.locator('[data-layout-add-type=text]').click();
        await menu.locator('[data-structure-element] .structure-element-handle').click();
        await page.locator('[data-layout-field=text]:visible').fill(footerText);
        await back(); await click('Настройки подвала');
        await page.locator('select[name="chrome[footer][layout]"]').selectOption('sections');
        await section.getByText(footerText,{exact:true}).waitFor();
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
                assert.ok(await shop.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1));
            }
        }
        assert.deepEqual(errors,[]);
        console.log('PASS desktop/mobile header isolation, shared native footer, preserved cookie links, style override and reset, desktop/mobile storefronts');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
