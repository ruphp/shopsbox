const assert=require('node:assert/strict'),fs=require('node:fs');
const {chromium}=require('C:/Users/perms/AppData/Local/ShopsBox/browser-qa/node_modules/playwright-core');
const origin='http://127.0.0.1:18103',source=fs.readFileSync('backend/public/assets/storefront-cookies.js','utf8');
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
 const c=await browser.newContext(),p=await c.newPage();let tags=0;
 await c.route('**/*',r=>{
  const u=new URL(r.request().url());
  if(u.hostname==='mc.yandex.ru'){tags++;return r.fulfill({contentType:'application/javascript',body:''});}
  if(u.pathname==='/analytics.js')return r.fulfill({contentType:'application/javascript',body:source});
  if(u.origin!==origin)return r.abort();
  const marker=u.pathname.includes('/orders/')?'<div data-order-analytics-key="qa-order-1"></div>':u.pathname==='/cart'?'<section data-commerce-page="cart"></section>':'<section data-product-component></section>';
  return r.fulfill({contentType:'text/html',body:`<button data-store-cookie-open>Cookies</button><div data-store-cookie-banner><button data-cookie-accept>Accept</button><button data-cookie-necessary>Necessary</button></div>${marker}<select name=variant_id><option value=''>Choose</option><option value=real>Real</option></select><script>window.calls=[];window.ym=(...args)=>window.calls.push(args)</script><script src=/analytics.js data-store-cookie-scope="${u.searchParams.get('store')||'a'}" data-analytics-counter="${u.searchParams.get('counter')||'123456'}" data-analytics-events=1></script>`});
 });
 await p.goto(origin+'/fixture?email=private@example.test');assert.equal(tags,0);
 await p.locator('[name=variant_id]').selectOption('real');assert.deepEqual(await p.evaluate(()=>calls),[]);
 await p.locator('[data-cookie-necessary]').click();assert.equal(tags,0);
 await p.locator('[data-store-cookie-open]').click();await p.locator('[data-cookie-accept]').click();await p.waitForFunction(()=>calls.length>=2);
 assert.equal(tags,1);const calls=await p.evaluate(()=>calls);assert.equal(calls[0][2].url,origin+'/fixture');assert.ok(!JSON.stringify(calls).includes('private'));
 await p.locator('[name=variant_id]').selectOption('');await p.locator('[name=variant_id]').selectOption('real');
 await p.evaluate(()=>{document.dispatchEvent(new CustomEvent('shopsbox:cart-updated',{detail:{email:'must-not-leak@example.test'}}));document.dispatchEvent(new CustomEvent('shopsbox:lead-state',{detail:{accepted:false}}));document.dispatchEvent(new CustomEvent('shopsbox:lead-state',{detail:{accepted:true,phone:'private'}}));});
 const goals=await p.evaluate(()=>calls.filter(a=>a[1]==='reachGoal'));assert.deepEqual(goals.map(a=>a[2]),['product_view','variant_selected','cart_add','lead_accepted']);assert.ok(goals.every(a=>a.length===3));
 await p.goto(origin+'/cart');assert.ok(await p.evaluate(()=>calls.some(a=>a[2]==='cart_view')));
 await p.goto(origin+'/orders/01a25968-d7ae-7850-bd35-95cb402b27bb?receipt=private');const orderCalls=await p.evaluate(()=>calls);assert.equal(orderCalls[0][2].url,origin+'/orders/confirmed');assert.equal(orderCalls.filter(a=>a[2]==='order_accepted').length,1);assert.ok(!JSON.stringify(orderCalls).includes('01a25968'));
 await p.reload();assert.equal(await p.evaluate(()=>calls.filter(a=>a[2]==='order_accepted').length),0,'refresh does not duplicate order goal');
 const baseline=tags;
 await p.goto(origin+'/fixture?store=b');assert.equal(await p.locator('[data-store-cookie-banner]').evaluate(el=>el.classList.contains('is-visible')),true);assert.equal(tags,baseline,'other store does not inherit consent');
 await p.goto(origin+'/fixture?counter=0&store=c');await p.locator('[data-cookie-accept]').click();assert.equal(tags,baseline,'missing counter cannot load platform analytics');
 await c.close();console.log('PASS merchant analytics consent/store isolation/allowlisted goals/no contact payload/no shared counter');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
