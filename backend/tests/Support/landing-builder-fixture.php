<?php

declare(strict_types=1);

use App\Catalog\Domain\ProductStatus;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductImage;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Application\Service\StoreChromeNormalizer;
use Symfony\Component\Uid\Uuid;

ob_start(); require __DIR__.'/checkout-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$account = $fixture['a']; $store = $em->find(Store::class, $account['store']);
$id = static fn (): string => Uuid::v7()->toRfc4122();
$images = [];
foreach ([['Подарочный набор', 'gift-set', '2490.00', 'starter-kit-1'], ['Керамическая кружка', 'ceramic-mug', '790.00', 'mug-1'], ['Базовое худи', 'basic-hoodie', '4990.00', 'hoodie-1']] as [$name, $slug, $price, $asset]) {
    $product = new Product($id(), $store->tenant(), $store, null, $name, $slug, 'Небольшие радости для себя и близких.', ProductStatus::ACTIVE, $price);
    $product->approvePublication(null);
    $media = new MediaFile($id(), $store, 'landing/'.$asset.'.jpg', '/assets/demo/'.$asset.'.jpg', $name, 'image/jpeg', filesize($root.'/public/assets/demo/'.$asset.'.jpg'));
    $image = new ProductImage($id(), $product, $media); $image->makePrimary();
    foreach ([$product, $media, $image] as $entity) $em->persist($entity);
    $images[] = ['id' => $media->id(), 'url' => '/assets/demo/'.$asset.'.jpg'];
}
$em->flush();
$theme = [
    'template' => 'classic', 'primary_color' => '#16876b', 'font_family' => 'system',
    'chrome' => ['footer' => array_replace(StoreChromeNormalizer::FOOTER, ['show_domain' => false, 'text' => 'Небольшие радости для дома и близких.'])],
    'hero_title' => 'Подарки с вниманием к деталям',
    'hero_slides' => [['title' => 'Подарки с вниманием к деталям', 'text' => 'Для дома, для себя и для тех, кто вам дорог.', 'button_label' => 'Выбрать подарок', 'secondary_label' => '', 'image_id' => $images[0]['id'], 'image_url' => $images[0]['url']]],
    'hero_autoplay' => false,
    'product_blocks' => [['id' => 'featured', 'title' => 'Небольшие радости', 'columns' => 3, 'layout' => 'grid', 'source' => 'latest', 'limit' => 3, 'show_description' => false, 'autoplay' => false]],
    'sections' => ['hero', 'layout:our-story', 'product:featured'],
    'layout_document' => ['version' => 1, 'sections' => [[
        'id' => 'our-story', 'label' => 'О магазине', 'surface' => 'home', 'placement' => 'before', 'visibility' => 'always',
        'rows' => [['id' => 'story-row', 'columns' => [
            ['id' => 'story-text', 'span' => 6, 'elements' => [
                ['id' => 'story-heading', 'type' => 'heading', 'text' => 'Лист и дом', 'level' => 2],
                ['id' => 'story-copy', 'type' => 'text', 'text' => 'Простые вещи, которые делают каждый день немного теплее.']],
            ],
            ['id' => 'story-photo', 'span' => 6, 'elements' => [['id' => 'story-image', 'type' => 'image', 'image_id' => $images[1]['id'], 'image_url' => $images[1]['url'], 'alt' => 'Керамическая кружка']]],
        ]]],
    ]]],
];
$em->getConnection()->executeStatement('UPDATE stores SET name=:name,theme_settings=:theme,contact_email=NULL,contact_phone=NULL WHERE id=:id', ['name' => 'Лист и дом', 'theme' => json_encode($theme, JSON_THROW_ON_ERROR), 'id' => $account['store']]);
$em->getConnection()->executeStatement('UPDATE products SET status=:status WHERE id=:id', ['status' => 'archived', 'id' => $account['product']]);
echo json_encode($account, JSON_THROW_ON_ERROR).PHP_EOL;
