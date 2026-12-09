const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),{execFileSync}=require('node:child_process');
const root=path.resolve(__dirname,'../..'),out=path.join(root,'backend/var/tea-account-reset'),config=path.join(out,'target.json');fs.mkdirSync(out,{recursive:true});
const ssh='C:/Windows/System32/OpenSSH/ssh.exe',scp='C:/Windows/System32/OpenSSH/scp.exe',host='root@95.81.114.115',store='01a25ac5-5895-79e7-8d3f-2457d2f508a7';
const action=process.argv[2];
let c;
if(action==='prepare'){
 if(fs.existsSync(config))throw new Error('Reset already prepared; resume the existing phases');
 const release=JSON.parse(fs.readFileSync(path.join(root,'backend/var/thematic-start-release/candidate.json'),'utf8'));
 c={commit:release.commit,stage:'/root/shopsbox-tea-reset-20261209-'+crypto.randomBytes(4).toString('hex')};fs.writeFileSync(config,JSON.stringify(c,null,2));
}else c=JSON.parse(fs.readFileSync(config,'utf8'));
if(!/^\/root\/shopsbox-tea-reset-20261209-[a-f0-9]{8}$/.test(c.stage)||!/^[a-f0-9]{40}$/.test(c.commit))throw new Error('Invalid reset scope');
const run=script=>execFileSync(ssh,['-o','BatchMode=yes','-o','ConnectTimeout=10',host,'bash','-s','--',c.stage,c.commit],{input:script.replace(/\r/g,'')+'\n',encoding:'utf8',timeout:600000,maxBuffer:3000000});
if(action==='prepare')console.log(run(String.raw`set -Eeuo pipefail
umask 077
test "$(git --git-dir=/srv/repos/shopsbox.git rev-parse refs/heads/production)" = "$2"
test ! -e "$1";install -d -m700 "$1"
docker exec projects-postgres-1 pg_dump -Fc -U postgres -d shopsbox > "$1/before.dump"
docker exec -i projects-postgres-1 pg_restore --list < "$1/before.dump" > "$1/restore-list.txt"
docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox > "$1/target.sql" <<'SQL'
SELECT format('SELECT %L,md5(COALESCE(jsonb_agg(to_jsonb(t) ORDER BY to_jsonb(t)::text),''[]''::jsonb)::text) FROM %I t WHERE %I=%L;',table_name,table_name,CASE WHEN bool_or(column_name='store_id') THEN 'store_id' ELSE 'tenant_id' END,CASE WHEN bool_or(column_name='store_id') THEN '01a25ac5-5895-79e7-8d3f-2457d2f508a7' ELSE '01a25ac5-5895-784f-8d3f-2457d2704ce8' END) FROM information_schema.columns WHERE table_schema='public' GROUP BY table_name HAVING bool_or(column_name='store_id') OR bool_or(column_name='tenant_id') ORDER BY table_name;
SELECT 'SELECT ''tenants'',md5(COALESCE(jsonb_agg(to_jsonb(t)),''[]''::jsonb)::text) FROM tenants t WHERE id=''01a25ac5-5895-784f-8d3f-2457d2704ce8'';';
SELECT 'SELECT ''product_images'',md5(COALESCE(jsonb_agg(to_jsonb(t) ORDER BY t.id),''[]''::jsonb)::text) FROM product_images t WHERE product_id IN (SELECT id FROM products WHERE store_id=''01a25ac5-5895-79e7-8d3f-2457d2f508a7'');';
SELECT 'SELECT ''variant_links'',md5(COALESCE(jsonb_agg(to_jsonb(t) ORDER BY t.id),''[]''::jsonb)::text) FROM product_variant_option_values t WHERE variant_id IN (SELECT id FROM product_variants WHERE store_id=''01a25ac5-5895-79e7-8d3f-2457d2f508a7'');';
SELECT 'SELECT ''auth_codes'',md5(COALESCE(jsonb_agg(to_jsonb(t) ORDER BY t.id),''[]''::jsonb)::text) FROM auth_codes t WHERE email IN (SELECT email FROM users WHERE tenant_id=''01a25ac5-5895-784f-8d3f-2457d2704ce8'') OR phone IN (SELECT verified_phone FROM users WHERE tenant_id=''01a25ac5-5895-784f-8d3f-2457d2704ce8'');';
SQL
docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox < "$1/target.sql" > "$1/target.snapshot"
sha256sum "$1/before.dump" > "$1/before.dump.sha256"
echo 'PASS full database backup and scoped target fingerprint; no deletion'
`));
else if(action==='upload'){execFileSync(scp,['-q','-o','BatchMode=yes',path.join(root,'ops/releases/reset-tea-account-20261209.sql'),host+':'+c.stage+'/reset.sql'],{timeout:180000});console.log('PASS uploaded guarded reset SQL');}
else if(action==='download'){
 for(const name of ['before.dump','before.dump.sha256'])execFileSync(scp,['-q','-o','BatchMode=yes',host+':'+c.stage+'/'+name,path.join(out,name)],{timeout:180000});
 const hash=crypto.createHash('sha256').update(fs.readFileSync(path.join(out,'before.dump'))).digest('hex');if(hash!==fs.readFileSync(path.join(out,'before.dump.sha256'),'utf8').split(/\s+/)[0])throw new Error('Backup checksum mismatch');fs.writeFileSync(path.join(out,'verified-hash.txt'),hash+'\n');console.log('PASS verified local backup '+hash);
}else if(action==='rehearse'){
 const hash=fs.readFileSync(path.join(out,'verified-hash.txt'),'utf8').trim();if(!/^[a-f0-9]{64}$/.test(hash))throw new Error('Invalid hash');
 const result=run('verified='+hash+'\n'+String.raw`set -Eeuo pipefail
umask 077
test "$(sha256sum "$1/before.dump" | cut -d' ' -f1)" = "$verified"
scratch=shopsbox_tea_reset_qa_20261209_$(basename "$1" | awk -F- '{print $NF}')
[[ "$scratch" =~ ^shopsbox_tea_reset_qa_20261209_[a-f0-9]{8}$ ]]
test "$(docker exec projects-postgres-1 psql -XAtq -U postgres -d postgres -c "SELECT count(*) FROM pg_database WHERE datname='$scratch'")" = 0
created=0
cleanup(){ if test "$created" = 1;then docker exec projects-postgres-1 dropdb -U postgres "$scratch";fi; }
trap cleanup EXIT
docker exec projects-postgres-1 createdb -U postgres "$scratch";created=1
docker exec -i projects-postgres-1 pg_restore --exit-on-error --no-owner --no-acl -U postgres -d "$scratch" < "$1/before.dump"
docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d "$scratch" < "$1/target.sql" > "$1/restored.snapshot"
cmp "$1/target.snapshot" "$1/restored.snapshot"
docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -v reset_confirmed=01a25ac5-5895-79e7-8d3f-2457d2f508a7 -U postgres -d "$scratch" < "$1/reset.sql"
printf '%s\n' "$verified" > "$1/rehearsed"
echo 'PASS backup restored and guarded deletion rehearsed; production unchanged'
`);fs.writeFileSync(path.join(out,'rehearsal.txt'),result);console.log(result);
}else if(action==='apply'){
 const hash=fs.readFileSync(path.join(out,'verified-hash.txt'),'utf8').trim();if(!/^[a-f0-9]{64}$/.test(hash))throw new Error('Invalid hash');
 const result=run('verified='+hash+'\n'+String.raw`set -Eeuo pipefail
umask 077
exec 9>/srv/apps/shopsbox/backend/var/shopsbox-git-deploy.lock;flock -n 9
test "$(git --git-dir=/srv/repos/shopsbox.git rev-parse refs/heads/production)" = "$2"
test "$(sha256sum "$1/before.dump" | cut -d' ' -f1)" = "$verified"
test "$(cat "$1/rehearsed")" = "$verified"
flag=/srv/apps/shopsbox/backend/var/editor-maintenance.flag
test ! -e "$flag"
(set -o noclobber;printf '%s\n' tea-account-reset > "$flag")
cleanup(){ if test "$(cat "$flag")" = tea-account-reset;then rm -- "$flag";fi; }
trap cleanup EXIT
sleep 65
docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox < "$1/target.sql" > "$1/current.snapshot"
cmp "$1/target.snapshot" "$1/current.snapshot"
docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -v reset_confirmed=01a25ac5-5895-79e7-8d3f-2457d2f508a7 -U postgres -d shopsbox < "$1/reset.sql"
date -u +%FT%TZ > "$1/applied-at"
echo 'PASS account reset committed; shared photos untouched; backup retained'
`);fs.writeFileSync(path.join(out,'receipt.txt'),result);console.log(result);
}else if(action==='status')console.log(run(String.raw`set -Eeuo pipefail
systemctl is-active shopsbox-commerce-heavy shopsbox-commerce-notifications
test ! -e /srv/apps/shopsbox/backend/var/editor-maintenance.flag
docker exec -i projects-postgres-1 psql -XAtq -v ON_ERROR_STOP=1 -U postgres -d shopsbox <<'SQL'
BEGIN READ ONLY;
SELECT count(*) FROM stores WHERE id='01a25ac5-5895-79e7-8d3f-2457d2f508a7';
SELECT count(*) FROM tenants WHERE id='01a25ac5-5895-784f-8d3f-2457d2704ce8';
SELECT count(*) FROM users WHERE tenant_id='01a25ac5-5895-784f-8d3f-2457d2704ce8';
ROLLBACK;
SQL
docker exec projects-postgres-1 psql -XAtq -U postgres -d postgres -c "SELECT count(*) FROM pg_database WHERE datname LIKE 'shopsbox_tea_reset_qa_20261209_%'"
curl -fsS --max-time 30 --resolve shopsbox.ru:443:127.0.0.1 'https://shopsbox.ru/owner/registration/slug/check?slug=tea'
printf '\n'
test "$(curl -sS --max-time 30 --resolve shopsbox.ru:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://shopsbox.ru/register)" = 200
echo 'PASS reset status, registration reachable and maintenance OFF'
`));
else throw new Error('Unknown action');
