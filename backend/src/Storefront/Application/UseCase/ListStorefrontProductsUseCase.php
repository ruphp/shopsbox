<?php

declare(strict_types=1);

namespace App\Storefront\Application\UseCase;

use App\Storefront\Application\Contracts\StorefrontProductRepository;
use App\Storefront\Application\Contracts\StorefrontStoreRepository;
use App\Storefront\Application\Dto\StorefrontProductListView;
use App\Storefront\Application\Exception\StorefrontCategoryNotFound;
use App\Storefront\Application\Exception\StorefrontStoreNotFound;

final readonly class ListStorefrontProductsUseCase
{
    public function __construct(
        private StorefrontStoreRepository $storeRepository,
        private StorefrontProductRepository $productRepository,
    ) {
    }

    public function execute(string $storeSlug, int $page = 1, ?\App\Storefront\Application\Dto\CatalogCriteria $criteria=null): StorefrontProductListView
    {
        return $this->list($storeSlug, null, $page,$criteria);
    }

    public function byCategory(string $storeSlug, string $categorySlug, int $page = 1, ?\App\Storefront\Application\Dto\CatalogCriteria $criteria=null): StorefrontProductListView
    {
        return $this->list($storeSlug, $categorySlug, $page,$criteria);
    }

    private function list(string $storeSlug, ?string $categorySlug, int $page,?\App\Storefront\Application\Dto\CatalogCriteria $criteria): StorefrontProductListView
    {
        $store = $this->storeRepository->findActiveBySlug($storeSlug);
        if ($store === null) {
            throw StorefrontStoreNotFound::bySlug($storeSlug);
        }

        return $this->forStore($store, $categorySlug, $page,false,$criteria);
    }

    public function forStore(\App\Storefront\Application\Dto\StorefrontStoreView $store, ?string $categorySlug = null, int $page = 1, bool $ownerPreview = false,?\App\Storefront\Application\Dto\CatalogCriteria $criteria=null): StorefrontProductListView
    {
        if ($page < 1 || $page > 100000) throw new \App\Storefront\Application\Exception\StorefrontPageNotFound('Страница каталога не найдена.');
        $categories = $this->productRepository->listCategoriesByStore($store->id);
        $selectedCategory = $categorySlug === null
            ? null
            : $this->productRepository->findCategoryByStoreAndSlug($store->id, $categorySlug);
        if ($categorySlug !== null && $selectedCategory === null) {
            throw StorefrontCategoryNotFound::bySlug($categorySlug);
        }

        $perPage = $store->themeSettings['commerce_templates']['catalog']['per_page'] ?? 12;
        if (!in_array($perPage, [12, 24, 36], true)) $perPage = 12;
        $criteria=($criteria ?? new \App\Storefront\Application\Dto\CatalogCriteria())->allowed($store->themeSettings['commerce_templates']['catalog'] ?? []);
        $result = $this->productRepository->catalogPage($store->id, $categorySlug, $page, $perPage, $ownerPreview,$criteria);
        if ($page > max(1, (int) ceil($result['total'] / $perPage))) throw new \App\Storefront\Application\Exception\StorefrontPageNotFound('Страница каталога не найдена.');
        return new StorefrontProductListView(
            $store,
            $result['products'],
            $categories,
            $selectedCategory,
            $page, $perPage, $result['total'],$criteria,
        );
    }
}
