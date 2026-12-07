const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../../public/assets/sitewidget-embed.js'),'utf8');
function run({marker=true,nonce='a'.repeat(32),id='7',storage=new Map(),blockedStorage=false,profile=null}={}){
    const events={},calls=[],window={},script={addEventListener:(name,fn)=>events['script:'+name]=fn};window.top=window.self=window;
    const document={querySelectorAll:()=>[],querySelector:selector=>selector==='[data-owner-support-profile]'&&profile!==null?{textContent:JSON.stringify(profile)}:selector==='[data-publication-support-activation]'&&marker?{dataset:{publicationSupportActivation:nonce,supportEntryId:id}}:null,addEventListener:(name,fn)=>events[name]=fn,createElement:()=>script,head:{appendChild:()=>{}}};
    vm.runInNewContext(source,{window,document,Number,sessionStorage:{getItem:k=>{if(blockedStorage)throw Error('blocked');return storage.get(k);},setItem:(k,v)=>storage.set(k,v)}});
    return{ready(api={openSupportEntryPoint:id=>calls.push(id)}){window.SiteWidget.api=api;events.smartiusready();},load(){events['script:load']();},calls,storage,config:window.SiteWidget};
}
let a=run();a.ready();a.ready();assert.deepEqual(a.calls,[7]);
let b=run({storage:a.storage});b.ready();assert.deepEqual(b.calls,[],'Restored page must not repeat activation');
for(const options of[{marker:false},{nonce:'wrong'},{id:'0'},{id:'1.2'}]){let t=run(options);t.ready();assert.deepEqual(t.calls,[]);}
let old=run();old.ready({openSupport:()=>{throw Error('Must not pretend old API accepts an ID');}});assert.deepEqual(old.calls,[]);old.ready();assert.deepEqual(old.calls,[7]);
let blocked=run({blockedStorage:true});blocked.ready();blocked.ready();assert.deepEqual(blocked.calls,[7]);
const profile={id:'019e62ac-6036-7091-8353-c861a0abf0fe',context:'b'.repeat(64),email:'owner@example.test',name:'Owner',phone:'+79991234567'};
const scoped=run({profile});scoped.ready();assert.deepEqual(scoped.calls,[],'Old SDK must not activate a known-profile question');
assert.equal(scoped.config._user.email,null);assert.equal(scoped.config._user.id,null);
assert.equal(scoped.config.supportContext,profile.context);assert.equal(scoped.config.supportUser,undefined);
let updates=0,sets=0;const api={capabilities:{supportContextUser:true},setSupportContext:(context,user)=>{sets++;assert.equal(context,profile.context);scoped.config._user=user;},update:()=>updates++,openSupportEntryPoint:id=>scoped.calls.push(id)};
scoped.ready(api);assert.deepEqual(scoped.calls,[]);assert.equal(scoped.config._user.id,null);scoped.load();assert.deepEqual(scoped.calls,[7]);scoped.ready(api);scoped.load();assert.equal(sets,1);assert.equal(updates,1);assert.equal(scoped.config._user.id,profile.id);assert.equal(scoped.config._user.phone,profile.phone);assert.equal(scoped.config.supportUser,undefined);
const loadFirst=run({profile});loadFirst.load();const firstApi={...api,setSupportContext:(_,user)=>{loadFirst.config._user=user;},openSupportEntryPoint:id=>loadFirst.calls.push(id)};loadFirst.ready(firstApi);assert.deepEqual(loadFirst.calls,[7]);
const invalid=run({profile:{...profile,context:'invalid'}});invalid.ready({capabilities:{supportContextIsolation:true},openSupportEntryPoint:id=>invalid.calls.push(id)});assert.deepEqual(invalid.calls,[]);assert.equal(invalid.config.supportUser,undefined);
const oldProfile=run({profile});oldProfile.ready({capabilities:{supportContextIsolation:true},openSupportEntryPoint:id=>oldProfile.calls.push(id)});oldProfile.load();assert.equal(oldProfile.config._user.email,null);assert.equal(oldProfile.config.supportUser,undefined);assert.deepEqual(oldProfile.calls,[]);
const failed=run({profile});failed.ready({...api,setSupportContext:()=>{throw Error('failed');},openSupportEntryPoint:id=>failed.calls.push(id)});failed.load();assert.deepEqual(failed.calls,[]);
const reentrant=run({profile});let refreshes=0;const reentrantApi={...api,setSupportContext:(_,user)=>{reentrant.config._user=user;},update:()=>{refreshes++;reentrant.ready(reentrantApi);},openSupportEntryPoint:id=>reentrant.calls.push(id)};reentrant.ready(reentrantApi);reentrant.load();assert.deepEqual(reentrant.calls,[7]);assert.equal(refreshes,1);
const noReady=run({profile});noReady.load();assert.deepEqual(noReady.calls,[]);assert.equal(noReady.config._user.id,null);
const noId=run({profile:{...profile,id:null}});noId.ready(api);noId.load();assert.deepEqual(noId.calls,[]);assert.equal(noId.config._user.id,null);
console.log('PASS successful publication hook: once only, reload/session replay guard, no marker/no send, invalid ID/nonce denied, old SDK safe, blocked storage guarded');
