<?php

declare(strict_types=1);

namespace App\Sales\Application\UseCase;

use App\Sales\Application\Contracts\SalesRepository;
use App\Sales\Application\Dto\OrderView;

final readonly class ShowCheckoutConfirmationUseCase
{
    public function __construct(private SalesRepository $orders)
    {
    }

    public function execute(string $storeSlug, string $checkoutKey, string $orderId): ?OrderView
    {
        $checkout = $this->orders->findCheckout($storeSlug, $checkoutKey);

        return $checkout !== null && $checkout->order->id === $orderId ? $checkout->order : null;
    }
}
