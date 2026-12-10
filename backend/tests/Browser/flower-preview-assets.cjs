const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const sharp = require('C:/Users/perms/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/sharp');
const origin = process.env.SHOPSBOX_QA_ORIGIN || 'http://127.0.0.1:18103';
assert.match(origin,/^http:\/\/127\.0\.0\.1:\d+$/,'Preview assets are generated from the isolated local app only');
const styles = JSON.parse(fs.readFileSync(path.resolve(__dirname,'../../resources/storefront-kits/flowers/styles.json'),'utf8')).styles;
(async()=>{
    const browser = await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const context = await browser.newContext({viewport:{width:1280,height:960},deviceScaleFactor:1});
        await context.route('**/*',route=>new URL(route.request().url()).origin===origin && ['GET','HEAD'].includes(route.request().method()) ? route.continue() : route.abort());
        const page = await context.newPage();
        for(const id of Object.keys(styles)) {
            assert.equal((await page.goto(origin+'/templates/demo/flowers--'+id)).status(),200);
            await page.addStyleTag({content:'.template-demo-bar{display:none!important}'});
            await page.evaluate(()=>document.fonts.ready);
            await page.waitForFunction(()=>[...document.images].filter(image=>{const box=image.getBoundingClientRect();return box.width>0&&box.height>0&&box.top<innerHeight&&box.bottom>0;}).every(image=>image.complete&&image.naturalWidth>0));
            await page.waitForTimeout(300);
            const screenshot=await page.screenshot({animations:'disabled'});
            const target=path.resolve(__dirname,'../../public/assets/system-media/kit-previews/flowers/'+id+'.webp');
            await sharp(screenshot).resize(640,480).webp({quality:90}).toFile(target);
            console.log('PASS actual native design preview '+id);
        }
        await context.close();
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
