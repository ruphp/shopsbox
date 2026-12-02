<?php

declare(strict_types=1);

namespace App\Sales\Application\Dto;

use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Sales\Domain\DeliverySettings;

final readonly class CartView
{
    /** @param list<CartItemView> $items */
    public function __construct(
        public StorefrontStoreView $store,
        public array $items,
        public int $totalMinor,
        public string $currency,
        public DeliverySettings $deliverySettings = new DeliverySettings(),
    ) {
    }

    public function itemCount(): int
    {
        return array_sum(array_map(static fn (CartItemView $item): int => $item->quantity, $this->items));
    }

    public function signature(): string
    {
        $items = array_map(static fn (CartItemView $item): array => [
            $item->productId, $item->variantId, $item->quantity, $item->unitPriceMinor,
        ], $this->items);
        sort($items);

        return hash('sha256', json_encode([$this->store->id, $this->currency, $items, $this->deliverySettings->toArray()], JSON_THROW_ON_ERROR));
    }
}
