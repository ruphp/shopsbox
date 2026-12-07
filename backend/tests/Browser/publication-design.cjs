const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),{execFileSync}=require('node:child_process');
const {chromium,firefox}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const root=path.resolve(__dirname,'../..'),out=path.join(root,'var/publication-design');fs.mkdirSync(out,{recursive:true});
const compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml','exec','-T','backend','php'];
const php=args=>execFileSync('C:/Program Files/Docker/Docker/resources/bin/docker.exe',[...compose,...args],{encoding:'utf8'});
(async()=>{
 const ff=process.env.SHOPSBOX_BROWSER==='firefox',browser=await(ff?firefox:chromium).launch({executablePath:ff?path.join(root,'var/firefox-1495-qa/firefox/firefox.exe'):'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
 const result=[];
 try{for(const width of ff?[390]:[1440,390,320]){
  const fixture=JSON.parse(php(['tests/Support/publication-hook-fixture.php'])),c=await browser.newContext({viewport:{width,height:1000}}),errors=[];
  await c.route('**/*',r=>r.request().url().startsWith('http://127.0.0.1:18102/')?r.continue():r.abort());
  const origin='http://127.0.0.1:18102',token=(await(await c.request.get(origin+'/auth/login/csrf')).json()).token;
  const login=await c.request.post(origin+'/auth/login',{form:{email:fixture.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0});assert.equal(login.status(),302);
  const p=await c.newPage();p.on('pageerror',e=>errors.push(e.message));
  for(const status of ['pending_review','rejected','draft','published','blocked']){
   php(['tests/Support/publication-design-state.php',fixture.store,status]);
   assert.equal((await p.goto(origin+'/owner/store/publication')).status(),200);
   const consent=p.locator('[data-cookie-accept]');if(await consent.isVisible())await consent.click();
   await p.locator('.publication-status-banner').waitFor({state:'visible'});
   assert.equal(await p.locator('.publication-status-banner').count(),1);
   assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'No horizontal overflow');
   assert.equal(await p.locator('form[action="/owner/store/publication"]').count(),status==='pending_review'?0:1);
   if(status==='pending_review'){
    assert.equal(await p.locator('.publication-status-badge').innerText(),'На проверке');
    assert.equal(await p.locator('.publication-details > div').count(),3);
    const banner=await p.locator('.publication-status-banner').boundingBox(),info=await p.locator('.publication-info').first().boundingBox();assert.ok(banner.y+banner.height<=info.y);
   }
   if(['rejected','blocked'].includes(status)){
    await p.getByRole('heading',{name:'Результат прошлой проверки',exact:true}).waitFor();
    assert.equal(await p.locator('.publication-review-result').evaluate(n=>getComputedStyle(n).backgroundColor),'rgb(255, 247, 223)');
   }
   await p.screenshot({path:path.join(out,(ff?'firefox':'chrome')+'-'+width+'-'+status+'.png'),fullPage:true});
   result.push({width,status,engine:ff?'firefox':'chrome',overflow:false});
  }
  assert.deepEqual(errors,[]);await c.unrouteAll({behavior:'wait'});await c.close();
 }}finally{await browser.close();}
 fs.writeFileSync(path.join(out,(ff?'firefox':'chrome')+'-result.json'),JSON.stringify(result,null,2));console.log('PASS publication layout '+result.length+' cases; local fixture only, no external messages');
})().catch(e=>{console.error(e);process.exitCode=1;});
