<?php
declare(strict_types=1);
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
ob_start();require __DIR__.'/guided-launch-fixture.php';$f=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$assert=static function(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);};
$store=$em->find(Store::class,$f['store']);
$theme=$store->themeSettings();$theme['launch_setup']['details_saved']=true;$store->updateThemeSettings($theme);$em->flush();
$starter->applyKit($f['store'],$f['tenant'],'flowers','botanical',false,true);$em->clear();$store=$em->find(Store::class,$f['store']);
$own=new App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product($id(),$store->tenant(),$store,null,'Мой товар','rozy-tihoe-priznanie','Мой текст',App\Catalog\Domain\ProductStatus::DRAFT,'123.00');$ownId=$own->id();$em->persist($own);$em->flush();
$before=$store->themeSettings();
$starter->applyKit($f['store'],$f['tenant'],'flowers','botanical',true,false,true);$starter->setDemoVisible($f['store'],$f['tenant'],true);$em->clear();
$store=$em->find(Store::class,$f['store']);$ids=$store->themeSettings()['starter_product_ids'];$assert(count($ids)===10,'Missing restored demo');
$assert($db->fetchOne('SELECT description FROM products WHERE id=?',[$ownId])==='Мой текст','Own product overwritten');
$demo=$em->find(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class,$ids[0]);$demo->updateDetails($demo->category(),'Название владельца',$demo->slug(),'Изменённый текст','234.00');$em->flush();
$starter->setDemoVisible($f['store'],$f['tenant'],false,$ids[0]);$em->clear();
$public=new App\Storefront\Infrastructure\Persistence\Doctrine\Repository\DoctrineStorefrontProductRepository($em);
$assert(count($public->listActiveByStore($f['store'],true))===9,'Hidden demo leaked in preview');
foreach([1,2] as $_){$starter->applyKit($f['store'],$f['tenant'],'flowers','botanical',true,false,true);$starter->setDemoVisible($f['store'],$f['tenant'],true);$em->clear();}
$assert((int)$db->fetchOne('SELECT count(*) FROM products WHERE store_id=?',[$f['store']])===11,'Restore duplicated products');
$assert($db->fetchOne('SELECT name FROM products WHERE id=?',[$ids[0]])==='Название владельца','Restore overwrote edited demo');
$demo=$em->find(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class,$ids[0]);$demo->changeStatus(App\Catalog\Domain\ProductStatus::ARCHIVED);$em->flush();
$starter->applyKit($f['store'],$f['tenant'],'flowers','botanical',true,false,true);$em->clear();
$assert((int)$db->fetchOne('SELECT count(*) FROM products WHERE store_id=?',[$f['store']])===12,'Archived demo not replaced on explicit add');
$starter->applyKit($f['store'],$f['tenant'],'flowers','botanical',true,false,true);$em->clear();
$assert((int)$db->fetchOne('SELECT count(*) FROM products WHERE store_id=?',[$f['store']])===12,'Archived restore retry duplicated products');
$assert((int)$db->fetchOne('SELECT coalesce(sum(size),0) FROM media_files WHERE store_id=?',[$f['store']])===0,'Shared photos counted as own upload bytes');
$assert($em->find(Store::class,$f['store'])->themeSettings()['hero_slides']===$before['hero_slides'],'Restore changed appearance');
echo 'PASS opt-out then explicit demo add; preserve own product and edited demo; preview hiding; archive/add idempotence; zero shared quota and appearance preserved'.PHP_EOL;
