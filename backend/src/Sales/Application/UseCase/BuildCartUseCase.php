<?php

declare(strict_types=1);

namespace App\Sales\Application\UseCase;

use App\Sales\Application\Contracts\SalesRepository;
use App\Sales\Application\Dto\CartLineInput;
use App\Sales\Application\Dto\CartView;

final readonly class BuildCartUseCase
{
    public function __construct(private SalesRepository $salesRepository,private ?\App\Commerce\Promotions\CouponService $coupons=null)
    {
    }

    /** @param list<CartLineInput> $lines */
    public function execute(string $storeSlug, array $lines,string $couponCode=''): ?CartView
    {
        $cart=$this->salesRepository->buildCart($storeSlug, $this->normalizeLines($lines));
        if($cart===null || $couponCode==='') return $cart;
        if($cart->items===[]) return new CartView($cart->store,[],$cart->totalMinor,$cart->currency,$cart->deliverySettings,null,$couponCode);
        return $this->coupons!==null ? $this->coupons->apply($cart,$couponCode) : new CartView($cart->store,$cart->items,$cart->totalMinor,$cart->currency,$cart->deliverySettings,null,$couponCode,'Промокоды временно недоступны.');
    }

    /**
     * @param list<CartLineInput> $lines
     * @return list<CartLineInput>
     */
    private function normalizeLines(array $lines): array
    {
        $normalized = [];
        foreach ($lines as $line) {
            $quantity = max(0, min(99, $line->quantity));
            if ($quantity === 0) {
                continue;
            }

            $key = $line->productId . ':' . ($line->variantId ?? 'base');
            $normalized[$key] = new CartLineInput($line->productId, $line->variantId, $quantity);
        }

        return array_values($normalized);
    }
}
