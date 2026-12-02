const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const qaRoot = 'C:/Users/perms/AppData/Local/ShopsBox/browser-qa';
const { chromium } = require(path.join(qaRoot, 'node_modules/playwright-core'));
const expected = 'https://shopsbox.ru/assets/site/shopsbox-hero-order-workspace.jpg?v=20261202';
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ javaScriptEnabled: false });
        const response = await context.request.get('https://shopsbox.ru/');
        assert.equal(response.status(), 200);
        const html = await response.text();
        const page = await context.newPage();
        await page.route('**/*', route => route.abort());
        await page.setContent(html, { waitUntil: 'domcontentloaded' });
        assert.equal(await page.locator('meta[property="og:image"]').count(), 1);
        assert.equal(await page.locator('meta[property="og:image"]').getAttribute('content'), expected);
        assert.equal(await page.locator('meta[name="twitter:image"]').getAttribute('content'), expected);
        assert.equal(await page.locator('meta[property="og:url"]').getAttribute('content'), 'https://shopsbox.ru/');
        assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'), 'https://shopsbox.ru/');
        const afterBody = await page.locator('body').innerHTML();
        const before = fs.readFileSync(path.join(__dirname, '../../var/social-release-20261202-r1/production-before.html'), 'utf8');
        await page.setContent(before, { waitUntil: 'domcontentloaded' });
        assert.equal(afterBody, await page.locator('body').innerHTML(), 'Homepage content must stay unchanged');
        const image = await context.request.get(expected);
        assert.equal(image.status(), 200);
        assert.ok(image.headers()['content-type'].startsWith('image/jpeg'));
        const original = fs.readFileSync(path.join(__dirname, '../../public/assets/site/shopsbox-hero-order-workspace.jpg'));
        assert.equal(crypto.createHash('sha256').update(await image.body()).digest('hex'), crypto.createHash('sha256').update(original).digest('hex'));
        for (const node of await page.locator('script[type="application/ld+json"]').allTextContents()) JSON.parse(node);
        console.log('PASS production Open Graph and Twitter use the actual homepage banner; image 200/JPEG and exact bytes verified; homepage body unchanged.');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
