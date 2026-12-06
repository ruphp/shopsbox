<?php

declare(strict_types=1);

use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Category;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;

ob_start();
require __DIR__.'/checkout-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$store = $em->find(Store::class, $fixture['b']['store']);
$category = new Category($id(), $store->tenant(), $store, 'Чай', 'tea');
$em->persist($category);
$em->flush();
$fixture['b']['category'] = $category->id();
echo json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
