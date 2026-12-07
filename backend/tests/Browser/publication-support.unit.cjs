const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../../public/assets/sitewidget-embed.js'),'utf8');
function run({marker=true,nonce='a'.repeat(32),id='7',storage=new Map(),blockedStorage=false}={}){
    const events={},calls=[],window={};window.top=window.self=window;
    const document={querySelectorAll:()=>[],querySelector:selector=>selector==='[data-publication-support-activation]'&&marker?{dataset:{publicationSupportActivation:nonce,supportEntryId:id}}:null,addEventListener:(name,fn)=>events[name]=fn,createElement:()=>({}),head:{appendChild:()=>{}}};
    vm.runInNewContext(source,{window,document,Number,sessionStorage:{getItem:k=>{if(blockedStorage)throw Error('blocked');return storage.get(k);},setItem:(k,v)=>storage.set(k,v)}});
    return{ready(api={openSupportEntryPoint:id=>calls.push(id)}){window.SiteWidget.api=api;events.smartiusready();},calls,storage};
}
let a=run();a.ready();a.ready();assert.deepEqual(a.calls,[7]);
let b=run({storage:a.storage});b.ready();assert.deepEqual(b.calls,[],'Restored page must not repeat activation');
for(const options of[{marker:false},{nonce:'wrong'},{id:'0'},{id:'1.2'}]){let t=run(options);t.ready();assert.deepEqual(t.calls,[]);}
let old=run();old.ready({openSupport:()=>{throw Error('Must not pretend old API accepts an ID');}});assert.deepEqual(old.calls,[]);old.ready();assert.deepEqual(old.calls,[7]);
let blocked=run({blockedStorage:true});blocked.ready();blocked.ready();assert.deepEqual(blocked.calls,[7]);
console.log('PASS successful publication hook: once only, reload/session replay guard, no marker/no send, invalid ID/nonce denied, old SDK safe, blocked storage guarded');
