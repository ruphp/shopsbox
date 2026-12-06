<?php
declare(strict_types=1);
ob_start();require __DIR__.'/checkout-fixture.php';$fixture=json_decode(ob_get_clean(),true,flags:JSON_THROW_ON_ERROR);
$db=$em->getConnection();$repository=$em->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class);
$db->executeStatement('UPDATE products SET sku=? WHERE id=?',['100001',$fixture['a']['product']]);
$db->executeStatement('UPDATE product_variants SET sku=? WHERE id=?',['100002',$fixture['a']['variant']]);
if($repository->nextSku($fixture['a']['store'])!=='100003' || $repository->nextSku($fixture['a']['store'])!=='100004') throw new RuntimeException('Existing numeric articles were not skipped');
if($repository->nextSku($fixture['b']['store'])!=='100001') throw new RuntimeException('Store counters are not isolated');
if($db->fetchOne('SELECT sku FROM products WHERE id=?',[$fixture['a']['product']])!=='100001' || $db->fetchOne('SELECT sku FROM product_variants WHERE id=?',[$fixture['a']['variant']])!=='100002') throw new RuntimeException('Existing articles changed');
echo json_encode(['a'=>$fixture['a']['store'],'b'=>$fixture['b']['store']],JSON_THROW_ON_ERROR);
