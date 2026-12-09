const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin = 'http://127.0.0.1:18103';
const fixture = JSON.parse(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php tests/Support/manual-appearance-save-fixture.php'], { encoding: 'utf8' }));
const output = path.resolve(__dirname, '../../var/header-navigation');
fs.mkdirSync(output, { recursive: true });
const ready = async page => {
    await page.waitForFunction(() => ['Готово', 'Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));
    await page.locator('[data-appearance-frame].is-ready').waitFor();
};

(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
        await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const token = (await (await context.request.get(origin + '/auth/login/csrf')).json()).token;
        await context.request.post(origin + '/auth/login', { form: { email: fixture.email, password: 'Workflow-local-2026!', _token: token }, maxRedirects: 0 });
        const page = await context.newPage(), errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(origin + '/owner/store/appearance'); await ready(page);
        const menu = page.locator('[data-navigation-screen]'), back = page.locator('[data-navigation-back]');
        const heading = page.locator('[data-navigation-title]'), frame = page.frameLocator('[data-appearance-frame]');
        const header = async () => {
            await menu.getByRole('button', { name: 'Макет', exact: true }).click();
            await menu.getByRole('button', { name: 'Шапка', exact: true }).click();
            assert.equal(await heading.innerText(), 'Шапка');
        };
        await header();
        assert.deepEqual(await menu.getByRole('button').allTextContents(), ['Расположение и фон', 'Логотип и название', 'Меню', 'Контакты', 'Кнопки магазина']);
        assert.equal(await page.locator('.appearance-group input:visible').count(), 0);
        await page.screenshot({ path: path.join(output, 'header-menu-1440.png') });
        await menu.getByRole('button', { name: 'Расположение и фон', exact: true }).click();
        assert.ok(await page.locator('[name="chrome[header][layout]"]').isVisible());
        assert.equal(await page.locator('[name="chrome[header][phone_number]"]').isVisible(), false);
        await back.click();
        await menu.getByRole('button', { name: 'Логотип и название', exact: true }).click();
        await page.locator('[name="chrome[header][brand_text]"]').fill('Свободная шапка');
        await page.locator('[name="chrome[header][tagline]"]').fill('Подпись сохранится');
        assert.equal(await page.locator('[name="chrome[header][phone_number]"]').isVisible(), false);
        await back.click();
        await menu.getByRole('button', { name: 'Контакты', exact: true }).click();
        const phone = page.locator('[name="chrome[header][phone_number]"]');
        await phone.fill('+7 (999) 000-11-22');
        await page.locator('[name="chrome[header][show_phone]"][type=checkbox]').check();
        await ready(page);
        assert.equal(await frame.locator('.storefront-menu .chrome-phone').count(), 0);
        assert.equal(await frame.locator('.chrome-header-contacts .chrome-phone').innerText(), '+7 (999) 000-11-22');
        await page.screenshot({ path: path.join(output, 'contacts-1440.png') });
        await back.click(); await menu.getByRole('button', { name: 'Меню', exact: true }).click();
        const links = page.locator('[data-chrome-links=header]');
        assert.equal(await links.locator('[data-link-open]:visible').count(), 2);
        assert.equal(await links.locator('input:visible').count(), 0);
        await links.getByRole('button', { name: 'Главная', exact: true }).click();
        await links.locator('.is-editing [data-link-field=label]').fill('Начало');
        await links.locator('.is-editing [data-link-down]').click();
        await back.click();
        assert.deepEqual(await links.locator('[data-link-open]:visible').allTextContents(), ['Каталог', 'Начало']);
        await links.locator('[data-link-add]').click();
        await links.locator('.is-editing [data-link-field=label]').fill('Связаться');
        await links.locator('.is-editing [data-link-field=type]').selectOption('url');
        await links.locator('.is-editing [data-link-field=target]').fill('#contacts');
        await back.click();
        await links.getByRole('button', { name: 'Связаться', exact: true }).click();
        await links.locator('.is-editing [data-link-remove]').click();
        assert.equal(await links.locator('[data-link-open]:visible').count(), 2);
        await links.getByRole('button', { name: 'Начало', exact: true }).click();
        await links.locator('.is-editing [data-link-field=label]').fill('');
        await back.click();
        await page.locator('button[name=appearance_action][value=publish]').first().click();
        assert.ok(await links.locator('.is-editing [data-link-field=label]').isVisible(), 'invalid hidden link opens its own panel');
        await links.locator('.is-editing [data-link-field=label]').fill('Начало');
        await page.screenshot({ path: path.join(output, 'menu-item-1440.png') });
        await back.click(); await back.click();
        await menu.getByRole('button', { name: 'Кнопки магазина', exact: true }).click();
        assert.ok(await page.locator('[name="chrome[header][show_cart]"][type=checkbox]').isVisible());
        assert.equal(await phone.isVisible(), false);
        await page.locator('[data-header-cart-settings]').click();
        assert.equal(await heading.innerText(), 'Корзина');
        await page.locator('button[name=appearance_action][value=publish]').first().click();
        await page.waitForURL(/saved=1/); await ready(page);
        await header(); await menu.getByRole('button', { name: 'Логотип и название', exact: true }).click();
        assert.equal(await page.locator('[name="chrome[header][brand_text]"]').inputValue(), 'Свободная шапка');
        assert.equal(await page.locator('[name="chrome[header][tagline]"]').inputValue(), 'Подпись сохранится');
        await back.click(); await menu.getByRole('button', { name: 'Контакты', exact: true }).click();
        assert.equal(await phone.inputValue(), '+7 (999) 000-11-22');
        for (const width of [390, 320]) {
            await page.setViewportSize({ width, height: 900 });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await page.screenshot({ path: path.join(output, 'contacts-' + width + '.png') });
        }
        const publicPage = await context.newPage();
        for (const width of [1440, 390, 320, 1440]) {
            await publicPage.setViewportSize({ width, height: 950 });
            await publicPage.goto(origin + '/s/' + fixture.slug);
            await publicPage.locator('.chrome-header-contacts .chrome-phone').waitFor();
            assert.equal(await publicPage.locator('.storefront-menu .chrome-phone').count(), 0);
            assert.ok(await publicPage.locator('.chrome-header-contacts .chrome-phone').isVisible());
            assert.ok(await publicPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            const nav = await publicPage.locator('.storefront-header').evaluate(node => ({ collapsed: node.classList.contains('is-collapsed-menu'), width: node.getBoundingClientRect().width }));
            if (width <= 390) {
                assert.equal(nav.collapsed, true);
                await publicPage.locator('[data-responsive-menu-toggle]').click();
                await publicPage.locator('.chrome-menu-close').waitFor({ state: 'visible' });
                assert.ok(await publicPage.locator('.storefront-menu').getByRole('link', { name: 'Начало', exact: true }).isVisible());
                await publicPage.keyboard.press('Escape');
            } else assert.equal(nav.collapsed, false);
            await publicPage.screenshot({ path: path.join(output, 'public-' + width + '.png') });
        }
        await page.setViewportSize({ width: 1440, height: 1000 });
        await page.goto(origin + '/owner/store/appearance'); await ready(page);
        await menu.getByRole('button', { name: 'Меню', exact: true }).click();
        await menu.getByRole('button', { name: 'Меню подвала', exact: true }).click();
        const footerLinks = page.locator('[data-chrome-links=footer]');
        assert.equal(await footerLinks.locator('input:visible').count(), 0);
        if (await footerLinks.locator('[data-link-open]:visible').count() === 0) {
            await footerLinks.locator('[data-link-add]').click();
            await footerLinks.locator('.is-editing [data-link-field=label]').fill('Каталог внизу');
            await back.click();
        }
        await footerLinks.locator('[data-link-open]').first().click();
        assert.ok(await footerLinks.locator('.is-editing [data-link-field=label]').isVisible());
        await back.click(); await back.click(); await back.click();
        await header(); await menu.getByRole('button', { name: 'Меню', exact: true }).click();
        while (await links.locator('[data-link-open]:visible').count()) {
            await links.locator('[data-link-open]:visible').first().click();
            await links.locator('.is-editing [data-link-remove]').click();
        }
        await back.click(); await menu.getByRole('button', { name: 'Расположение и фон', exact: true }).click();
        await page.locator('[name="chrome[header][layout]"]').selectOption('stacked');
        await page.locator('button[name=appearance_action][value=publish]').first().click();
        await page.waitForURL(/saved=1/); await ready(page);
        const guest = await browser.newContext();
        await guest.route('**/*', route => new URL(route.request().url()).origin === origin && route.request().method() === 'GET' ? route.continue() : route.abort());
        const emptyMenu = await guest.newPage();
        for (const width of [1440, 320]) {
            await emptyMenu.setViewportSize({ width, height: 950 });
            await emptyMenu.goto(origin + '/s/' + fixture.slug);
            await emptyMenu.waitForFunction(() => document.querySelector('.storefront-header').classList.contains('has-no-store-menu'));
            assert.equal(await emptyMenu.locator('.storefront-menu a').count(), 0);
            assert.equal(await emptyMenu.locator('[data-responsive-menu-toggle]').isVisible(), false);
            assert.ok(await emptyMenu.locator('.chrome-phone').isVisible());
            assert.ok(await emptyMenu.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        }
        await guest.close();
        assert.deepEqual(errors, []);
        await context.close();
        console.log('PASS header subpanels, focused header/footer menu-item editing/add/reorder/delete/validation, manual save, separate contacts, responsive drawer and empty/stacked menu');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
