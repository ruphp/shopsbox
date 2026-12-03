<?php

declare(strict_types=1);

namespace App\Storefront\Application\Service;

use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Storefront\Application\UseCase\ShowStorefrontHomeUseCase;

final readonly class MerchantPageProductBlocks
{
    public function __construct(private ShowStorefrontHomeUseCase $home) {}
    public function forStore(StorefrontStoreView $store, ?array $layout): array
    {
        foreach ($layout['sections'] ?? [] as $section) {
            if (!($section['enabled'] ?? true)) continue;
            foreach ($section['rows'] as $row) foreach ($row['columns'] as $column) foreach ($column['elements'] as $element) {
                if ($element['type'] === 'products') return $this->home->forStore($store)->productBlocksById;
            }
        }
        return [];
    }
}
