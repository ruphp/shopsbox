const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),{execFileSync}=require('node:child_process');
const root=path.resolve(__dirname,'../..'),out=path.join(root,'backend/var/thematic-start-release');fs.mkdirSync(out,{recursive:true});
const git='C:/Program Files/Git/cmd/git.exe',ssh='C:/Windows/System32/OpenSSH/ssh.exe',scp='C:/Windows/System32/OpenSSH/scp.exe',host='root@95.81.114.115',base='5613c68d6fbc39c620ea6b488a62aa49915348e9';
const g=args=>execFileSync(git,['-C',root,...args],{encoding:'utf8',maxBuffer:2000000});
const action=process.argv[2];
if(action==='package'){
 const commit=g(['rev-parse','HEAD']).trim(),c={commit,base,stage:'/root/shopsbox-thematic-start-'+commit.slice(0,12)};
 fs.writeFileSync(path.join(out,'candidate.json'),JSON.stringify(c,null,2));g(['bundle','create',path.join(out,'release.bundle'),base+'..HEAD']);console.log(c);
}else{
 const c=JSON.parse(fs.readFileSync(path.join(out,'candidate.json'),'utf8'));
 const run=script=>execFileSync(ssh,['-o','BatchMode=yes','-o','ConnectTimeout=10',host,'bash','-s','--',c.stage,c.commit],{input:script,encoding:'utf8',timeout:600000,maxBuffer:3000000});
 if(action==='upload'){
  run('set -eu\ntest ! -e "$1"\ninstall -d -m700 "$1"\n');
  execFileSync(scp,['-q','-o','BatchMode=yes',path.join(out,'release.bundle'),host+':'+c.stage+'/release.bundle'],{timeout:180000});console.log('PASS uploaded source bundle');
 }else if(action==='prepare')console.log(run('set -eu\ngit --git-dir=/srv/repos/shopsbox.git fetch "$1/release.bundle" "HEAD:refs/heads/staged-thematic-start-${2:0:12}"\ngit --git-dir=/srv/repos/shopsbox.git show "$2:ops/releases/deploy-thematic-start-20261209.sh" > "$1/deploy.sh"\nbash "$1/deploy.sh" "$1" "$2" --check </dev/null\nbash "$1/deploy.sh" "$1" "$2" --backup </dev/null\n'));
 else if(action==='download'){
  for(const name of ['backup.tar.gz','backup.tar.gz.sha256'])execFileSync(scp,['-q','-o','BatchMode=yes',host+':'+c.stage+'/'+name,path.join(out,name)],{timeout:180000});
  const hash=crypto.createHash('sha256').update(fs.readFileSync(path.join(out,'backup.tar.gz'))).digest('hex');if(hash!==fs.readFileSync(path.join(out,'backup.tar.gz.sha256'),'utf8').split(/\s+/)[0])throw new Error('Backup hash mismatch');
  fs.writeFileSync(path.join(out,'verified-hash.txt'),hash+'\n');console.log('PASS downloaded backup '+hash);
 }else if(action==='apply'){
  const hash=fs.readFileSync(path.join(out,'verified-hash.txt'),'utf8').trim();if(!/^[a-f0-9]{64}$/.test(hash))throw new Error('Invalid verified hash');
  const result=run('set -eu\nprintf "%s\\n" '+hash+' > "$1/backup-download-verified"\nbash "$1/deploy.sh" "$1" "$2" --apply </dev/null\n');fs.writeFileSync(path.join(out,'receipt.txt'),result);console.log(result);
 }else if(action==='push')console.log(g(['push','origin','firstAfterRuphp/storefront-lead-forms-20261208']));
 else throw new Error('Unknown action');
}
