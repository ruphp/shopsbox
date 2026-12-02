<?php

declare(strict_types=1);

namespace App\Sales\Application\Dto;

final readonly class CompletedCheckout
{
    public function __construct(public OrderView $order, public string $fingerprint)
    {
    }
}
