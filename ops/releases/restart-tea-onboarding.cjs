const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),{execFileSync}=require('node:child_process');
const accountFirst=process.argv.includes('--account-first'),prefix=accountFirst?'shopsbox-restart-tea-account-20261210':'shopsbox-restart-tea-20261210';
const root=path.resolve(__dirname,'../..'),out=path.join(root,'backend/var/'+(accountFirst?'restart-tea-account-20261210':'restart-tea-20261210')),ssh='C:/Windows/System32/OpenSSH/ssh.exe',scp='C:/Windows/System32/OpenSSH/scp.exe',host='root@95.81.114.115',store='01a25b38-98fe-773a-b798-07eb9331570b';fs.mkdirSync(out,{recursive:true});
const action=process.argv[2],config=path.join(out,'candidate.json');
const run=(script,args=[])=>execFileSync(ssh,['-o','BatchMode=yes','-o','ConnectTimeout=10',host,'bash','-s','--',...args],{input:script.replace(/\r/g,'')+'\n',encoding:'utf8',timeout:300000,maxBuffer:3000000});
const inspect=`set -Eeuo pipefail\ndocker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox <<'SQL'\nBEGIN READ ONLY;\nSELECT json_build_object('id',s.id,'status',s.publication_status,'setup',s.theme_settings->'launch_setup','products',(SELECT count(*) FROM products WHERE store_id=s.id),'orders',(SELECT count(*) FROM customer_orders WHERE store_id=s.id),'buyers',(SELECT count(*) FROM store_buyers WHERE store_id=s.id),'stock_documents',(SELECT count(*) FROM stock_documents WHERE store_id=s.id),'verified',u.verified_phone IS NOT NULL) FROM stores s JOIN users u ON u.tenant_id=s.tenant_id WHERE s.id='${store}' AND lower(u.email)='ruphp@mail.ru';\nROLLBACK;\nSQL\n`;
if(action==='inspect'){console.log(run(inspect));process.exit(0);}
let c;
if(action==='prepare'){
 if(fs.existsSync(config))throw Error('Use existing prepared backup');
 c={stage:'/root/'+prefix+'-'+crypto.randomBytes(4).toString('hex')};fs.writeFileSync(config,JSON.stringify(c));
}else c=JSON.parse(fs.readFileSync(config,'utf8'));
if(!(new RegExp('^/root/'+prefix+'-[a-f0-9]{8}$')).test(c.stage))throw Error('Invalid stage');
if(action==='prepare'){
 console.log(run(`set -Eeuo pipefail\numask 077\ntest ! -e "$1";install -d -m700 "$1"\ndocker exec projects-postgres-1 pg_dump -Fc -U postgres -d shopsbox > "$1/before.dump"\nsha256sum "$1/before.dump" > "$1/before.dump.sha256"\necho 'PASS backup created; no data changed'`,[c.stage]));
 execFileSync(scp,['-q','-o','BatchMode=yes',path.join(root,'ops/releases/'+(accountFirst?'restart-tea-account-20261210.sql':'restart-tea-onboarding-20261210.sql')),host+':'+c.stage+'/reset.sql']);
 for(const name of ['before.dump','before.dump.sha256'])execFileSync(scp,['-q','-o','BatchMode=yes',host+':'+c.stage+'/'+name,path.join(out,name)]);
 const hash=crypto.createHash('sha256').update(fs.readFileSync(path.join(out,'before.dump'))).digest('hex');if(hash!==fs.readFileSync(path.join(out,'before.dump.sha256'),'utf8').split(/\s/)[0])throw Error('Backup checksum mismatch');fs.writeFileSync(path.join(out,'verified-hash.txt'),hash);console.log('PASS downloaded/verified backup '+hash);
}else if(action==='rehearse'){
 const hash=fs.readFileSync(path.join(out,'verified-hash.txt'),'utf8');if(!/^[a-f0-9]{64}$/.test(hash))throw Error('Invalid backup hash');
 console.log(run(`set -Eeuo pipefail\numask 077\ntest "$(sha256sum "$1/before.dump" | cut -d' ' -f1)" = ${hash}\nscratch=shopsbox_restart_tea_20261210_$(basename "$1" | awk -F- '{print $NF}')\n[[ "$scratch" =~ ^shopsbox_restart_tea_20261210_[a-f0-9]{8}$ ]]\ncreated=0\ncleanup(){ if test "$created" = 1;then docker exec projects-postgres-1 dropdb -U postgres "$scratch";fi; }\ntrap cleanup EXIT\ndocker exec projects-postgres-1 createdb -U postgres "$scratch";created=1\ndocker exec -i projects-postgres-1 pg_restore --exit-on-error --no-owner --no-acl -U postgres -d "$scratch" < "$1/before.dump"\ndocker exec -i -e PGOPTIONS='-c shopsbox.confirm_reset=${store}' projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d "$scratch" < "$1/reset.sql"\nprintf '%s' ${hash} > "$1/rehearsed"\necho 'PASS restore and scoped restart rehearsed; production unchanged'`,[c.stage]));
 fs.writeFileSync(path.join(out,'rehearsed'),hash);
}else if(action==='apply'){
 const hash=fs.readFileSync(path.join(out,'verified-hash.txt'),'utf8'),commit=process.argv[3];if(!/^[a-f0-9]{40}$/.test(commit||'')||fs.readFileSync(path.join(out,'rehearsed'),'utf8')!==hash)throw Error('Verified rehearsal and release commit required');
 const result=run(`set -Eeuo pipefail\numask 077\nexec 9>/srv/apps/shopsbox/backend/var/shopsbox-git-deploy.lock;flock -n 9\ntest "$(git --git-dir=/srv/repos/shopsbox.git rev-parse refs/heads/production)" = ${commit}\ntest "$(cat "$1/rehearsed")" = ${hash}\ntest "$(sha256sum "$1/before.dump" | cut -d' ' -f1)" = ${hash}\ndocker exec -i -e PGOPTIONS='-c shopsbox.confirm_reset=${store}' projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox < "$1/reset.sql"\ndate -u +%FT%TZ > "$1/applied-at"`,[c.stage]);fs.writeFileSync(path.join(out,'receipt.txt'),result);console.log(result);console.log(run(inspect));
}else throw Error('Use inspect/prepare/rehearse/apply');
