<?php

declare(strict_types=1);

namespace App\Storefront\Application\Dto;

final readonly class StorefrontProductListView
{
    /**
     * @param list<StorefrontProductView> $products
     * @param list<StorefrontCategoryView> $categories
     */
    public function __construct(
        public StorefrontStoreView $store,
        public array $products,
        public array $categories = [],
        public ?StorefrontCategoryView $selectedCategory = null,
        public int $page = 1,
        public int $perPage = 12,
        public int $total = 0,
        public CatalogCriteria $criteria = new CatalogCriteria(),
    ) {
    }

    public function pages(): int { return max(1, (int) ceil($this->total / $this->perPage)); }

    public function pageNumbers(): array { return array_values(array_unique(array_merge([1], range(max(1, $this->page - 2), min($this->pages(), $this->page + 2)), [$this->pages()]))); }
}
