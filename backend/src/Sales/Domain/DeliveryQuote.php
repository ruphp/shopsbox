<?php

declare(strict_types=1);

namespace App\Sales\Domain;

final readonly class DeliveryQuote
{
    public function __construct(
        public string $method,
        public string $label,
        public ?int $priceMinor,
        public string $address,
        public string $instructions,
        public ?array $shippingSnapshot = null,
    ) {
    }
}
