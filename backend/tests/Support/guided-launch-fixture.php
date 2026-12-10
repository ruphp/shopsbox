<?php
declare(strict_types=1);
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Store,Role,User};
use App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineOwnerRegistrationRepository;
use App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository;
use Symfony\Component\Uid\Uuid;
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env');
if(getenv('SHOPSBOX_LEADS_QA')!=='1'||($_SERVER['APP_ENV']??'')!=='dev')throw new RuntimeException('Dedicated local QA only');
$kernel=new App\Kernel('dev',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
if(($argv[1]??'')==='inspect'){
    $store=$em->find(Store::class,$argv[2]??'');if(!$store || !str_starts_with($store->slug(),'guided-'))throw new RuntimeException('Not QA');
    echo json_encode(['theme'=>$store->themeSettings(),'name'=>$store->name(),'email'=>$store->contactEmail(),'phone'=>$store->contactPhone(),'account'=>$db->fetchAssociative('SELECT display_name,email FROM users WHERE tenant_id=?',[$store->tenant()->id()]),'publication_owner'=>$db->fetchOne('SELECT publication_owner_name FROM stores WHERE id=?',[$store->id()]),'status'=>$store->publicationStatus(),'products'=>$db->fetchAllAssociative('SELECT id,name,status,publication_status,slug FROM products WHERE store_id=? ORDER BY created_at,id',[$store->id()]),'notifications'=>(int)$db->fetchOne("SELECT count(*) FROM moderation_notifications WHERE item_type='store' AND item_id=?",[$store->id()])],JSON_THROW_ON_ERROR);exit;
}
if(($argv[1]??'')==='index-review'){
    $store=$em->find(Store::class,$argv[2]??'');if(!$store || !str_starts_with($store->slug(),'guided-'))throw new RuntimeException('Not QA');
    $queue=new App\Moderation\Infrastructure\Persistence\Doctrine\Repository\DoctrineModerationQueueRepository($em);
    $queue->reviewStore($store->id(),$argv[3]??'approve','QA decision',null);$em->flush();echo 'PASS local indexing review';exit;
}
$id=static fn():string=>Uuid::v7()->toRfc4122();
if(!$em->getRepository(Role::class)->findOneBy(['code'=>'store_owner','scope'=>'store'])){$em->persist(new Role($id(),'store_owner','Owner','store',[]));$em->flush();}
$starter=new StoreStarterContent($em,new DoctrineMediaFolderRepository($db));
$hasher=new Symfony\Component\PasswordHasher\Hasher\UserPasswordHasher(new Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory([User::class=>['algorithm'=>'bcrypt','cost'=>4]]));
$registration=new DoctrineOwnerRegistrationRepository($em,'qa-no-send',$hasher,$starter);
$slug='guided-'.bin2hex(random_bytes(5));$email=$slug.'@example.test';$storeId=$id();$tenantId=$id();
$em->wrapInTransaction(static function()use($registration,$id,$storeId,$tenantId,$email,$slug):void{$registration->register($tenantId,$storeId,$id(),'QA Owner',$email,'+7999'.random_int(1000000,9999999),'Новый магазин',$slug,$slug.'.shopsbox.ru','Asia/Yekaterinburg','Workflow-local-2026!');});
$store=$em->find(Store::class,$storeId);$theme=$store->themeSettings();$theme['launch_setup']['account_review_required']=true;$store->updateThemeSettings($theme);$em->flush();
if (($argv[1]??'')==='ready') {
    $store=$em->find(Store::class,$storeId);$theme=$store->themeSettings();$theme['launch_setup']['details_saved']=true;$theme['launch_setup']['account_saved']=true;$store->updateThemeSettings($theme);
    $store->updateSettings('QA магазин','Описание магазина',$email,$store->contactPhone(),'RUB','Asia/Yekaterinburg');$em->flush();
    $starter->applyKit($storeId,$tenantId,'flowers','botanical',false,true);$em->clear();$store=$em->find(Store::class,$storeId);
    $store->updatePublicationRequest('QA Owner',$email,$store->contactPhone(),$slug,true);$em->flush();
    $db->executeStatement('INSERT INTO store_launch_state(store_id) VALUES (?)',[$storeId]);
}
echo json_encode(['store'=>$storeId,'tenant'=>$tenantId,'email'=>$email,'slug'=>$slug],JSON_THROW_ON_ERROR).PHP_EOL;
