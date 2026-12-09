const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='http://127.0.0.1:18103',compose='docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml',gifts=process.argv.includes('--gifts'),cosmetics=process.argv.includes('--cosmetics'),theme=cosmetics?'cosmetics':gifts?'gifts':'flowers',folder=cosmetics?'cosmetics-styles':gifts?'gift-styles':'flower-styles';
const existing=path.resolve(__dirname,'../../var/'+folder+'/fixture.json');
const fixture=process.argv.includes('--reuse')?JSON.parse(fs.readFileSync(existing,'utf8')):JSON.parse(execFileSync('make',['backend-exec','COMPOSE='+compose,'BACKEND_COMMAND=php tests/Support/storefront-kits-fixture.php '+folder],{encoding:'utf8'}));
const styles=require('../../resources/storefront-kits/'+theme+'/styles.json').styles,kit=require('../../resources/storefront-kits/'+theme+'/kit.json');
const out=path.resolve(__dirname,'../../var/'+folder);fs.mkdirSync(out,{recursive:true});fs.writeFileSync(path.join(out,'fixture.json'),JSON.stringify(fixture,null,2));
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true,args:['--host-resolver-rules=MAP *.shopsbox.local 127.0.0.1','--no-proxy-server']});try{
 for(const[key,store]of Object.entries(fixture))for(const width of[1440,390,320]){
  const host='http://'+store.slug+'.shopsbox.local:18103',c=await browser.newContext({viewport:{width,height:width===320?568:950}}),p=await c.newPage(),errors=[];p.on('pageerror',e=>errors.push(e.message));
  await c.route('**/*',r=>new URL(r.request().url()).origin===host?r.continue():r.abort());
  const response=await p.goto(host);assert.equal(response.status(),200);await p.locator('[data-cookie-necessary]').click();
  await p.locator('img').evaluateAll(nodes=>nodes.forEach(n=>n.loading='eager'));await p.waitForFunction(()=>[...document.images].every(i=>!i.getAttribute('src')||(i.complete&&i.naturalWidth)));
  await p.evaluate(async()=>{for(const slide of document.querySelectorAll('[data-hero-slide]')){const value=slide.style.getPropertyValue('--storefront-hero-image');const url=value.slice(value.indexOf('(')+1,value.lastIndexOf(')')).replace(/^['"]|['"]$/g,'');if(url){const image=new Image();image.src=url;await image.decode();}}});
  assert.equal(await p.locator('.product-card').count(),10);assert.equal(await p.locator('[data-hero-slide]').count(),3);assert.equal(await p.locator('h1').innerText(),styles[key].slide_overrides?.[0]?.title || kit.slides[0].title);
  if(cosmetics){assert.equal(await p.locator('.storefront-benefit-grid article').count(),4);assert.deepEqual(await p.locator('.storefront-benefit-icon img').evaluateAll(nodes=>nodes.map(n=>n.getAttribute('src').split('/').pop())),['droplet.svg','palette.svg','flask-conical.svg','package-open.svg']);if(width===1440)assert.equal(await p.locator('.storefront-benefit-grid').evaluate(n=>getComputedStyle(n).gridTemplateColumns.split(' ').length),styles[key].collection_layouts.benefits.columns);}
  assert.equal(await p.locator('script[src*=sitewidget]').count(),0);assert.equal(await p.locator('script[data-analytics-counter]').getAttribute('data-analytics-counter'),'');
  assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'home width '+key+' '+width);
  if(width===1440){const count=await p.locator('.storefront-product-grid').first().evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length);assert.equal(count,styles[key].featured_columns,'native grid column count');}
  for(let slide=0;slide<3;slide++){
   await p.locator('[data-slider-dot]').nth(slide).click();const active=p.locator('[data-hero-slide].is-active');
   assert.equal(await active.getAttribute('aria-hidden'),'false');
   if(width<601){await active.locator('picture img').evaluate(i=>i.decode());assert.ok(await active.evaluate(n=>n.querySelector('.wrap').getBoundingClientRect().bottom<=n.querySelector('picture').getBoundingClientRect().top),'copy outside image');}
   await p.screenshot({path:path.join(out,key+'-'+width+'-slide-'+slide+'.png')});
  }
  await p.locator('[data-slider-dot]').first().click();
  if(width===320)assert.ok(await p.locator('[data-storefront-section=benefits] h2').evaluate(n=>n.getBoundingClientRect().top<innerHeight),'next section hint');
  await p.screenshot({path:path.join(out,key+'-'+width+'-full.png'),fullPage:true});
  await p.locator('[data-product-preview-open]').first().click();await p.locator('[data-product-preview-dialog][open]').waitFor();assert.ok(await p.locator('[data-product-preview-dialog][open] h2').evaluate(el=>parseFloat(getComputedStyle(el).fontSize)<=24),'compact dialog heading');await p.screenshot({path:path.join(out,key+'-'+width+'-quick.png')});await p.keyboard.press('Escape');
  const quiz=p.locator('[data-store-quiz]');for(let i=0;i<3;i++){await quiz.locator('[data-quiz-step]:visible input[type=radio]').first().check();await quiz.locator('[data-quiz-next]').click();}
  await quiz.locator('[data-quiz-contact]:visible').waitFor();assert.equal(await quiz.locator('input[type=checkbox]').isChecked(),false);await p.screenshot({path:path.join(out,key+'-'+width+'-form.png')});
  const colors=await quiz.locator('[name=name],[name=contact]').first().evaluate(el=>{const s=getComputedStyle(el);return{fg:s.color,bg:s.backgroundColor};});assert.notEqual(colors.fg,colors.bg);
  await p.locator('#section-kit-contact [data-lead-open]').click();await p.locator('dialog[data-lead-dialog][open]').waitFor();await p.locator('dialog[data-lead-dialog][open] [data-lead-close]').click();
  if(gifts){await p.locator('#section-kit-corporate [data-lead-open]').click();await p.locator('dialog[data-lead-dialog][open]').waitFor();assert.equal(await p.locator('dialog[data-lead-dialog][open] input[type=checkbox]').isChecked(),false);await p.keyboard.press('Escape');}
  if(cosmetics){await p.locator('#section-kit-guide [data-lead-open]').click();await p.locator('dialog[data-lead-dialog][open]').waitFor();assert.equal(await p.locator('dialog[data-lead-dialog][open] input[type=checkbox]').isChecked(),false);await p.keyboard.press('Escape');}
  await p.goto(host+'/products');assert.equal(await p.locator('.product-card').count(),10);assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  await p.goto(host+'/products/'+Object.keys(store.products)[0]);assert.equal(await p.getByRole('heading',{name:'Дополните заказ'}).count(),1);assert.deepEqual(errors,[]);await c.close();console.log('PASS five-style native home/banners/quick view/forms/catalog/PDP',key,width);
 }
 const ready=async p=>{await p.waitForFunction(()=>['Готово','Не сохранено'].includes(document.querySelector('[data-preview-status]')?.textContent));await p.locator('[data-appearance-frame].is-ready').waitFor();};
 for(const[key,store]of Object.entries(fixture)){
  const c=await browser.newContext({viewport:{width:1440,height:950}}),p=await c.newPage();await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
  await p.goto(origin+'/auth/login');if(await p.locator('[data-cookie-accept]').isVisible())await p.locator('[data-cookie-accept]').click();await p.locator('[name=email]').fill(store.email);await p.locator('[name=password]').fill('Workflow-local-2026!');await p.getByRole('button',{name:'Войти',exact:true}).click();await p.waitForURL(origin+'/owner');
  await p.evaluate(id=>localStorage.setItem('shopsbox-appearance-autosave:'+id,'off'),store.store);await p.goto(origin+'/owner/store/appearance');await ready(p);
  await p.locator('button[name=appearance_action][value=draft]').first().click();await p.waitForURL(/draft_saved=1/);await ready(p);await p.locator('button[name=appearance_action][value=publish]').first().click();await p.waitForURL(/published=1|\/owner#launch-details/);
  await p.goto(origin+'/s/'+store.slug);assert.equal(await p.locator('[data-hero-slide]').count(),3);assert.equal(await p.locator('.product-card').count(),10);assert.equal(await p.locator('.storefront-product-grid').first().evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length),styles[key].featured_columns);assert.equal(await p.locator('.storefront-shell.scheme-dark').count(),['garden','orchid','bluehour','workshop','lagoon','ink'].includes(key)?1:0);
  await c.close();console.log('PASS native editor draft/publish preserves full style',key);
 }
 for(const[key,store]of Object.entries(fixture))console.log('DEMO '+key+' '+origin+'/s/'+store.slug);
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
