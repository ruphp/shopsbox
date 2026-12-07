<?php

declare(strict_types=1);

namespace App\Catalog\Application\Contracts;

use App\Catalog\Application\Dto\ProductView;
use App\Catalog\Domain\ProductStatus;
use App\Catalog\Domain\ProductWeight;
use App\Catalog\Domain\ProductPricingMode;

interface ProductRepository
{
    /**
     * @return list<ProductView>
     */
    public function listByStore(string $storeId): array;

    public function countByStore(string $storeId): int;

    public function countPublishedByStore(string $storeId): int;

    public function findByStore(string $storeId, string $productId): ?ProductView;

    public function existsByStoreAndSlug(string $storeId, string $slug, ?string $exceptProductId = null): bool;

    public function existsByStoreAndSku(string $storeId, string $sku, ?string $exceptProductId = null): bool;

    public function nextSku(string $storeId): string;

    public function persist(
        string $id,
        string $tenantId,
        string $storeId,
        ?string $categoryId,
        string $name,
        string $slug,
        ?string $description,
        ProductStatus $status,
        string $price,
        ?ProductWeight $weight = null,
        ?string $sku = null,
        ProductPricingMode $pricingMode = ProductPricingMode::SIMPLE,
    ): ProductView;

    public function update(
        string $storeId,
        string $productId,
        ?string $categoryId,
        string $name,
        string $slug,
        ?string $description,
        string $price,
        ?ProductWeight $weight = null,
        ?string $sku = null,
        ?ProductPricingMode $pricingMode = null,
    ): ?ProductView;

    public function changeStatus(string $storeId, string $productId, ProductStatus $status): ?ProductView;
}
