const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='http://127.0.0.1:18103',gifts=process.argv.includes('--gifts'),cosmetics=process.argv.includes('--cosmetics'),theme=cosmetics?'cosmetics':gifts?'gifts':'flowers',out=path.resolve(__dirname,'../../var/'+(cosmetics?'cosmetics-sections':gifts?'gift-sections':'landing-sections'));fs.mkdirSync(out,{recursive:true});
const store=cosmetics?require('../../var/cosmetics-styles/fixture.json').dew:gifts?require('../../var/gift-styles/fixture.json').daylight:JSON.parse(fs.readFileSync(path.join(out,'fixture.json'),'utf8')).flowers;
const styles=require('../../resources/storefront-kits/'+theme+'/styles.json').styles;
const ready=async p=>{await p.waitForFunction(()=>['Готово','Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));await p.locator('[data-appearance-frame].is-ready').waitFor();};
const documentState=p=>p.locator('form.appearance-layout [data-layout-document]').inputValue().then(JSON.parse);
const elements=section=>section.rows.flatMap(row=>row.columns.flatMap(column=>column.elements));
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
 for(const [style,settings] of Object.entries(styles)){
  const c=await browser.newContext({viewport:{width:1440,height:950}}),p=await c.newPage(),errors=[];p.on('pageerror',error=>errors.push(error.message));p.on('dialog',dialog=>dialog.accept());
  await c.addInitScript(id=>{try{localStorage.setItem('shopsbox-appearance-autosave:'+id,'off');}catch{}},store.store);await c.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
  const token=(await(await c.request.get(origin+'/auth/login/csrf')).json()).token;assert.equal((await c.request.post(origin+'/auth/login',{form:{email:store.email,password:'Workflow-local-2026!',_token:token},maxRedirects:0})).status(),302);
  await p.goto(origin+'/owner/store/appearance');await ready(p);const before=await documentState(p),menu=p.locator('[data-navigation-screen]');
  await menu.getByRole('button',{name:'Страницы',exact:true}).click();await menu.getByRole('button',{name:'Главная',exact:true}).click();await menu.getByRole('button',{name:'Добавить секцию',exact:true}).click();
  await p.locator('[data-ready-theme]').selectOption(theme);await p.locator('[data-ready-style]').selectOption(style);assert.equal(await p.locator('[data-ready-preset]').count(),gifts||cosmetics?14:13);assert.equal(await p.locator('[data-block-library-dialog][open]').count(),0);assert.equal(await p.getByRole('button',{name:'Мои секции',exact:true}).count(),0);
  await p.locator('[data-ready-library] img').evaluateAll(nodes=>nodes.forEach(node=>node.loading='eager'));await p.waitForFunction(()=>[...document.querySelectorAll('[data-ready-library] img')].every(node=>node.complete&&node.naturalWidth));
  assert.ok((await p.locator('[data-ready-preset] small').allTextContents()).every(name=>name===settings.name));await p.screenshot({path:path.join(out,'flowers-library-'+style+'.png')});
  const key=theme+'-'+style+'-story';await p.locator('[data-ready-section="'+key+'"]').click();await ready(p);let current=await documentState(p),section=current.sections.at(-1);
  assert.deepEqual(section.source_preset,{id:key,version:1});assert.deepEqual(current.sections.slice(0,before.sections.length),before.sections);assert.ok(elements(section).some(node=>node.image_id?.startsWith('system-kit:'+theme+':')));
  const text=elements(section).find(node=>node.type==='text');await p.evaluate(id=>window.ShopsBoxEditor.layoutFocus(id),text.id);await p.locator('[data-layout-field=text]:visible').fill('MY-CHANGED-COPY');await ready(p);
  const catalog=await(await c.request.get(origin+'/owner/store/section-library?catalog=ready')).json();assert.ok(!JSON.stringify(catalog).includes('MY-CHANGED-COPY'));
  await p.evaluate(id=>window.ShopsBoxEditor.layoutFocus(id),section.id);await p.getByRole('tab',{name:'Дополнительно',exact:true}).click();await p.locator('[data-layout-reset-preset="'+section.id+'"]').click();await ready(p);
  current=await documentState(p);const restored=current.sections.find(node=>node.id===section.id);assert.ok(!JSON.stringify(restored).includes('MY-CHANGED-COPY'));assert.deepEqual(current.sections.slice(0,before.sections.length),before.sections);
  await p.locator('[data-history-undo]').click();await ready(p);assert.ok(JSON.stringify(await documentState(p)).includes('MY-CHANGED-COPY'));
  await p.locator('[data-history-redo]').click();await ready(p);assert.ok(!JSON.stringify(await documentState(p)).includes('MY-CHANGED-COPY'));
  if(style===Object.keys(styles).at(-1)) {await p.locator('button[name=appearance_action][value=draft]').first().click();await p.waitForURL(/draft_saved=1/);await ready(p);assert.deepEqual((await documentState(p)).sections.at(-1).source_preset,{id:key,version:1});}
  assert.deepEqual(errors,[]);await c.close();console.log('PASS five-style sidebar filters, photo decode, immutable source, section reset, undo/redo',style);
 }
}finally{await browser.close();}})().catch(error=>{console.error(error);process.exitCode=1;});
