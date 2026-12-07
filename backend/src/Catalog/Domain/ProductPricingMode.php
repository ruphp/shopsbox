<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

enum ProductPricingMode: string
{
    case SIMPLE = 'simple';
    case SHARED = 'shared';
    case INDIVIDUAL = 'individual';

    public function usesVariants(): bool
    {
        return $this !== self::SIMPLE;
    }
}
