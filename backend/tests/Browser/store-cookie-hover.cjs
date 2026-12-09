const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='http://127.0.0.1:18103';
const compose='docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml';
const php=command=>execFileSync('make',['backend-exec','COMPOSE='+compose,'BACKEND_COMMAND=php '+command],{encoding:'utf8'}).trim();
const fixture=JSON.parse(php('tests/Support/lead-forms-fixture.php'));
const styles=JSON.parse(php('tests/Support/lead-forms-probe.php styles '+fixture.a.store));
const out=path.resolve(__dirname,'../../var/lead-forms/cookie-hover');
fs.mkdirSync(out,{recursive:true});

async function contrast(button) {
    return button.evaluate(node=>{
        const rgba=value=>{
            const canvas=document.createElement('canvas');canvas.width=canvas.height=1;
            const ctx=canvas.getContext('2d');ctx.fillStyle=value;ctx.fillRect(0,0,1,1);
            return [...ctx.getImageData(0,0,1,1).data];
        };
        const style=getComputedStyle(node),surface=rgba(getComputedStyle(node.closest('[data-store-cookie-banner],.storefront-shell')).backgroundColor);
        const background=rgba(style.backgroundColor),alpha=background[3]/255;
        const blended=background.slice(0,3).map((value,index)=>value*alpha+surface[index]*(1-alpha));
        const luminance=color=>color.slice(0,3).map(v=>{v/=255;return v<=0.04045?v/12.92:((v+0.055)/1.055)**2.4;}).reduce((sum,v,index)=>sum+v*[0.2126,0.7152,0.0722][index],0);
        const values=[luminance(rgba(style.color)),luminance(blended)].sort((a,b)=>a-b);
        return {ratio:(values[1]+0.05)/(values[0]+0.05),outline:style.outlineStyle,color:style.color,background:style.backgroundColor};
    });
}

(async()=>{
    const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try {
        const context=await browser.newContext({reducedMotion:'reduce'});
        await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
        const page=await context.newPage();
        const errors=[];page.on('pageerror',error=>errors.push(error.message));
        await page.goto(origin+'/s/'+fixture.a.slug);
        const banner=page.locator('[data-store-cookie-banner]');
        await banner.waitFor({state:'visible'});
        for(const width of [1440,390,320]) {
            await page.setViewportSize({width,height:900});
            for(const [key,preset] of Object.entries(styles)) {
                await banner.evaluate((node,preset)=>{
                    const tokens=preset.design_tokens;
                    for(const [name,value] of Object.entries({'accent':preset.primary_color,'button-text':preset.button_text_color,'surface':tokens.surface_color,'text':tokens.text_color,'border':tokens.border_color})) node.style.setProperty('--cookie-'+name,value);
                },preset);
                for(const selector of ['[data-cookie-necessary]','[data-cookie-accept]']) {
                const button=banner.locator(selector);
                    await page.mouse.move(0,0);await button.evaluate(node=>node.blur());
                    assert.ok((await contrast(button)).ratio>=4.5,key+' normal '+selector);
                    await button.hover();
                    const hover=await contrast(button);
                    assert.ok(hover.ratio>=4.5,key+' hover '+selector+' '+JSON.stringify(hover));
                    await page.mouse.move(0,0);await button.focus();
                    const focus=await contrast(button);
                    assert.ok(focus.ratio>=4.5,key+' focus '+selector);
                    assert.notEqual(focus.outline,'none');
                    assert.ok(await button.evaluate(node=>node.scrollWidth<=node.clientWidth),'button content fits '+key+' '+width+' '+selector);
                    await button.evaluate(node=>node.blur());
                }
                const send=page.locator('.store-lead-form button').first();
                await send.evaluate((node,preset)=>{
                    const shell=node.closest('.storefront-shell');
                    shell.style.setProperty('--storefront-accent',preset.primary_color);
                    shell.style.setProperty('--storefront-button-text',preset.button_text_color);
                },preset);
                await page.mouse.move(0,0);
                const before=await send.evaluate(node=>getComputedStyle(node).backgroundColor);
                assert.ok((await contrast(send)).ratio>=4.5,'form normal contrast '+key);
                await send.hover();
                const after=await send.evaluate(node=>getComputedStyle(node).backgroundColor);
                assert.notEqual(after,before,'form hover changes '+key);
                assert.ok((await contrast(send)).ratio>=4.5,'form hover contrast '+key);
                await send.focus();
                assert.notEqual(await send.evaluate(node=>getComputedStyle(node).outlineStyle),'none','form keyboard focus '+key);
                await send.evaluate(node=>node.blur());
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'overflow '+width+' '+key);
                if(['sage','mint-night'].includes(key)) {
                    await banner.locator('[data-cookie-necessary]').hover();
                    await banner.screenshot({path:path.join(out,key+'-'+width+'.png')});
                }
            }
            console.log('PASS cookie fit/contrast and form hover/focus for '+Object.keys(styles).length+' presets at '+width+'px');
        }
        await page.emulateMedia({reducedMotion:'no-preference'});
        const send=page.locator('.store-lead-form button').first();
        await send.hover();
        await page.waitForFunction(()=>{
            const value=getComputedStyle(document.querySelector('.store-lead-form button')).transform;
            return value!=='none' && new DOMMatrixReadOnly(value).m42<=-0.9;
        });
        const hoverColor=await send.evaluate(node=>getComputedStyle(node).backgroundColor);
        await page.mouse.down();
        await page.waitForFunction(color=>getComputedStyle(document.querySelector('.store-lead-form button')).backgroundColor!==color,hoverColor);
        await page.mouse.move(0,0);await page.mouse.up();
        await page.emulateMedia({reducedMotion:'reduce'});await send.hover();
        assert.equal(await send.evaluate(node=>getComputedStyle(node).transform),'none');
        console.log('PASS form press/motion and reduced-motion behavior');
        assert.deepEqual(errors,[]);
        await context.close();
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
