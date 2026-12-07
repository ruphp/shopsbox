<?php

declare(strict_types=1);

use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use Symfony\Component\Uid\Uuid;

ob_start(); require __DIR__ . '/appearance-preview-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$store = $em->find(Store::class, $fixture['a']['store']);
$photoIds = [];
foreach (['starter-kit-1.jpg', 'starter-kit-2.jpg'] as $name) {
    $photo = new MediaFile(Uuid::v7()->toRfc4122(), $store, 'qa/'.$name, '/assets/demo/'.$name, $name, 'image/jpeg', 1024);
    $em->persist($photo); $photoIds[] = $photo->id();
}
$basic = $em->find(ProductVariant::class, $fixture['a']['variant']);
$basic->update('Базовая', $basic->sku(), '0.00', true);
$basic->updateGallery(['mode' => 'replace', 'include_in_general' => false, 'media_ids' => [$photoIds[0]]]);
$gift = new ProductVariant(Uuid::v7()->toRfc4122(), $store->tenant(), $store, $em->find(Product::class, $fixture['a']['product']), 'Подарочная', 'GIFT-QA', '450.00', true);
$gift->updateGallery(['mode' => 'append', 'include_in_general' => true, 'media_ids' => [$photoIds[1]]]);
$em->persist($gift); $em->flush();
$structure = new \App\Catalog\Infrastructure\Persistence\Doctrine\Repository\DoctrineProductStructureRepository($em);
$structure->createOptionGroup($fixture['a']['tenant'], $store->id(), $fixture['a']['product'], 'Комплектация'); $em->flush();
$group = $structure->view($store->id(), $fixture['a']['product'])->optionGroups[0];
foreach (['Базовая', 'Подарочная'] as $value) $structure->createOptionValue($fixture['a']['tenant'], $store->id(), $fixture['a']['product'], $group['id'], $value);
$em->flush();
$values = $structure->view($store->id(), $fixture['a']['product'])->optionGroups[0]['values'];
$structure->updateVariant($store->id(), $fixture['a']['product'], $basic->id(), $basic->name(), $basic->sku(), '0.00', true, [$values[0]['id']]);
$structure->updateVariant($store->id(), $fixture['a']['product'], $gift->id(), $gift->name(), $gift->sku(), '450.00', true, [$values[1]['id']]); $em->flush();
$fixture['a']['gift'] = $gift->id(); $fixture['a']['photos'] = $photoIds;
if (($argv[1] ?? '') === 'placeholder') { $gift->updateGallery(['media_ids' => []]); $em->flush(); }
echo json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
