const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18103';
assert.match(origin, /^http:\/\/127\.0\.0\.1:\d+$/);
const fixture = JSON.parse(execFileSync('make', ['backend-exec',
    'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml',
    'BACKEND_COMMAND=php tests/Support/catalog-template-fixture.php'], {encoding:'utf8'})).a;
const pageSlug = 'information-check', coreId = 'shopsbox-system-page-content';
const endpoint = origin + '/owner/store/page-editor/' + pageSlug;
const publicUrl = origin + '/s/' + fixture.slug + '/pages/' + pageSlug;
const title = 'Условия обслуживания';
const body = 'Первая строка\n\n<script id="unsafe">Text only</script>\n\n' + 'Обычный текст страницы. '.repeat(280).trimEnd();
const lineEndings = text => text.replace(/\r\n/g, '\n');

(async () => {
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const context = await browser.newContext({viewport:{width:1440,height:1000}});
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        const login = await context.request.post(origin + '/auth/login', {form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});
        assert.ok([302,303].includes(login.status()));
        const page = await context.newPage(), errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(origin + '/owner/store/appearance?legacy=1');
        const editor = page.locator('[data-appearance-editor]');
        const menu = page.locator('[data-navigation-screen]');
        const back = () => page.locator('[data-navigation-back]').click();
        await menu.getByRole('button',{name:'Макет шаблона',exact:true}).click();
        assert.deepEqual(await menu.getByRole('button').allInnerTexts(), ['Сайт','Шапка компьютера','Мобильная шапка','Над содержимым','Боковая колонка','Под содержимым','Подвал','Мини-корзина','Виджет связи']);
        await back();
        await menu.getByRole('button',{name:'Стиль',exact:true}).click();
        assert.equal(await menu.getByRole('button').first().innerText(),'Сменить тематику и стиль');
        await back();
        const csrf = await editor.getAttribute('data-page-editor-token');
        const created = await context.request.post(endpoint, {form:{_token:csrf,action:'save',title:'Проверочная страница',body:''}});
        assert.equal(created.status(),200);
        const original = await created.json();
        const details = async () => (await context.request.get(endpoint)).json();
        const confirmPublication = async (label, action) => {
            await menu.getByRole('button',{name:label,exact:true}).click();
            await page.locator('[data-page-confirm-dialog]').getByRole('button',{name:action,exact:true}).click();
        };
        await menu.getByRole('button',{name:'Информационные страницы',exact:true}).click();
        await confirmPublication('Опубликовать: Проверочная страница','Опубликовать');
        await page.getByText('Перед публикацией заполните текст страницы.',{exact:true}).waitFor();
        assert.equal((await details()).published,false);

        await menu.locator('[data-merchant-page-slug="'+pageSlug+'"]').click();
        const tree = page.locator('[data-page-composition-tree]');
        const core = tree.locator('[data-page-section="'+coreId+'"]');
        const frame = page.frameLocator('[data-appearance-frame]');
        const layout = page.locator('[data-page-layout-editor]');
        const field = layout.locator('[data-layout-field=text]:visible');
        const node = key => core.locator('[data-structure-element="'+coreId+'-'+key+'"] .structure-element-handle');
        const structure = () => page.getByRole('button',{name:'Структура страницы',exact:true}).click();
        await core.waitFor();
        assert.equal(await core.locator('[data-structure-element]').count(),2);
        assert.equal(await page.getByText('Сведения и публикация',{exact:true}).count(),0);
        assert.equal(await core.getByRole('button',{name:/^(Удалить|Копировать|Скрыть)/}).count(),0);
        await node('heading').click();
        assert.equal(await field.inputValue(),original.title);
        await field.fill(title);
        await structure();
        await node('text').click();
        assert.equal(await field.getAttribute('maxlength'),'60000');
        await field.fill(body);
        await frame.getByRole('heading',{name:title,level:1}).waitFor();
        await page.waitForFunction(value => document.querySelector('[data-appearance-frame]').contentDocument?.querySelector('.merchant-document-body')?.textContent === value, body);
        assert.equal(await frame.locator('#unsafe').count(),0);
        assert.equal((await details()).revision,original.revision,'preview must not save');
        await structure();
        for (const [direction,selector] of [['before','.structure-section-insert-before'],['after','.structure-section-insert:not(.structure-section-insert-before)']]) {
            const plus = core.locator(':scope > '+selector); await plus.focus(); await plus.click();
            const state = JSON.parse(await layout.locator('[data-layout-document]').inputValue());
            assert.ok(state.sections.some(section=>section.placement===direction));
        }
        await page.getByRole('button',{name:'Сохранить страницу',exact:true}).click();
        await page.getByText('Черновик сохранён',{exact:true}).waitFor();
        const draft = await details();
        assert.equal(draft.published,false);
        assert.equal(draft.title,title);
        assert.ok(lineEndings(draft.body) === body, 'draft must preserve long copy and paragraphs');
        assert.equal(draft.layout.sections.find(section=>section.id===coreId).rows[0].columns[0].elements[1].text,'');
        assert.equal((await context.request.get(publicUrl)).status(),404);

        await back();
        await confirmPublication('Опубликовать: '+title,'Опубликовать');
        await menu.getByRole('button',{name:'Снять с публикации: '+title,exact:true}).waitFor();
        const publicPage = await context.newPage();
        await publicPage.goto(publicUrl);
        assert.match(await publicPage.title(),new RegExp('^'+title+' - '));
        assert.equal(await publicPage.locator('h1').innerText(),title);
        assert.ok(await publicPage.locator('.merchant-document-body').textContent() === body);
        assert.equal(await publicPage.locator('#unsafe, [data-page-content] .eyebrow').count(),0);
        assert.equal(await publicPage.locator('[data-page-content] [data-layout-element]').count(),2);
        await confirmPublication('Снять с публикации: '+title,'Снять с публикации');
        await menu.getByRole('button',{name:'Опубликовать: '+title,exact:true}).waitFor();
        assert.equal((await context.request.get(publicUrl)).status(),404);
        assert.ok(lineEndings((await details()).body) === body, 'unpublishing must preserve the draft text');
        assert.deepEqual(errors,[]);
        console.log('PASS native information page, title binding, unchanged preview, long escaped body, draft, publish/unpublish and style menu order.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
