const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const dir=process.argv[2],hash=process.argv[3],cssHash='b3d308a87aefbd751c6418207acb58c7f4fbd094af2391476b7d5dd9767c71a7';
const assets={};for(const[name,sha]of[['lib.js',hash],['lib.css',cssHash]]){assets[name]=fs.readFileSync(path.join(dir,name));assert.equal(crypto.createHash('sha256').update(assets[name]).digest('hex'),sha);}
const docker='C:/Program Files/Docker/Docker/resources/bin/docker.exe',compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml','exec','-T','backend','php'];
const origin='https://shopsbox.ru',backend='http://127.0.0.1:18102',provider='https://sitewidget.ru',question='Я отправил магазин на проверку. Когда ждать публикацию?';
const live=process.env.SITEWIDGET_LIVE_ASSETS==='1';
const required=process.env.SITEWIDGET_REQUIRED_CONTACTS==='1';
const withIntro=process.env.SHOPSBOX_TEST_OVERVIEW==='1';
const overviewFixture=withIntro?JSON.parse(fs.readFileSync(process.env.SITEWIDGET_OVERVIEW_FIXTURE||path.join(dir,'existing5-navigation-v3.fixture.json'),'utf8')):[];
const withInvitation=withIntro&&overviewFixture[0]?.invitation_enabled===true;
const declineInvitation=process.env.SHOPSBOX_INVITATION_ACTION==='decline';
const launchFixture=withIntro?JSON.parse(fs.readFileSync('C:/Users/perms/Documents/Smguide/outputs/interactive-onboarding-20261206/overview-only.fixture.json','utf8')):[];
(async()=>{
    const ff=process.env.SHOPSBOX_BROWSER==='firefox';const browser=await(ff?firefox:chromium).launch({executablePath:ff?path.resolve(__dirname,'../../var/firefox-1495-qa/firefox/firefox.exe'):'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
    try{for(const width of process.argv[4]?[Number(process.argv[4])]:ff?[390]:[1440,390,320]){
        const fixture=JSON.parse(execFileSync(docker,[...compose,'tests/Support/publication-hook-fixture.php'],{encoding:'utf8'}));
        const height=Number(process.env.SHOPSBOX_QA_HEIGHT)||1000;
        const c=await browser.newContext({viewport:{width,height}}),starts=[],sends=[],errors=[];
        if(withIntro)await c.addInitScript(()=>{document.addEventListener('smartiusready',()=>{window.__introOrder=[];const api=window.SiteWidget.api;if(api?.on){api.on('supportEntryPointSent',()=>window.__introOrder.push('sent'));api.on('beforeStep',({tourId,stepId})=>{if(tourId===5)window.__introOrder.push('step'+stepId);});}});});
        await c.routeWebSocket('**',socket=>socket.close());
        await c.route('**/*',async route=>{
            const req=route.request(),u=new URL(req.url());
            if(u.origin===provider){
                if(['/static/lib.js','/static/lib.css'].includes(u.pathname))return live?route.continue():route.fulfill({contentType:u.pathname.endsWith('.js')?'application/javascript':'text/css',body:assets[path.basename(u.pathname)]});
                let body=[];
                if(u.pathname==='/api/configuration')body={domain:['shopsbox.ru'],modules:withIntro?['support','onboarding']:['support'],position:'right',run:true,theme:'dark',type_tickets:0,text_contacts:''};
                if(withIntro&&u.pathname==='/api/onboardings')body=u.searchParams.get('pathname')==='/owner'?launchFixture:[];
                if(withIntro&&u.pathname==='/api/tooltip')body=u.searchParams.get('id')==='5'?overviewFixture:launchFixture;
                if(u.pathname==='/api/onboarding_log')body={ok:true};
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
        const liveAsset=live?p.waitForResponse(r=>new URL(r.url()).origin===provider&&new URL(r.url()).pathname==='/static/lib.js',{timeout:45000}).then(async response=>crypto.createHash('sha256').update(await response.body()).digest('hex')):null;
        await p.goto(origin+'/auth/login');const cookie=p.locator('[data-cookie-accept]');if(await cookie.isVisible())await cookie.click();
        await p.locator('[name=email]').fill(fixture.email);await p.locator('[name=password]').fill('Workflow-local-2026!');await p.getByRole('button',{name:'Войти',exact:true}).click();await p.waitForURL(origin+'/owner');
        if(liveAsset){await p.waitForFunction(()=>Boolean(window.SiteWidget?.api?.openSupportEntryPoint));assert.equal(await liveAsset,hash,'Actual LIVE provider asset must match approved candidate');}
        await p.goto(origin+'/owner/store/publication');await p.locator('#owner-name').waitFor({state:'visible'});await p.waitForFunction(()=>Boolean(window.SiteWidget?.api?.openSupportEntryPoint));assert.equal(starts.length,0);
        await p.locator('#owner-name').fill('Local owner');await p.locator('#publication-email').fill('local-only@example.test');await p.locator('#publication-phone').fill('+70000000000');await p.locator('[name=terms]').check();
        const token=await p.locator('main input[name=_token]').inputValue();
        const invalid=await c.request.post(backend+'/owner/store/publication',{headers:{cookie:(await c.cookies(origin)).map(v=>v.name+'='+v.value).join('; ')},form:{_token:'invalid',owner_name:'Local owner'}});assert.equal(invalid.status(),403);assert.equal(starts.length,0);
        await p.getByRole('button',{name:'Отправить на публикацию',exact:true}).click();await p.getByText('Магазин отправлен на модерацию',{exact:true}).waitFor();
        if(withIntro){await p.getByText('4 из 4',{exact:true}).waitFor();assert.equal(await p.locator('.launch-guide').count(),1);}
        if(required){
            const modal=p.getByText('Данные для сохранения диалога',{exact:true}).locator('..');await modal.waitFor({state:'visible'});
            assert.equal(starts.length,0,'Required project contacts must block send until provided');
            await modal.locator('input:not([type=email]):not([type=tel])').fill('QA visitor');await modal.locator('input[type=email]').fill('visitor@example.test');await modal.locator('input[type=tel]').fill('+79991234567');await modal.getByRole('button',{name:'Начать',exact:true}).click();
        }
        await p.waitForFunction(()=>localStorage.getItem('@sg/support-conversation-14:'+window.SiteWidget.supportContext)==='123');
        assert.equal(starts.length,1);assert.equal(starts[0].entry_point_id,7);assert.equal(starts[0].message,question);assert.equal(sends.length,0);
        assert.equal(await p.getByText('Данные для сохранения диалога',{exact:true}).count(),0);
        const finishOverview=async()=>{for(const step of overviewFixture[0].data[0].content){const card=p.locator('[data-sitewidget-onboarding-step="'+step.id+'"]');await card.waitFor({state:'visible'});const a=await card.boundingBox(),b=await p.locator(step.selector).boundingBox();assert.ok(a&&b&&a.y>=0&&a.y+a.height<=height);assert.ok(a.y+a.height<=b.y||a.y>=b.y+b.height||a.x+a.width<=b.x||a.x>=b.x+b.width,'Overview tour does not cover target '+step.id);await card.getByRole('button').filter({hasText:/Далее|Завершить|Готово/}).first().click();}await p.waitForTimeout(200);assert.equal(await p.locator('[data-sitewidget-onboarding-step]').count(),0);};
        if(withIntro){
            assert.equal((await p.evaluate(()=>window.__introOrder))[0],'sent','Server-acknowledged question precedes tour');
            if(withInvitation){await p.getByText(overviewFixture[0].invitation_text,{exact:true}).waitFor();assert.equal(await p.locator('[data-sitewidget-onboarding-step]').count(),0);await p.getByRole('button',{name:declineInvitation?'Не сейчас':'Начать',exact:true}).click();}
            if(!declineInvitation)await finishOverview();else assert.equal(await p.locator('[data-sitewidget-onboarding-step]').count(),0);
        }
        await p.evaluate(()=>{document.dispatchEvent(new Event('smartiusready'));document.dispatchEvent(new Event('smartiusready'));});await p.waitForTimeout(300);assert.equal(starts.length,1);assert.equal(sends.length,0);
        await p.reload();await p.waitForFunction(()=>Boolean(window.SiteWidget?.api?.openSupportEntryPoint));await p.waitForTimeout(500);assert.equal(await p.locator('[data-publication-support-activation]').count(),0);assert.equal(starts.length,1);assert.equal(sends.length,0);
        if(withIntro){assert.equal(await p.locator('[data-owner-overview-intro]').count(),0);assert.equal(await p.locator('.launch-guide').count(),0);await p.getByRole('heading',{name:'Показатели магазина',exact:true}).waitFor();assert.equal(await p.locator('[data-sitewidget-onboarding-step]').count(),0);}
        if(withInvitation&&declineInvitation){assert.equal(await p.getByText(overviewFixture[0].invitation_text,{exact:true}).count(),0);await p.locator('[data-owner-help-tour="5"]').click();await finishOverview();assert.equal(await p.getByText(overviewFixture[0].invitation_text,{exact:true}).count(),0);}
        const duplicate=await c.request.post(backend+'/owner/store/publication',{headers:{cookie:(await c.cookies(origin)).map(v=>v.name+'='+v.value).join('; ')},form:{_token:token,owner_name:'Duplicate'}});assert.equal(duplicate.status(),409);
        await p.reload();await p.waitForTimeout(500);assert.equal(starts.length,1);assert.equal(sends.length,0);
        assert.ok(!JSON.stringify(starts).includes('local-only@example.test'),'Host form contacts are not copied to chat');assert.deepEqual(errors,[]);
        await c.unrouteAll({behavior:'wait'});await c.close();console.log('PASS actual host submission -> quick question once'+(withIntro?' -> ACK/close/claim/existing5/operational overview':'' )+'; invalid/duplicate/reload do not send; all support POSTs intercepted',width,ff?'Firefox':'Chrome');
    }}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
