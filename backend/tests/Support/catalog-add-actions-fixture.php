<?php
declare(strict_types=1);

ob_start();
require __DIR__.'/checkout-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$variant = $em->find(\App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant::class, $fixture['b']['variant']);
$product = $em->find(\App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class, $fixture['b']['product']);
$em->remove($variant);
$em->remove($product);
$em->flush();
echo json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
