const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../../public/assets/sitewidget-embed.js'),'utf8');
async function scenario({claimed=true,capability=true,auto=true,context='a'.repeat(64),url='/owner/launch-tour/claim',marker=true,responseOk=true}={}){
 const events={},calls=[],requests=[],subscriptions=[],preparations=[];
 const button={dataset:{ownerHelpTour:'26',ownerLaunchTour:'26',ownerLaunchContext:context,...(auto?{launchClaimUrl:url,launchClaimToken:'csrf-local-only'}:{})},disabled:false,hasAttribute:name=>name==='data-owner-launch-tour',addEventListener:(name,fn)=>button[name]=fn};
 const document={currentScript:{dataset:{ownerIntroTour:'25',ownerLaunchTour:'26'}},querySelectorAll:()=>marker?[button]:[],querySelector:s=>s==='[data-owner-launch-tour]'&&marker?button:null,addEventListener:(n,fn)=>events[n]=fn,createElement:()=>({addEventListener:()=>{}}),head:{appendChild:()=>{}}};
 const window={ShopsBoxOwnerNavigation:{prepareTourTarget:async(...args)=>{preparations.push(args);return true;}}};window.top=window.self=window;
 vm.runInNewContext(source,{window,document,Number,URLSearchParams,sessionStorage:{getItem:()=>null,setItem:()=>{}},fetch:async(url,options)=>{requests.push({url,options});return{ok:responseOk,json:async()=>({claimed})};}});
 window.SiteWidget.api={capabilities:{beforeStep:capability},on:(name,fn)=>subscriptions.push({name,fn}),getTooltipById:(id,options)=>calls.push({id,trigger:options?.trigger})};
 events.smartiusready();await new Promise(setImmediate);events.smartiusready();await new Promise(setImmediate);
 return{button,calls,requests,subscriptions,preparations};
}
(async()=>{
 const good=await scenario();assert.equal(good.requests.length,1);assert.equal(good.requests[0].url,'/owner/launch-tour/claim');assert.equal(good.requests[0].options.method,'POST');assert.equal(String(good.requests[0].options.body),'_token=csrf-local-only');assert.deepEqual(good.calls,[{id:26,trigger:'automatic'}]);assert.equal(good.subscriptions.length,1);
 const hook=good.subscriptions[0];assert.equal(await hook.fn({tourId:26,selector:'[data-help="launch.details.target"]',signal:{aborted:false}}),true);assert.equal(hook.fn({tourId:6}),undefined);assert.equal(good.preparations.length,1);
 for(const options of [{claimed:false},{capability:false},{auto:false},{context:'invalid'},{url:'https://invalid.test/claim'},{marker:false},{responseOk:false}]){const r=await scenario(options);assert.equal(r.calls.length,0);if(options.claimed!==false&&options.responseOk!==false)assert.equal(r.requests.length,0);}
 const repeat=await scenario({auto:false});repeat.button.click();assert.deepEqual(repeat.calls,[{id:26,trigger:undefined}]);assert.equal(repeat.requests.length,0);
 const old=await scenario({capability:false});assert.equal(old.button.disabled,true);
 const form=await scenario({marker:false});assert.equal(await form.subscriptions[0].fn({tourId:26,selector:'[data-help="launch.appearance.target"]'}),true);assert.equal(form.requests.length,0);
 console.log('PASS launch tour: server claim once, CSRF/same-origin/context guards, old SDK not consumed, manual repeat, form hook, old tours untouched');
})().catch(e=>{console.error(e);process.exitCode=1;});
