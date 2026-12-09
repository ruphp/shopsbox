<?php

declare(strict_types=1);

namespace App\Storefront\Application\Contracts;

use App\Storefront\Application\Dto\StorefrontProductView;
use App\Storefront\Application\Dto\StorefrontCategoryView;

interface StorefrontProductRepository
{
    /** @param list<string> $ids @return list<StorefrontProductView> */
    public function listActiveByStoreAndIds(string $storeId, array $ids): array;

    /** @return array{products: list<StorefrontProductView>, total: int} */
    public function catalogPage(string $storeId, ?string $categorySlug, int $page, int $perPage, bool $ownerPreview = false, ?\App\Storefront\Application\Dto\CatalogCriteria $criteria=null): array;

    /**
     * @return list<StorefrontCategoryView>
     */
    public function listCategoriesByStore(string $storeId): array;

    /**
     * @return list<StorefrontProductView>
     */
    public function listActiveByStore(string $storeId, bool $ownerPreview = false): array;

    /**
     * @return list<StorefrontProductView>
     */
    public function listPopularByStore(string $storeId, bool $ownerPreview = false): array;

    /**
     * @return list<StorefrontProductView>
     */
    public function listActiveByStoreAndCategory(string $storeId, string $categorySlug, bool $ownerPreview = false): array;

    public function findCategoryByStoreAndSlug(string $storeId, string $categorySlug): ?StorefrontCategoryView;

    public function findActiveByStoreAndSlug(string $storeId, string $productSlug, bool $ownerPreview = false): ?StorefrontProductView;

    public function incrementViewCount(string $productId): void;
}
