<?php

declare(strict_types=1);

use App\Catalog\Domain\ProductStatus;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductImage;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Category;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use Symfony\Component\Uid\Uuid;

ob_start(); require __DIR__.'/store-chrome-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$store = $em->find(Store::class, $fixture['a']['store']);
if (($argv[1] ?? '') === 'footer-menu') {
    $theme = $store->themeSettings();
    $theme['chrome']['footer']['links'] = [['label' => 'О магазине из меню', 'type' => 'page', 'target' => $fixture['a']['page'], 'new_tab' => false]];
    $store->updateThemeSettings($theme);
}
$category = $em->getRepository(Category::class)->findOneBy(['store' => $store, 'slug' => $fixture['a']['category']]);
$media = $em->find(MediaFile::class, $fixture['a']['media']);
for ($i = 1; $i <= 29; ++$i) {
    $product = new Product(Uuid::v7()->toRfc4122(), $store->tenant(), $store, $category, 'Товар каталога '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'catalog-item-'.$i, 'Описание товара для проверки каталога.', ProductStatus::ACTIVE, '1990.00');
    $product->approvePublication(null);
    $em->persist($product);
    $em->persist(new ProductImage(Uuid::v7()->toRfc4122(), $product, $media));
}
$em->flush();
if (($argv[1] ?? '') === 'footer-menu') {
    $db->executeStatement("UPDATE stores SET plan='start', plan_expires_at=NULL WHERE id=:id", ['id' => $fixture['b']['store']]);
}
$db->executeStatement('UPDATE products SET slug=:slug WHERE id=:id', ['slug' => 'foreign-product', 'id' => $fixture['b']['product']]);
echo json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
