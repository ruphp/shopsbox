<?php

declare(strict_types=1);

namespace App\Sales\Application\Dto;

use App\Sales\Domain\OrderStatus;
use App\Sales\Domain\DeliveryQuote;

final readonly class OrderView
{
    /**
     * @param list<OrderItemView> $items
     * @param list<OrderStatusChangeView> $history
     */
    public function __construct(
        public string $id,
        public string $number,
        public string $status,
        public string $customerName,
        public string $customerEmail,
        public string $customerPhone,
        public ?string $comment,
        public int $totalMinor,
        public string $currency,
        public string $createdAt,
        public array $items,
        public array $history = [],
        public ?DeliveryQuote $delivery = null,
        public ?int $itemsTotalMinor = null,
        public int $discountMinor = 0,
        public ?array $discountSnapshot = null,
    ) {
    }

    public function statusLabel(): string
    {
        return OrderStatus::tryFrom($this->status)?->label() ?? $this->status;
    }

    public function isTotalFinal(): bool
    {
        return $this->delivery === null || $this->delivery->priceMinor !== null;
    }

    /** @return array<string, string> */
    public function nextStatuses(): array
    {
        $choices = [];
        foreach (OrderStatus::tryFrom($this->status)?->next() ?? [] as $status) {
            $choices[$status->value] = $status->label();
        }

        return $choices;
    }
}
