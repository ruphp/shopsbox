const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../../public/assets/sitewidget-embed.js'),'utf8');
async function scenario({capability=true,claimed=true,publication=false,id='5',url='/owner/overview-intro/claim',responseOk=true,ackCapability=true}={}){
 const events={},subscriptions=[],calls=[],requests=[],preparations=[],button={dataset:{ownerHelpTour:id},disabled:false,hasAttribute:name=>name==='data-owner-navigation-tour',addEventListener:()=>{}};
 const marker={dataset:{ownerOverviewIntro:id,introUrl:url,introToken:'csrf-test-token'}};
 const document={querySelectorAll:()=>[button],querySelector:s=>s==='[data-owner-overview-intro]'?marker:s==='[data-owner-navigation-tour]'?button:s==='[data-publication-support-activation]'&&publication?{dataset:{publicationSupportActivation:'a'.repeat(32),supportEntryId:'7'}}:null,addEventListener:(n,f)=>{events[n]=f;},createElement:()=>({}),head:{appendChild:()=>{}}};
 const window={ShopsBoxOwnerNavigation:{prepareTourTarget:async(...args)=>{preparations.push(args);return true;}}};window.self=window.top=window;
 vm.runInNewContext(source,{window,document,Number,URLSearchParams,sessionStorage:{getItem:()=>null,setItem:()=>{}},fetch:async(u,options)=>{requests.push({u,options});return{ok:responseOk,json:async()=>({claimed})};}});
 const closes=[];const api={capabilities:{beforeStep:capability,supportEntryPointSent:ackCapability},on:(name,fn)=>subscriptions.push({name,fn}),getTooltipById:id=>calls.push(id),openSupportEntryPoint:()=>{},close:()=>closes.push(true)};window.SiteWidget.api=api;
 events.smartiusready();await new Promise(setImmediate);events.smartiusready();await new Promise(setImmediate);
 return{button,subscriptions,calls,requests,preparations,closes};
}
(async()=>{
 const ready=await scenario();assert.equal(ready.subscriptions.length,1);assert.deepEqual(ready.calls,[5]);assert.equal(ready.requests.length,1);assert.equal(ready.requests[0].u,'/owner/overview-intro/claim');assert.equal(ready.requests[0].options.method,'POST');assert.equal(String(ready.requests[0].options.body),'_token=csrf-test-token');
 const hook=ready.subscriptions[0];assert.equal(hook.name,'beforeStep');assert.equal(hook.fn({tourId:6}),undefined);assert.equal(ready.preparations.length,0);
 const signal={aborted:false};assert.equal(await hook.fn({tourId:5,selector:'[data-help="owner.nav.sales"]',signal}),true);assert.equal(ready.preparations.length,1);assert.equal(ready.preparations[0][1],signal);
 const old=await scenario({capability:false});assert.equal(old.requests.length,0);assert.equal(old.button.disabled,true);assert.equal(old.calls.length,0);
 for(const options of[{claimed:false},{responseOk:false},{publication:true},{id:'invalid'},{url:'https://evil.test/claim'}]){const result=await scenario(options);assert.equal(result.calls.length,0);}
 const publication=await scenario({publication:true});assert.equal(publication.requests.length,0);const ack=publication.subscriptions.find(row=>row.name==='supportEntryPointSent');assert.ok(ack);ack.fn({entryPointId:8,conversationId:123});await new Promise(setImmediate);assert.equal(publication.requests.length,0);ack.fn({entryPointId:7,conversationId:123});await new Promise(setImmediate);assert.equal(publication.closes.length,1);assert.deepEqual(publication.calls,[5]);assert.equal(publication.requests.length,1);ack.fn({entryPointId:7,conversationId:123});await new Promise(setImmediate);assert.equal(publication.requests.length,1);
 const withoutAck=await scenario({publication:true,ackCapability:false});assert.equal(withoutAck.requests.length,0);assert.equal(withoutAck.subscriptions.some(row=>row.name==='supportEntryPointSent'),false);
 console.log('PASS overview intro: server claim once, CSRF POST, no old-SDK claim, publication deferral, safe URL/ID, one hook, other tours untouched');
})().catch(e=>{console.error(e);process.exitCode=1;});
