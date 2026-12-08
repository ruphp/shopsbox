<?php
declare(strict_types=1);

require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
$dir=__DIR__;$mode=$argv[1]??'';
if($dir!=='/var/www/shopsbox/backend/var/private/delete-tea-account-20261208')throw new RuntimeException('Exact private operator directory required');
$expected=json_decode(file_get_contents($dir.'/expected-ids.json'),true,512,JSON_THROW_ON_ERROR);
foreach(['TEA_STORE'=>'store','TEA_TENANT'=>'tenant','TEA_OWNER'=>'owner']as$constant=>$field){if(!Symfony\Component\Uid\Uuid::isValid($expected[$field]??''))throw new RuntimeException('Verified private target IDs required');define($constant,$expected[$field]);}

function savePrivate(string $path,array $data):void{if(file_put_contents($path,json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Receipt write failed');chmod($path,0600);}
function scope($db):array{
    $store=$db->fetchAssociative('SELECT * FROM stores WHERE id=? AND tenant_id=? AND slug=? AND public_subdomain=?',[TEA_STORE,TEA_TENANT,'ivan-tea','tea']);
    $user=$db->fetchAssociative('SELECT * FROM users WHERE id=? AND tenant_id=?',[TEA_OWNER,TEA_TENANT]);
    if(!$store||!$user||(int)$db->fetchOne('SELECT count(*) FROM stores WHERE tenant_id=?',[TEA_TENANT])!==1||(int)$db->fetchOne('SELECT count(*) FROM users WHERE tenant_id=?',[TEA_TENANT])!==1)throw new RuntimeException('Tea scope changed');
    $roles=$db->fetchAllAssociative('SELECT a.store_id,a.tenant_id,r.code,r.scope FROM user_roles a JOIN roles r ON r.id=a.role_id WHERE a.user_id=?',[TEA_OWNER]);
    if(count($roles)!==1||$roles[0]!==['store_id'=>TEA_STORE,'tenant_id'=>TEA_TENANT,'code'=>'store_owner','scope'=>'store'])throw new RuntimeException('Owner has foreign or privileged roles');
    if($db->fetchFirstColumn('SELECT tgname FROM pg_trigger WHERE NOT tgisinternal')!==[])throw new RuntimeException('Unexpected business triggers');
    return ['store'=>$store,'user'=>$user,'roles'=>$roles];
}
function rows($db):array{
    $all=[];foreach($db->fetchFirstColumn("SELECT tablename FROM pg_tables WHERE schemaname='public' ORDER BY tablename")as$table)$all[$table]=$db->fetchFirstColumn('SELECT to_jsonb(t)::text FROM '.$db->quoteIdentifier($table).' t ORDER BY to_jsonb(t)::text');return $all;
}
function selected(array $all,array $scope):array{
    if(($all['messenger_messages']??[])!==[])throw new RuntimeException('Message queue must be drained before this one-off reset');
    $out=array_fill_keys(array_keys($all),[]);$decoded=[];
    foreach($all as$table=>$items)foreach($items as$raw){$row=json_decode($raw,true,512,JSON_THROW_ON_ERROR);$decoded[$table][]=[$raw,$row];
        $own=($row['store_id']??null)===TEA_STORE||($row['tenant_id']??null)===TEA_TENANT;
        if($own&&isset($row['store_id'])&&$row['store_id']!==TEA_STORE)throw new RuntimeException('Cross-store tenant reference');
        if($own||($table==='tenants'&&$row['id']===TEA_TENANT)||($table==='stores'&&$row['id']===TEA_STORE)||($table==='users'&&$row['id']===TEA_OWNER))$out[$table][]=$raw;
    }
    $ids=static function(string $table)use(&$out):array{return array_column(array_map(static fn($raw)=>json_decode($raw,true,512,JSON_THROW_ON_ERROR),$out[$table]),'id');};
    $products=$ids('products');$variants=$ids('product_variants');$orders=$ids('customer_orders');$jobs=$ids('commerce_jobs');$events=$ids('notification_events');
    $children=['product_images'=>['product_id',$products],'product_variant_option_values'=>['variant_id',$variants],'customer_order_items'=>['order_id',$orders],'customer_order_status_changes'=>['order_id',$orders],'commerce_job_rows'=>['job_id',$jobs],'notification_deliveries'=>['event_id',$events]];
    foreach($decoded as$table=>$items)foreach($items as[$raw,$row]){
        $own=false;
        if(isset($children[$table]))[$key,$values]=$children[$table];else{$key='';$values=[];}
        if($key!==''&&in_array($row[$key]??null,$values,true))$own=true;
        if($table==='auth_codes'&&(($row['email']??null)===$scope['user']['email']||($scope['user']['verified_phone']&&($row['phone']??null)===$scope['user']['verified_phone'])))$own=true;
        if(in_array($table,['moderation_notifications','moderator_action_logs'],true)&&in_array($row['item_id']??null,[TEA_STORE,...$products],true)){
            if(!in_array($row['item_type'],['store','product'],true))throw new RuntimeException('Unknown moderation scope');$own=true;
        }
        if($own&&!in_array($raw,$out[$table],true))$out[$table][]=$raw;
    }
    return $out;
}
function sessions(array $scope):array{
    if(ini_get('session.save_handler')!=='files'||ini_get('session.save_path')!==''||ini_get('session.serialize_handler')!=='php'||sys_get_temp_dir()!=='/tmp')throw new RuntimeException('Unexpected native session storage');
    ini_set('session.use_cookies','0');ini_set('session.cache_limiter','');
    session_set_save_handler(new class implements SessionHandlerInterface {
        public function open(string $path,string $name):bool{return true;}
        public function close():bool{return true;}
        public function read(string $id):string|false{return '';}
        public function write(string $id,string $data):bool{return true;}
        public function destroy(string $id):bool{return true;}
        public function gc(int $max_lifetime):int|false{return 0;}
    },true);
    session_id('tea-reset-inspection');session_start();$found=[];
    foreach(glob('/tmp/sess_*')as$path){if(is_link($path)||!is_file($path))throw new RuntimeException('Unsafe session path');$raw=file_get_contents($path);$_SESSION=[];
        if(!@session_decode($raw)){if(str_contains($raw,$scope['user']['email'])||($scope['user']['verified_phone']&&str_contains($raw,$scope['user']['verified_phone'])))throw new RuntimeException('Target session cannot be decoded');continue;}
        $attributes=$_SESSION['_sf2_attributes']??[];$email=$attributes['shopsbox_auth_email']??null;$phone=$attributes['shopsbox_auth_phone']??null;
        if($email===$scope['user']['email']||(($email===null||$email==='')&&$scope['user']['verified_phone']&&$phone===$scope['user']['verified_phone']))$found[$path]=hash('sha256',$raw);
    }
    $_SESSION=[];session_abort();return $found;
}
function storage($db):array{
    $base=realpath($_SERVER['FILE_STORAGE_LOCAL_PATH']??$_ENV['FILE_STORAGE_LOCAL_PATH']??'');
    if($base!=='/var/www/shopsbox/backend/var/storage/files')throw new RuntimeException('Unexpected storage root');
    $target=$base.'/stores/'.TEA_STORE;
    if(is_link($target)||!is_dir($target)||realpath($target)!==$target)throw new RuntimeException('Unsafe tea media root');
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target,FilesystemIterator::SKIP_DOTS))as$file)if($file->isLink())throw new RuntimeException('Media symlink outside reset scope');
    foreach($db->fetchFirstColumn('SELECT storage_key FROM media_files WHERE store_id=?',[TEA_STORE])as$key)if(!str_starts_with($key,'stores/'.TEA_STORE.'/')&&!str_starts_with($key,'system-starter/'.TEA_STORE.'/'))throw new RuntimeException('Unexpected media ownership');
    if((int)$db->fetchOne('SELECT count(*) FROM media_files WHERE store_id<>? AND storage_key LIKE ?',[TEA_STORE,'stores/'.TEA_STORE.'/%'])!==0)throw new RuntimeException('Foreign media reference');
    return ['base'=>$base,'target'=>$target];
}
function removeRows($db,array $selected):void{
    foreach(['moderation_notifications','moderator_action_logs','auth_codes','product_images','one_c_uploads','one_c_connections','stock_reservations','stock_movements','stock_balances','stock_documents','customer_orders','products','media_files']as$table){
        foreach($selected[$table]as$raw)if($db->executeStatement('DELETE FROM '.$db->quoteIdentifier($table).' t WHERE to_jsonb(t)=CAST(? AS jsonb)',[$raw])!==1)throw new RuntimeException('Target row changed in '.$table);
    }
    if($db->executeStatement('DELETE FROM tenants WHERE id=?',[TEA_TENANT])!==1)throw new RuntimeException('Tenant delete failed');$db->executeStatement('SET CONSTRAINTS ALL IMMEDIATE');
}
function verifyRows(array $before,array $after,array $selected):array{
    if(array_keys($before)!==array_keys($after))throw new RuntimeException('Schema changed');$counts=[];
    foreach($before as$table=>$items){$expected=array_values(array_diff($items,$selected[$table]));if($expected!==$after[$table])throw new RuntimeException('Unexpected foreign mutation or incomplete deletion in '.$table);if($selected[$table]!==[])$counts[$table]=count($selected[$table]);}return $counts;
}

if($mode==='plan'){
    $scope=scope($db);$all=rows($db);$selected=selected($all,$scope);$media=storage($db);$sessions=sessions($scope);
    savePrivate($dir.'/scope.json',$scope);echo json_encode(['store'=>TEA_STORE,'tenant'=>TEA_TENANT,'owner'=>TEA_OWNER,'rows'=>array_filter(array_map('count',$selected)),'sessions'=>count($sessions),'media'=>$media],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;exit;
}
if(!in_array($mode,['backup-files','rehearse','apply','verify'],true))throw new RuntimeException('Known reset mode required');
$scope=json_decode(file_get_contents($dir.'/scope.json'),true,512,JSON_THROW_ON_ERROR);
if($mode==='verify'){
    foreach(['stores'=>TEA_STORE,'tenants'=>TEA_TENANT,'users'=>TEA_OWNER]as$table=>$id)if($db->fetchOne('SELECT id FROM '.$table.' WHERE id=?',[$id]))throw new RuntimeException('Target still exists');
    $registration=new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineOwnerRegistrationRepository($kernel->getContainer()->get('doctrine')->getManager(),'unused',new Symfony\Component\PasswordHasher\Hasher\UserPasswordHasher(new Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory([])),new App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent($kernel->getContainer()->get('doctrine')->getManager(),new App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository($db)));
    if($registration->emailExists($scope['user']['email'])||($scope['user']['verified_phone']&&$registration->phoneExists($scope['user']['verified_phone']))||$registration->storeSlugExists('ivan-tea')||$registration->storeDomainExists('tea.shopsbox.ru'))throw new RuntimeException('Registration identity or address still occupied');
    if(sessions($scope)!==[]||file_exists('/var/www/shopsbox/backend/var/storage/files/stores/'.TEA_STORE))throw new RuntimeException('Old session/media still accessible');echo "PASS account/store absent; email, phone and tea address free; target sessions/media removed; fresh registration available\n";exit;
}
if(trim((string)@file_get_contents('var/editor-maintenance.flag'))!=='delete-tea-account-20261208')throw new RuntimeException('Maintenance guard required');
if(scope($db)!==$scope)throw new RuntimeException('Account/store changed since scoped plan');
$media=storage($db);
if($mode==='backup-files'){
    if(!is_dir($dir.'/backup/sessions'))throw new RuntimeException('Backup directory required');$sessions=sessions($scope);
    foreach($sessions as$path=>$hash){$dest=$dir.'/backup/sessions/'.basename($path);if(!copy($path,$dest)||hash_file('sha256',$dest)!==$hash)throw new RuntimeException('Session backup failed');chmod($dest,0600);}
    savePrivate($dir.'/backup/session-manifest.json',$sessions);savePrivate($dir.'/backup/database-rows.json',rows($db));savePrivate($dir.'/backup/scope.json',$scope);echo 'PASS scoped session backup: '.count($sessions).PHP_EOL;exit;
}
if(trim((string)@file_get_contents($dir.'/backup-download-verified'))!==hash_file('sha256',$dir.'/backup.tar.gz'))throw new RuntimeException('Downloaded archive verification required');
$sessionManifest=json_decode(file_get_contents($dir.'/backup/session-manifest.json'),true,512,JSON_THROW_ON_ERROR);if(sessions($scope)!==$sessionManifest)throw new RuntimeException('Target sessions changed since backup');
$backupRows=json_decode(file_get_contents($dir.'/backup/database-rows.json'),true,512,JSON_THROW_ON_ERROR);
$db->beginTransaction();$moved=[];$locks=[];$committed=false;
try{
    $db->executeQuery('SELECT id FROM tenants WHERE id=? FOR UPDATE',[TEA_TENANT]);$db->executeQuery('SELECT id FROM stores WHERE id=? FOR UPDATE',[TEA_STORE]);$db->executeQuery('SELECT id FROM users WHERE id=? FOR UPDATE',[TEA_OWNER]);
    $before=rows($db);if($before!==$backupRows)throw new RuntimeException('Database changed since downloaded backup');$selected=selected($before,$scope);removeRows($db,$selected);$counts=verifyRows($before,rows($db),$selected);
    if($mode==='rehearse'){$db->rollBack();echo 'PASS rollback rehearsal; exact authorized row removals only: '.json_encode($counts,JSON_THROW_ON_ERROR).PHP_EOL;exit;}
    if(file_exists($dir.'/quarantine'))throw new RuntimeException('Quarantine already exists');mkdir($dir.'/quarantine',0700);mkdir($dir.'/quarantine/sessions',0700);
    foreach($sessionManifest as$path=>$hash){$handle=fopen($path,'r+');if(!$handle||!flock($handle,LOCK_EX|LOCK_NB)||hash_file('sha256',$path)!==$hash)throw new RuntimeException('Target session busy or changed');$locks[]=$handle;$destination=$dir.'/quarantine/sessions/'.basename($path);if(!rename($path,$destination))throw new RuntimeException('Session quarantine failed');$moved[$path]=$destination;}
    if(!rename($media['target'],$dir.'/quarantine/media-store'))throw new RuntimeException('Media quarantine failed');$moved[$media['target']]=$dir.'/quarantine/media-store';
    savePrivate($dir.'/receipt.json',['state'=>'prepared','counts'=>$counts,'store'=>TEA_STORE,'tenant'=>TEA_TENANT,'owner'=>TEA_OWNER,'sessions'=>count($sessionManifest),'foreign_rows_unchanged'=>true,'backup_sha256'=>hash_file('sha256',$dir.'/backup.tar.gz')]);
    $db->commit();$committed=true;$receipt=json_decode(file_get_contents($dir.'/receipt.json'),true,512,JSON_THROW_ON_ERROR);$receipt['state']='committed';savePrivate($dir.'/receipt.json',$receipt);
    echo 'PASS tea store, sole tenant and owner deleted; '.count($sessionManifest).' target sessions revoked; media quarantined; every foreign row unchanged'.PHP_EOL;
}catch(Throwable$error){if($db->isTransactionActive())$db->rollBack();if(!$committed)foreach(array_reverse($moved,true)as$path=>$destination)if(!file_exists($path)&&file_exists($destination))rename($destination,$path);throw$error;
}finally{foreach($locks as$handle){flock($handle,LOCK_UN);fclose($handle);}}
