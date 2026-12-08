<?php
declare(strict_types=1);
ob_start();require __DIR__.'/appearance-preview-fixture.php';$fixture=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$a=$fixture['a'];$store=$em->find(App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store::class,$a['store']);
$product=new App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product(Symfony\Component\Uid\Uuid::v7()->toRfc4122(),$store->tenant(),$store,null,'Без фотографии','no-photo','Тест заглушки',App\Catalog\Domain\ProductStatus::ACTIVE,'500.00');$product->approvePublication(null);$em->persist($product);
$file=new App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile(Symfony\Component\Uid\Uuid::v7()->toRfc4122(),$store,'qa/placeholder.jpg','/assets/demo/starter-kit-1.jpg','Моя заглушка','image/jpeg',1024);$em->persist($file);$em->flush();
if(($argv[1]??'')==='dark'){$theme=App\Tenant\Application\Service\StoreStylePresets::initialTheme('Магазин QA','violet-night');$em->getConnection()->executeStatement('UPDATE stores SET theme_settings=? WHERE id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$a['store']]);}
$fixture['a']['placeholder']=$file->id();$fixture['a']['simple']=$product->id();echo json_encode($fixture,JSON_THROW_ON_ERROR)."\n";
