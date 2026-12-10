<?php
declare(strict_types=1);
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Store,Role};
use App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent;
use App\Tenant\Infrastructure\Persistence\Doctrine\Repository\{DoctrineStoreRepository,DoctrineOwnerRegistrationRepository};
use App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository;
use App\Storefront\Infrastructure\Persistence\Doctrine\Repository\DoctrineStorefrontProductRepository;
use App\Tenant\Application\Dto\StoreLaunchProgress;
use Symfony\Component\Uid\Uuid;
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env');
if (getenv('SHOPSBOX_LEADS_QA')!=='1' || ($_SERVER['APP_ENV'] ?? '')!=='dev') throw new RuntimeException('Dedicated QA only');
$kernel=new App\Kernel('dev',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$id=static fn():string=>Uuid::v7()->toRfc4122();
$role=$em->getRepository(Role::class)->findOneBy(['code'=>'store_owner','scope'=>'store']);
if(!$role){$em->persist(new Role($id(),'store_owner','Владелец','store',[]));$em->flush();}
$starter=new StoreStarterContent($em,new DoctrineMediaFolderRepository($db));
$hasher=new Symfony\Component\PasswordHasher\Hasher\UserPasswordHasher(new Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory([App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User::class=>['algorithm'=>'bcrypt','cost'=>4]]));
$registration=new DoctrineOwnerRegistrationRepository($em,'qa-no-send',$hasher,$starter);
$repo=new DoctrineStoreRepository($em);$public=new DoctrineStorefrontProductRepository($em);
$fresh=static function(string $key)use($registration,$id,$em):array{
    $slug='start-'.$key.'-'.bin2hex(random_bytes(4));$storeId=$id();$tenant=$id();$email=$slug.'@example.test';
    $em->wrapInTransaction(static function()use($registration,$storeId,$tenant,$email,$slug,$id):void{$registration->register($tenant,$storeId,$id(),'QA Owner',$email,'+7999'.random_int(1000000,9999999),'Новый магазин',$slug,$slug.'.shopsbox.local','Asia/Yekaterinburg','Workflow-local-2026!');});
    // Historical v2 coverage remains separate from the new three-stage fixture.
    $store = $em->find(Store::class, $storeId);$theme = $store->themeSettings();$theme['launch_setup']=['version'=>2];$store->updateThemeSettings($theme);$em->flush();
    return ['store'=>$storeId,'tenant'=>$tenant,'slug'=>$slug,'email'=>$email];
};
$results=[];
foreach(['flowers','gifts','cosmetics'] as $theme){
    $f=$fresh($theme);$view=$repo->findSettingsByOwnerEmail($f['email']);
    $assert((int)$db->fetchOne('SELECT count(*) FROM products WHERE store_id=?',[$f['store']])===0,'Registration seeded unwanted products');
    $assert(StoreLaunchProgress::fromSettings($view,0)->completedCount()===0,'Fresh steps already complete');
    $style=array_key_first(App\Tenant\Application\Service\StorefrontKitCatalog::styles($theme));
    $starter->applyKit($f['store'],$f['tenant'],$theme,$style,true,true);$em->clear();
    $view=$repo->findSettingsByOwnerEmail($f['email']);$before=$view->themeSettings;
    $pages=$db->fetchAllAssociative('SELECT slug,draft_title,published_title,draft_body,revision FROM store_merchant_pages WHERE store_id=? ORDER BY slug',[$f['store']]);
    $assert(count($pages)===2,'Two thematic user pages missing');
    $assert(array_column($pages,'slug')===array_column(App\Tenant\Application\Service\StorefrontKitCatalog::pages($theme),'slug'),'Wrong thematic page addresses');
    $assert($pages[0]['published_title']!==null && $pages[1]['published_title']!==null,'Demo pages are not selectable');
    $assert(count($before['starter_product_ids'])===10,'Expected 10 examples');
    $assert((int)$db->fetchOne('SELECT count(*) FROM categories WHERE store_id=?',[$f['store']])===3,'Category set missing');
    $assert(count($before['category_images'])===3,'Category covers missing');
    $assert(count($public->listActiveByStore($f['store'],true))===10,'Owner preview incomplete');
    $assert($public->catalogPage($f['store'],null,1,12,true)['total']===10,'Owner catalog incomplete');
    $assert($public->listActiveByStore($f['store'])===[],'Drafts leaked publicly');
    $assert(StoreLaunchProgress::fromSettings($view,10)->completedCount()===0,'Demo ticked launch steps');
    $assert((int)$db->fetchOne('SELECT coalesce(sum(size),0) FROM media_files WHERE store_id=?',[$f['store']])===0,'Demo consumed upload quota');
    $assert((new App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreMediaLibraryRepository($em))->countByStore($f['store'])===0,'Demo consumed file count quota');
    $assert((int)$db->fetchOne('SELECT count(*) FROM store_media_folders WHERE store_id=? AND product_id IS NOT NULL',[$f['store']])===10,'Product folders missing');
    $starter->applyKit($f['store'],$f['tenant'],$theme,$style,true,true);$em->clear();
    $assert($repo->findSettingsByOwnerEmail($f['email'])->themeSettings==$before,'Retry changed saved setup');
    $assert($db->fetchAllAssociative('SELECT slug,draft_title,published_title,draft_body,revision FROM store_merchant_pages WHERE store_id=? ORDER BY slug',[$f['store']])===$pages,'Retry modified demo pages');
    $assert((int)$db->fetchOne('SELECT count(*) FROM products WHERE store_id=?',[$f['store']])===10,'Retry duplicated products');
    try{$starter->applyKit($f['store'],$f['tenant'],$theme,$style,false,false);throw new RuntimeException('Changed retry was accepted');}catch(InvalidArgumentException){}
    $assert((int)$db->fetchOne('SELECT count(*) FROM products WHERE store_id=?',[$f['store']])===10,'Rejected retry damaged products');
    $results[$theme]=$f;
}
foreach([[false,false],[false,true],[true,false]] as [$products,$content]){
    $key=($products?'products':'no-products').'-'.($content?'content':'no-content');$f=$fresh($key);
    $starter->applyKit($f['store'],$f['tenant'],'flowers','botanical',$products,$content);$em->clear();$theme=$repo->findSettingsByOwnerEmail($f['email'])->themeSettings;
    $assert((int)$db->fetchOne('SELECT count(*) FROM products WHERE store_id=?',[$f['store']])===($products?10:0),'Optional product choice ignored');
    $assert(in_array('hero',$theme['sections'],true)===$content,'Optional content choice ignored');
    $assert((int)$db->fetchOne('SELECT count(*) FROM store_merchant_pages WHERE store_id=?',[$f['store']])===($content?2:0),'Demo pages ignored content choice');
    $results[$key]=$f;
}
$results['fresh']=$fresh('browser');
$ownPage=$fresh('own-page');$revision=$id();
$db->executeStatement('INSERT INTO store_merchant_pages (store_id,slug,revision,draft_title,draft_body,updated_at) VALUES (?,?,?,?,?,CURRENT_TIMESTAMP)',[$ownPage['store'],'about',$revision,'Моя история','Текст владельца, не заменять.']);
$starter->applyKit($ownPage['store'],$ownPage['tenant'],'flowers','botanical',false,true);$em->clear();
$assert($db->fetchOne('SELECT revision FROM store_merchant_pages WHERE store_id=? AND slug=?',[$ownPage['store'],'about'])===$revision,'Demo overwrote existing page');
$assert($db->fetchOne('SELECT draft_body FROM store_merchant_pages WHERE store_id=? AND slug=?',[$ownPage['store'],'about'])==='Текст владельца, не заменять.','Demo replaced merchant text');
$assert((int)$db->fetchOne('SELECT count(*) FROM store_merchant_pages WHERE store_id=?',[$ownPage['store']])===2,'Non-conflicting demo page missing');
$conflict=$fresh('conflict');$store=$em->find(Store::class,$conflict['store']);
$own=new App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product($id(),$store->tenant(),$store,null,'Мой товар','my-product','Не менять',App\Catalog\Domain\ProductStatus::DRAFT,'123.00');$em->persist($own);$em->flush();$before=$store->themeSettings();
try{$starter->applyKit($conflict['store'],$conflict['tenant'],'flowers','botanical',true,true);throw new RuntimeException('Existing product conflict accepted');}catch(InvalidArgumentException){}
$assert((int)$db->fetchOne('SELECT count(*) FROM products WHERE store_id=?',[$conflict['store']])===1,'Existing product was replaced');
$assert($repo->findSettingsByOwnerEmail($conflict['email'])->themeSettings==$before,'Rejected setup changed existing appearance');
try{$starter->applyKit($conflict['store'],$results['fresh']['tenant'],'flowers','botanical',true,true);throw new RuntimeException('Foreign tenant accepted');}catch(InvalidArgumentException){}
$results['checks']='PASS three catalogs, all four fill modes, zero initial ticks, privacy, quota, folders and idempotent retry';
echo json_encode($results,JSON_THROW_ON_ERROR).PHP_EOL;
