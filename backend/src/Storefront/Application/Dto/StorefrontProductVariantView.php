<?php

declare(strict_types=1);

namespace App\Storefront\Application\Dto;

final readonly class StorefrontProductVariantView
{
    /**
     * @param list<string> $optionValues
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $sku,
        public ?string $priceAdjustment,
        public array $optionValues,
        public array $imageUrls = [],
        public string $galleryMode = 'replace',
        public bool $includeInGeneral = false,
        public array $optionValueCodes = [],
        public array $optionDetails = [],
        public ?string $price = null,
    ) {
    }

    public function finalPrice(string $basePrice): float
    {
        return max(0, $this->price !== null ? (float) $this->price : (float) $basePrice + (float) ($this->priceAdjustment ?? 0));
    }
}
