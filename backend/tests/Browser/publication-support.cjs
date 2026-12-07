const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const dir=process.argv[2],hash=process.argv[3],cssHash='b3d308a87aefbd751c6418207acb58c7f4fbd094af2391476b7d5dd9767c71a7';
const assets={};for(const[name,sha]of[['lib.js',hash],['lib.css',cssHash]]){assets[name]=fs.readFileSync(path.join(dir,name));assert.equal(crypto.createHash('sha256').update(assets[name]).digest('hex'),sha);}
const docker='C:/Program Files/Docker/Docker/resources/bin/docker.exe',compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml','exec','-T','backend','php'];
const origin='https://shopsbox.ru',backend='http://127.0.0.1:18102',provider='https://sitewidget.ru',question='Я отправил магазин на проверку. Когда ждать публикацию?';
const live=process.env.SITEWIDGET_LIVE_ASSETS==='1';
const required=process.env.SITEWIDGET_REQUIRED_CONTACTS==='1';
(async()=>{
    const ff=process.env.SHOPSBOX_BROWSER==='firefox';const browser=await(ff?firefox:chromium).launch({executablePath:ff?path.resolve(__dirname,'../../var/firefox-1495-qa/firefox/firefox.exe'):'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try{for(const width of process.argv[4]?[Number(process.argv[4])]:ff?[390]:[1440,390,320]){
        const fixture=JSON.parse(execFileSync(docker,[...compose,'tests/Support/publication-hook-fixture.php'],{encoding:'utf8'}));
        const c=await browser.newContext({viewport:{width,height:1000}}),starts=[],sends=[],errors=[];
        await c.routeWebSocket('**',socket=>socket.close());
        await c.route('**/*',async route=>{
            const req=route.request(),u=new URL(req.url());
            if(u.origin===provider){
                if(['/static/lib.js','/static/lib.css'].includes(u.pathname))return live?route.continue():route.fulfill({contentType:u.pathname.endsWith('.js')?'application/javascript':'text/css',body:assets[path.basename(u.pathname)]});
                let body=[];
                if(u.pathname==='/api/configuration')body={domain:['shopsbox.ru'],modules:['support'],position:'right',run:true,theme:'dark',type_tickets:0,text_contacts:''};
                if(u.pathname==='/api/support/state')body={enabled:true,title:'Поддержка',welcome_message:'Чем помочь?',offline_message:'Недоступно',timezone:'UTC',working_hours:'Круглосуточно',keep_widget_open_when_online:false,auto_open_snooze_minutes:30,visitor_form:{ask_name:required,ask_email:required,ask_phone:required},auto_reply:'',polling_interval_seconds:60,limits:{operators:1,entry_points:5,operator_replies_per_day:100,operator_replies_remaining_today:100},entry_points:[{id:7,title:question,description:'Уточните магазин',response_type:'question',priority:1,enabled:true,sort_order:1}]};
                if(u.pathname==='/api/support/conversation/start'){starts.push(req.postDataJSON());body={conversation:{id:123,public_key:14,visitor_id:String(starts[0].visitor_id),status:'open',created_at:'2026-12-07T10:00:00Z',entry_point_id:7,entry_point_title:question,entry_point_response_type:'question',priority:1}};}
                if(u.pathname==='/api/support/message/send'){sends.push(req.postDataJSON());body={message:{id:2,conversation_id:123,public_key:14,sender_type:'visitor',body:question}};}
                if(u.pathname==='/api/support/messages')body={messages:starts.length?[{id:1,conversation_id:123,public_key:14,sender_type:'visitor',sender_id:'visitor',body:question,created_at:'2026-12-07T10:00:00Z'}]:[]};
                return route.fulfill({contentType:'application/json',body:JSON.stringify(body)});
            }
            if(u.origin===origin){
                const response=await route.fetch({url:backend+u.pathname+u.search,headers:await req.allHeaders(),maxRedirects:0});
                if([302,303].includes(response.status())&&response.headers().location){const target=new URL(response.headers().location,origin);assert.equal(target.origin,origin);const cookie=response.headers()['set-cookie'];return route.fulfill({status:200,headers:cookie?{'set-cookie':cookie}:{},contentType:'text/html',body:'<!doctype html><meta http-equiv="refresh" content="0;url='+target.toString().replaceAll('&','&amp;').replaceAll('"','&quot;')+'">'});}
                return route.fulfill({response});
            }
            return route.abort();
        });
        const p=await c.newPage();p.on('pageerror',e=>errors.push(e.message));
        const liveAsset=live?p.waitForResponse(r=>r.url()===provider+'/static/lib.js',{timeout:45000}).then(async response=>crypto.createHash('sha256').update(await response.body()).digest('hex')):null;
        await p.goto(origin+'/auth/login');const cookie=p.locator('[data-cookie-accept]');if(await cookie.isVisible())await cookie.click();
        await p.locator('[name=email]').fill(fixture.email);await p.locator('[name=password]').fill('Workflow-local-2026!');await p.getByRole('button',{name:'Войти',exact:true}).click();await p.waitForURL(origin+'/owner');
        if(liveAsset){await p.waitForFunction(()=>Boolean(window.SiteWidget?.api?.openSupportEntryPoint));assert.equal(await liveAsset,hash,'Actual LIVE provider asset must match approved candidate');}
        await p.goto(origin+'/owner/store/publication');await p.locator('#owner-name').waitFor({state:'visible'});await p.waitForFunction(()=>Boolean(window.SiteWidget?.api?.openSupportEntryPoint));assert.equal(starts.length,0);
        await p.locator('#owner-name').fill('Local owner');await p.locator('#publication-email').fill('local-only@example.test');await p.locator('#publication-phone').fill('+70000000000');await p.locator('[name=terms]').check();
        const token=await p.locator('main input[name=_token]').inputValue();
        const invalid=await c.request.post(backend+'/owner/store/publication',{headers:{cookie:(await c.cookies(origin)).map(v=>v.name+'='+v.value).join('; ')},form:{_token:'invalid',owner_name:'Local owner'}});assert.equal(invalid.status(),403);assert.equal(starts.length,0);
        await p.getByRole('button',{name:'Отправить на публикацию',exact:true}).click();await p.getByRole('heading',{name:'Заявка отправлена на проверку',exact:true}).waitFor();
        if(required){
            const modal=p.getByText('Данные для сохранения диалога',{exact:true}).locator('..');await modal.waitFor({state:'visible'});
            assert.equal(starts.length,0,'Required project contacts must block send until provided');
            await modal.locator('input:not([type=email]):not([type=tel])').fill('QA visitor');await modal.locator('input[type=email]').fill('visitor@example.test');await modal.locator('input[type=tel]').fill('+79991234567');await modal.getByRole('button',{name:'Начать',exact:true}).click();
        }
        await p.waitForFunction(()=>localStorage.getItem('@sg/support-conversation-14')==='123');
        assert.equal(starts.length,1);assert.equal(starts[0].entry_point_id,7);assert.equal(starts[0].message,question);assert.equal(sends.length,0);
        assert.equal(await p.getByText('Данные для сохранения диалога',{exact:true}).count(),0);
        await p.evaluate(()=>{document.dispatchEvent(new Event('smartiusready'));document.dispatchEvent(new Event('smartiusready'));});await p.waitForTimeout(300);assert.equal(starts.length,1);assert.equal(sends.length,0);
        await p.reload();await p.waitForFunction(()=>Boolean(window.SiteWidget?.api?.openSupportEntryPoint));await p.waitForTimeout(500);assert.equal(await p.locator('[data-publication-support-activation]').count(),0);assert.equal(starts.length,1);assert.equal(sends.length,0);
        const duplicate=await c.request.post(backend+'/owner/store/publication',{headers:{cookie:(await c.cookies(origin)).map(v=>v.name+'='+v.value).join('; ')},form:{_token:token,owner_name:'Duplicate'}});assert.equal(duplicate.status(),409);
        await p.reload();await p.waitForTimeout(500);assert.equal(starts.length,1);assert.equal(sends.length,0);
        assert.ok(!JSON.stringify(starts).includes('local-only@example.test'),'Host form contacts are not copied to chat');assert.deepEqual(errors,[]);
        await c.unrouteAll({behavior:'wait'});await c.close();console.log('PASS actual host submission -> quick question once; invalid/duplicate/reload do not send; project contact rules respected; all support POSTs intercepted',width,ff?'Firefox':'Chrome',required?'required contacts':'optional contacts');
    }}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
