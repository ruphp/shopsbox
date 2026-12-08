<?php
declare(strict_types=1);

ob_start(); require __DIR__.'/style-presets-fixture.php'; $fixture = json_decode(ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
$db = $em->getConnection();
$starter = new App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent($em, new App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository($db));
$products = new App\Storefront\Infrastructure\Persistence\Doctrine\Repository\DoctrineStorefrontProductRepository($em);
$assert = static function (bool $valid, string $message): void { if (!$valid) throw new RuntimeException($message); };
$store = $em->find(App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store::class, $fixture['new']['store']);
$theme = $store->themeSettings(); $ids = $theme['starter_product_ids'];
$assert(count($ids) === 4, 'Four editable examples expected');
$assert($starter->seed($store) === [], 'Repeated seed must be idempotent');
$assert($store->themeSettings() === $theme, 'Repeated seed must not change theme');
$assert(count($products->listActiveByStore($store->id())) === 0, 'Draft samples leaked into public catalog');
$assert(count($products->listActiveByStore($store->id(), true)) === 4, 'Private preview must contain all samples');
$assert($products->catalogPage($store->id(), null, 1, 12, true)['total'] === 4, 'Private pagination must count samples');
$assert($products->catalogPage($store->id(), null, 1, 12)['total'] === 0, 'Public pagination counted samples');
$rows = $db->fetchAllAssociative('SELECT id,slug,pricing_mode FROM products WHERE store_id=? ORDER BY slug', [$store->id()]);
foreach ($rows as $row) {
    $assert($products->findActiveByStoreAndSlug($store->id(), $row['slug']) === null, 'Public PDP exposed sample');
    $assert($products->findActiveByStoreAndSlug($store->id(), $row['slug'], true) !== null, 'Private sample PDP missing');
}
$assert((int) $db->fetchOne('SELECT count(*) FROM store_media_folders WHERE store_id=? AND product_id IS NOT NULL', [$store->id()]) === 4, 'Product folders missing');
$assert((int) $db->fetchOne('SELECT count(*) FROM media_files WHERE store_id=? AND folder_id IS NOT NULL AND size=0', [$store->id()]) === 4, 'Shared photos must be scoped, filed and quota-free');
$assert((int) $db->fetchOne('SELECT count(*) FROM product_variants WHERE store_id=?', [$store->id()]) === 2, 'Variant example missing');
$settings = (new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($fixture['new']['email']);
$progress = App\Tenant\Application\Dto\StoreLaunchProgress::fromSettings($settings, 4, 0);
$assert($progress->completedCount() === 0, 'Starter content completed launch steps');

// Cover the second creation path without changing the registered store.
$otherId = Symfony\Component\Uid\Uuid::v7()->toRfc4122(); $otherSlug = 'new-second-'.bin2hex(random_bytes(3));
(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em, $starter))->persist($otherId, $store->tenant()->id(), 'Второй новый магазин', $otherSlug, $otherSlug.'.shopsbox.ru', 'draft', 'RUB', 'Asia/Yekaterinburg');
$assert(count($products->listActiveByStore($otherId, true)) === 4 && $products->listActiveByStore($otherId) === [], 'Second creation path must seed only private drafts');

// Explicit opt-in for one existing shop must preserve published content and other shops.
$a = $em->find(App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store::class, $fixture['a']['store']);
$beforeA = $a->themeSettings(); $beforeB = $db->fetchOne('SELECT theme_settings::text FROM stores WHERE id=?', [$fixture['b']['store']]);
$existingIds = $starter->seed($a, true); $afterA = $a->themeSettings();
$publishedA = $afterA; unset($publishedA['starter_product_ids'], $publishedA['appearance_draft']);
$oldPublishedA = $beforeA; unset($oldPublishedA['appearance_draft']);
$assert($publishedA === $oldPublishedA, 'Existing published design was overwritten');
$assert($beforeB === $db->fetchOne('SELECT theme_settings::text FROM stores WHERE id=?', [$fixture['b']['store']]), 'Foreign store changed');
$assert(count($products->listActiveByStore($a->id())) === 1 && count($products->listActiveByStore($a->id(), true)) === 5, 'Existing catalog must remain published and examples private');
$sales = new App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineSalesRepository($em, new App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeliverySettingsRepository($db));
foreach ($existingIds as $sampleId) {
    $variantId = $db->fetchOne('SELECT id FROM product_variants WHERE product_id=? LIMIT 1', [$sampleId]) ?: null;
    $cart = $sales->buildCart($a->slug(), [new App\Sales\Application\Dto\CartLineInput($sampleId, $variantId, 1)]);
    $assert($cart !== null && $cart->items === [], 'Draft sample must not enter cart or quick checkout');
}
$assert($starter->seed($a, true) === [], 'Existing-store opt-in must be idempotent');
$assert($products->findActiveByStoreAndSlug($fixture['b']['store'], $rows[0]['slug'], true) === null, 'Cross-store sample leaked');
$fixture['new']['products'] = $rows; $fixture['a']['samples'] = $existingIds;
echo json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
