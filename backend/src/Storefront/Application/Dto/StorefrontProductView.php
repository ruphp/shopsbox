<?php

declare(strict_types=1);

namespace App\Storefront\Application\Dto;

final readonly class StorefrontProductView
{
    /**
     * @param list<StorefrontProductAttributeView> $attributes
     * @param list<StorefrontProductOptionGroupView> $optionGroups
     * @param list<StorefrontProductVariantView> $variants
     * @param list<string> $imageUrls
     */
    public function __construct(
        public string $id,
        public string $storeId,
        public string $name,
        public string $slug,
        public ?string $description,
        public ?StorefrontCategoryView $category = null,
        public ?string $imageUrl = null,
        public array $attributes = [],
        public array $optionGroups = [],
        public array $variants = [],
        public string $price = '0.00',
        public array $imageUrls = [],
        public bool $usesVariants = false,
        public array $merchandising = [],
    ) {
    }

    public function priceRange(): array
    {
        $prices = array_map(fn (StorefrontProductVariantView $variant): float => $variant->finalPrice($this->price), $this->variants);
        if ($prices === [] && $this->hasVariants()) return ['min' => null, 'max' => null];
        if ($prices === []) $prices = [max(0, (float) $this->price)];
        return ['min' => min($prices), 'max' => max($prices)];
    }

    public function hasVariants(): bool { return $this->usesVariants || $this->variants !== []; }

    public function previousPrice(): ?string
    {
        $previous = $this->merchandising['previous_price'] ?? null;
        return !$this->hasVariants() && is_string($previous) && (float)$previous > (float)$this->price ? $previous : null;
    }

    public function badge(): ?string
    {
        return \App\Catalog\Domain\ProductMerchandising::BADGES[$this->merchandising['badge'] ?? ''] ?? null;
    }
}
