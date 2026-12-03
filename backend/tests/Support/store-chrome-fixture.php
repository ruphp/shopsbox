<?php

declare(strict_types=1);

use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Category;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineMerchantPagesRepository;
use App\Tenant\Domain\MerchantPageDraft;
use Symfony\Component\Uid\Uuid;

ob_start(); require __DIR__.'/appearance-preview-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
foreach (['a', 'b'] as $letter) {
    $account = $fixture[$letter]; $store = $em->find(Store::class, $account['store']);
    $category = new Category(Uuid::v7()->toRfc4122(), $store->tenant(), $store, 'Подарки '.$letter, 'gifts-'.$letter);
    $em->persist($category); $em->flush();
    $db->executeStatement('UPDATE products SET category_id=:category WHERE id=:id', ['category' => $category->id(), 'id' => $account['product']]);
    $pages = new DoctrineMerchantPagesRepository($db);
    foreach (['about-'.$letter => 'О магазине '.$letter, 'privacy' => 'Персональные данные'] as $slug => $title) $pages->write($account['email'], $account['store'], new MerchantPageDraft($slug, $title, 'Публичная информация магазина '.$letter), '', 'publish');
    $fixture[$letter]['category'] = $category->slug();
    $fixture[$letter]['page'] = 'about-'.$letter;
}
echo json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
