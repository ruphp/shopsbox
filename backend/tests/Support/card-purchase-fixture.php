<?php
declare(strict_types=1);
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Catalog\Domain\ProductStatus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use Symfony\Component\Uid\Uuid;
ob_start();require __DIR__.'/checkout-fixture.php';$fixture=json_decode(ob_get_clean(),true,flags:JSON_THROW_ON_ERROR);
$store=$em->find(Store::class,$fixture['a']['store']);
$simple=new Product(Uuid::v7()->toRfc4122(),$store->tenant(),$store,null,'Товар без вариантов','simple-product','Товар для проверки покупки из списка.',ProductStatus::ACTIVE,'500.00');$simple->approvePublication(null);$em->persist($simple);$em->flush();
$fixture['a']['simple']=$simple->id();echo json_encode($fixture,JSON_THROW_ON_ERROR);
