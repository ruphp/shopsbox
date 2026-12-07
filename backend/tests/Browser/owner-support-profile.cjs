const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),crypto=require('node:crypto'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml'];
const fixture=process.env.OWNER_SUPPORT_FIXTURE?JSON.parse(fs.readFileSync(process.env.OWNER_SUPPORT_FIXTURE)):JSON.parse(execFileSync('C:/Program Files/Docker/Docker/resources/bin/docker.exe',[...compose,'exec','-T','backend','php','tests/Support/owner-support-profile-fixture.php'],{encoding:'utf8',maxBuffer:20*1024*1024}));
const host='https://shopsbox.ru',local='http://127.0.0.1:18102',provider='https://sitewidget.ru';
const output=path.resolve(__dirname,'../../var/owner-support-profile');
const expectedSDK='d51140479ee77fcb401f66e7de63ddb88e39b995ea5e8ffb76202b315fbe4163';
const live=process.env.LIVE_WIDGET==='1';
let sdk=live?null:fs.readFileSync(process.env.SITEWIDGET_QA_SCRIPT||'D:/Projects/sitewidget-interactive-front/dist/lib.js');
async function contextFor(browser,{width,old=false}={}){
 const c=await browser.newContext({viewport:{width:width||390,height:900}}),starts=[],requests=[],chats=new Map(),errors=[],hashes=[];let sequence=800;
 await c.routeWebSocket('wss://sitewidget.ru/**',socket=>socket.close());
 await c.route('**/*',async route=>{
  const req=route.request(),url=new URL(req.url());
  if(url.origin===provider){
   requests.push({path:url.pathname,query:url.search,body:req.postData()||''});
   if(url.pathname==='/static/lib.js'){
    if(old)return route.fulfill({contentType:'application/javascript',body:"window.SiteWidget.api={openSupportEntryPoint:function(){fetch('https://sitewidget.ru/api/support/conversation/start',{method:'POST',body:JSON.stringify(window.SiteWidget._user)})}};document.dispatchEvent(new Event('smartiusready'));"});
    if(!sdk){const response=await route.fetch({timeout:120000});sdk=await response.body();}
    hashes.push(crypto.createHash('sha256').update(sdk).digest('hex'));return route.fulfill({contentType:'application/javascript',body:sdk});
   }
   if(url.pathname.endsWith('.css'))return route.fulfill({contentType:'text/css',body:fs.readFileSync('D:/Projects/sitewidget-interactive-front/dist/lib.css')});
   let data=[];
   if(url.pathname==='/api/configuration')data={domain:['shopsbox.ru'],modules:['support','onboarding'],run:true,position:'right',theme:'dark',type_tickets:0};
   if(url.pathname==='/api/support/state')data={enabled:true,title:'Support',timezone:'UTC',working_hours:'Круглосуточно',polling_interval_seconds:60,contact_prompt:{email_enabled:false},visitor_form:{ask_name:false,ask_email:false,ask_phone:false},entry_points:[{id:7,title:'Check request',response_type:'visitor_question',enabled:true}]};
   if(url.pathname==='/api/support/conversation/start'){
    assert.equal(req.method(),'POST');const body=req.postDataJSON();starts.push(body);
    const conversation={id:++sequence,public_key:14,visitor_id:body.visitor_id,visitor_name:body.visitor_name,visitor_email:body.visitor_email,visitor_phone:body.visitor_phone,status:'open',entry_point_response_type:'visitor_question'};
    chats.set(conversation.id,conversation);data={conversation};
   }
   if(url.pathname==='/api/support/messages'){
    const conversation=chats.get(Number(url.searchParams.get('conversationId')));assert.ok(conversation);assert.equal(url.searchParams.get('visitorId'),conversation.visitor_id);
    data={messages:[{id:conversation.id,sender_type:'visitor',sender_id:conversation.visitor_id,body:'Private '+conversation.visitor_email}]};
   }
   return route.fulfill({contentType:'application/json',body:JSON.stringify(data)});
  }
  if(url.origin===host){
   const key=url.searchParams.get('profile');
   if(req.isNavigationRequest()&&fixture.pages[key]){
    let html=fixture.pages[key].html;
    if(old)html=html.replace('</body>','<div hidden data-publication-support-activation="'+('a'.repeat(32))+'" data-support-entry-id="7"></div></body>');
    return route.fulfill({status:fixture.pages[key].status,contentType:'text/html;charset=utf-8',body:html});
   }
   if(req.method()!=='GET')return route.abort();
   if(process.env.LIVE_HOST==='1')return url.pathname.startsWith('/assets/')||url.pathname.startsWith('/files/stores/')?route.continue():route.abort();
   const response=await route.fetch({url:local+url.pathname+url.search});return route.fulfill({response});
  }
  return route.abort();
 });
 const page=await c.newPage();page.on('pageerror',error=>errors.push(error.message));
 if(process.env.LIVE_HOST==='1'){const response=await c.request.get(host+'/assets/sitewidget-embed.js');assert.equal(response.status(),200);assert.equal(crypto.createHash('sha256').update(await response.body()).digest('hex'),crypto.createHash('sha256').update(fs.readFileSync(path.join(__dirname,'../../public/assets/sitewidget-embed.js'))).digest('hex'));}
 return{context:c,page,starts,requests,chats,errors,hashes,close:async()=>{await c.unrouteAll({behavior:'wait'});await c.close();}};
}
(async()=>{
 for(const key of ['a','b','c']){assert.equal(fixture.pages[key].status,200);assert.match(fixture.pages[key].cache,/private/);assert.match(fixture.pages[key].cache,/no-store/);assert.ok(!fixture.pages[key].html.includes('<script>window.__profile_xss=1</script>'));}
 assert.notEqual(fixture.pages.a.profile.context,fixture.pages.c.profile.context);if(!process.env.OWNER_SUPPORT_FIXTURE)assert.equal(fixture.pages.a.profile.email,fixture.pages.c.profile.email);
 for(const key of ['guest','public'])assert.equal(fixture.pages[key].profile,null);
 for(const engine of ['chrome','firefox']){const browser=await(engine==='chrome'?chromium:firefox).launch({headless:true,executablePath:engine==='chrome'?'C:/Program Files/Google/Chrome/Application/chrome.exe':path.resolve(__dirname,'../../var/firefox-1495-qa/firefox/firefox.exe')});
 try{
  for(const width of engine==='chrome'?[320,390,1440]:[390]){
   const t=await contextFor(browser,{width});
   const go=async key=>{await t.page.goto(host+'/owner/products?profile='+key,{waitUntil:'domcontentloaded'});await t.page.waitForFunction(()=>!!window.SiteWidget?._user?.id);assert.equal(await t.page.evaluate(()=>window.__profile_xss),undefined);const profile=fixture.pages[key].profile;assert.deepEqual(await t.page.evaluate(()=>window.SiteWidget._user),{id:profile.id,role:null,name:profile.name,email:profile.email,phone:profile.phone});assert.equal(await t.page.evaluate(()=>Object.hasOwn(window.SiteWidget,'supportUser')),false);await t.page.waitForFunction(()=>!!window.SiteWidget?.api?.capabilities?.supportContextUser);};
   const open=()=>t.page.evaluate(()=>window.SiteWidget.api.openSupportEntryPoint(7));
   for(const key of ['a','b']){
    await go(key);await open();await t.page.getByText('Private '+fixture.pages[key].profile.email,{exact:true}).waitFor();
    const sent=t.starts.at(-1),profile=fixture.pages[key].profile;assert.equal(sent.visitor_email,profile.email);assert.equal(sent.visitor_name,profile.name);assert.equal(sent.visitor_phone,profile.phone);
    for(const field of ['name','email','phone'])if(profile[field])assert.equal(await t.page.locator('[data-sitewidget-contact-step="'+field+'"]').count(),0,'Known contact must not be requested again');
   }
   assert.notEqual(t.starts[0].visitor_id,t.starts[1].visitor_id);
   await go('a');await t.page.getByText('Private '+fixture.pages.a.profile.email,{exact:true}).waitFor();assert.equal(await t.page.getByText('Private '+fixture.pages.b.profile.email,{exact:true}).count(),0);assert.equal(t.starts.length,2);
   await go('c');await open();await t.page.getByText('Private '+fixture.pages.c.profile.email,{exact:true}).waitFor();assert.equal(t.starts.length,3);assert.notEqual(t.starts[0].visitor_id,t.starts[2].visitor_id);
   const scopes=['a','b','c'].map(key=>fixture.pages[key].profile.context);assert.ok(t.requests.every(request=>scopes.every(scope=>!`${request.query}${request.body}`.includes(scope))));
   assert.ok(t.requests.some(request=>request.path==='/api/onboardings'&&new URLSearchParams(request.query).get('userId')===fixture.pages.c.profile.id),'Catalog must refresh with the persisted UUID');
   await t.page.goto(host+'/?profile=public');assert.equal(await t.page.locator('[data-owner-support-profile]').count(),0);assert.equal(await t.page.evaluate(()=>window.SiteWidget?._user?.id??null),null);for(const key of ['a','b','c'])assert.equal((await t.page.content()).includes(fixture.pages[key].profile.email),false);await go('a');await t.page.getByText('Private '+fixture.pages.a.profile.email,{exact:true}).waitFor();assert.equal(t.starts.length,3);
   assert.ok(t.hashes.length>=4);assert.ok(t.hashes.every(hash=>hash===expectedSDK));assert.deepEqual(t.errors,[]);
   await t.page.screenshot({path:path.join(output,'known-contacts-'+width+'.png')});await t.close();
   console.log('PASS actual host SSR/bootstrap + verified SDKd511, _user UUID and catalog refresh, no duplicate profile, A/B/A, logout/public exclusion, known contacts, no prompts/XSS/context leak',process.env.OWNER_SUPPORT_FIXTURE?'production owner contexts':'same-owner two stores',engine,width,live?'HTTPS-downloaded':'local immutable');
  }
  const old=await contextFor(browser,{old:true});await old.page.goto(host+'/owner/products?profile=a');await old.page.waitForFunction(()=>!!window.SiteWidget?.api);assert.equal(old.starts.length,0);assert.ok(!old.requests.some(request=>request.body));assert.equal(await old.page.evaluate(()=>window.SiteWidget._user.id),null);assert.equal(await old.page.evaluate(()=>window.SiteWidget._user.email),null);assert.equal(await old.page.evaluate(()=>Object.hasOwn(window.SiteWidget,'supportUser')),false);await old.close();
  const anon=await contextFor(browser);for(const key of ['guest','public']){await anon.page.goto(host+'/?profile='+key,{waitUntil:'domcontentloaded'});assert.equal(await anon.page.locator('[data-owner-support-profile]').count(),0);assert.equal(await anon.page.evaluate(()=>window.SiteWidget?.supportUser),undefined);}assert.equal(anon.starts.length,0);await anon.close();
  console.log('PASS unsupported SDK fails closed for automatic question, guest/public have no support profile; every support HTTP/WS intercepted, actual messages sent=0');
 }finally{await browser.close();}}
})().catch(error=>{console.error(error);process.exitCode=1;});
