<?php

declare(strict_types=1);

use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductImage;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use Symfony\Component\Uid\Uuid;

ob_start();
require __DIR__ . '/checkout-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
foreach (['a', 'b'] as $letter) {
    $account = $fixture[$letter];
    $store = $em->find(Store::class, $account['store']);
    $media = new MediaFile(Uuid::v7()->toRfc4122(), $store, 'qa/hoodie.jpg', '/assets/demo/hoodie-1.jpg', 'QA hoodie', 'image/jpeg', 1024);
    $image = new ProductImage(Uuid::v7()->toRfc4122(), $em->find(Product::class, $account['product']), $media);
    $image->makePrimary();
    $em->persist($media);
    $em->persist($image);
    $fixture[$letter]['media'] = $media->id();
}
$em->flush();
$db = $em->getConnection();
$db->executeStatement("UPDATE products SET name='FOREIGN STORE PRODUCT' WHERE id=:id", ['id' => $fixture['b']['product']]);
$theme = [
    'template' => 'classic', 'primary_color' => '#0077b6', 'hero_title' => 'Published QA',
    'hero_slides' => [['title' => 'Published QA', 'text' => 'Published text', 'button_label' => 'Catalog', 'secondary_label' => '', 'image_id' => $fixture['a']['media'], 'image_url' => '/assets/demo/hoodie-1.jpg']],
    'hero_autoplay' => false,
    'product_blocks' => [['id' => 'featured', 'title' => 'QA products', 'columns' => 3, 'layout' => 'grid', 'source' => 'latest', 'limit' => 6, 'show_description' => true, 'autoplay' => false]],
    'sections' => ['hero', 'product:featured', 'benefits', 'reviews', 'faq', 'contacts'],
    'benefits' => array_map(static fn (int $i): array => ['title' => 'Benefit ' . $i, 'text' => 'Real benefit text', 'icon' => 'delivery'], [1, 2, 3]),
    'reviews' => array_map(static fn (int $i): array => ['author' => 'Author ' . $i, 'text' => 'Real review text ' . $i, 'rating' => 5, 'avatar' => 'person-' . $i, 'avatar_shape' => 'circle'], [1, 2, 3]),
    'faqs' => [['question' => 'Question 1', 'answer' => 'Answer 1'], ['question' => 'Question 2', 'answer' => 'Answer 2']],
];
$db->executeStatement('UPDATE stores SET theme_settings=:theme,contact_email=:email,contact_phone=:phone WHERE id=:id', [
    'theme' => json_encode($theme, JSON_THROW_ON_ERROR), 'email' => 'store@example.test', 'phone' => '+79990000000', 'id' => $fixture['a']['store'],
]);
echo json_encode($fixture, JSON_THROW_ON_ERROR) . PHP_EOL;
