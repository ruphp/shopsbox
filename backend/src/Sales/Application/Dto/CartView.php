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
        public ?\App\Sales\Domain\CouponDiscount $discount = null,
        public string $couponCode = '',
        public ?string $couponError = null,
    ) {
    }

    public function itemCount(): int
    {
        return array_sum(array_map(static fn (CartItemView $item): int => $item->quantity, $this->items));
    }

    public function signature(): string
    {
        $values=$this->signatureValues();
        if($this->discount!==null) $values[]=$this->discount->snapshot();
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
    public function baseSignature(): string {return hash('sha256',json_encode($this->signatureValues(),JSON_THROW_ON_ERROR));}
    private function signatureValues(): array
    {
        $items = array_map(static fn (CartItemView $item): array => [
            $item->productId, $item->variantId, $item->quantity, $item->unitPriceMinor,
        ], $this->items);
        sort($items);

        return [$this->store->id, $this->currency, $items, $this->deliverySettings->toArray()];
    }
    public function payableItemsMinor(): int { return $this->totalMinor-($this->discount?->amountMinor ?? 0); }
    public function deliveryProgress(): ?array
    {
        if ($this->itemCount() < 1 || ($this->store->themeSettings['storefront_tools']['delivery_progress'] ?? false) !== true) return null;
        return $this->deliverySettings->freeDeliveryProgress($this->totalMinor);
    }
}
