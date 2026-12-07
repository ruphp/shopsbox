<?php
declare(strict_types=1);
ob_start();require __DIR__.'/variant-gallery-fixture.php';$fixture=json_decode(ob_get_clean(),true,flags:JSON_THROW_ON_ERROR);
$a=$fixture['a'];$db=$em->getConnection();
$db->executeStatement('UPDATE products SET price=50 WHERE id=?',[$a['product']]);
$db->executeStatement('UPDATE product_variants SET name=?,price=350,price_adjustment=300 WHERE id=?',['Древний',$a['variant']]);
$db->executeStatement('UPDATE product_variants SET name=?,price=150,price_adjustment=100 WHERE id=?',['Свежий',$a['gift']]);
$base=new App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant(Symfony\Component\Uid\Uuid::v7()->toRfc4122(),$store->tenant(),$store,$em->find(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class,$a['product']),'Без дополнительных опций','BASE-QA','0.00',false);
$base->setPrice('50.00');$em->persist($base);$em->flush();$fixture['a']['base']=$base->id();
echo json_encode($fixture,JSON_THROW_ON_ERROR);
