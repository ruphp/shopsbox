const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const sharp = require('C:/Users/perms/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/sharp');
const { chromium } = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const hash = buffer => crypto.createHash('sha256').update(buffer).digest('hex');
async function run() {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const context = await browser.newContext({ javaScriptEnabled: false });
        const page = await context.newPage();
        await page.route('**/*', route => new URL(route.request().url()).hostname === 'shopsbox.ru' ? route.continue() : route.abort());
        assert.equal((await page.goto('https://shopsbox.ru/')).status(), 200);
        assert.equal(await page.locator('link[rel=icon][sizes="96x96"]').getAttribute('href'), '/assets/brand/shopsbox-favicon-v4-96.png');
        assert.equal(await page.locator('link[rel=icon][type="image/svg+xml"]').count(), 0);
        for (const size of [16, 32, 48, 64, 96, 180, 192, 256, 512]) {
            const response = await context.request.get('https://shopsbox.ru/assets/brand/shopsbox-favicon-v4-' + size + '.png');
            assert.equal(response.status(), 200);
            const bytes = await response.body();
            const meta = await sharp(bytes).metadata();
            assert.equal(meta.width, size);
            assert.equal(meta.height, size);
            assert.ok(meta.hasAlpha);
            const pixels = await sharp(bytes).ensureAlpha().raw().toBuffer();
            assert.equal(pixels[3], 0, 'Transparent corner required');
            assert.ok(pixels.filter((_, i) => i % 4 === 3 && pixels[i] > 200).length > size * size / 4, 'Nonblank icon required');
            assert.equal(hash(bytes), hash(fs.readFileSync(path.join(__dirname, '../../public/assets/brand/shopsbox-favicon-v4-' + size + '.png'))));
        }
        const ico = await context.request.get('https://shopsbox.ru/favicon.ico');
        assert.equal(ico.status(), 200);
        assert.equal((await ico.body()).readUInt16LE(2), 1);
        assert.equal((await ico.body()).readUInt16LE(4), 6);
        const manifest = await (await context.request.get('https://shopsbox.ru/site.webmanifest')).json();
        assert.deepEqual(manifest.icons.map(icon => icon.src), ['/assets/brand/shopsbox-favicon-v4-192.png', '/assets/brand/shopsbox-favicon-v4-512.png']);
        const logo = await context.request.get('https://shopsbox.ru/assets/brand/shopsbox-logo-header.png');
        assert.equal(hash(await logo.body()), hash(fs.readFileSync(path.join(__dirname, '../../public/assets/brand/shopsbox-logo-header.png'))));
        console.log('PASS production favicon v4 PNG dimensions, genuine alpha, nonblank pixels, exact file hashes, six-frame ICO, manifest, 96px search link and unchanged header logo.');
    } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
