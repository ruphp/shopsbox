const {execFile,execFileSync}=require('node:child_process'),assert=require('node:assert/strict');
const docker='C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const compose=['compose','-p','shopsbox-catalog-verify','-f','C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml','exec','-T','backend','php'];
const stores=JSON.parse(execFileSync(docker,[...compose,'tests/Support/product-article-counter.php'],{encoding:'utf8'}));
const allocate=store=>new Promise((resolve,reject)=>execFile(docker,[...compose,'tests/Support/product-article-counter-worker.php',store],{encoding:'utf8',timeout:60000},(error,out)=>error?reject(error):resolve(out.trim())));
(async()=>{
    const values=await Promise.all(Array.from({length:6},()=>allocate(stores.a)));
    assert.equal(new Set(values).size,6);assert.deepEqual(values.map(Number).sort((a,b)=>a-b),[100005,100006,100007,100008,100009,100010]);
    assert.equal(await allocate(stores.b),'100002');
    console.log('PASS shared product/variant numeric allocation, existing-code skip, six concurrent allocations and store isolation; local DB only');
})().catch(error=>{console.error(error);process.exitCode=1;});
