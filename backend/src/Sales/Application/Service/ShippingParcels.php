<?php

declare(strict_types=1);

namespace App\Sales\Application\Service;

use App\Sales\Application\Dto\CartView;
use App\Sales\Domain\ShippingItemProfile;
use InvalidArgumentException;

final class ShippingParcels
{
    public function build(CartView $cart, array $profiles): array
    {
        $places = [];
        $assessedCost = 0;
        foreach ($cart->items as $item) {
            $profile = ShippingItemProfile::fromArray($profiles[$item->key] ?? []);
            if ($profile->kind === 'unset') {
                throw new InvalidArgumentException('Магазин еще не указал упаковку всех товаров. Выберите другой способ получения.');
            }
            if ($profile->kind === 'digital') {
                continue;
            }
            if (count($places) + $item->quantity > 50) {
                throw new InvalidArgumentException('Для этой корзины доставка рассчитывается магазином индивидуально.');
            }
            for ($i = 0; $i < $item->quantity; ++$i) {
                $places[] = $profile->place();
            }
            $assessedCost += $item->lineTotalMinor;
        }
        if ($places === []) {
            throw new InvalidArgumentException('Для этих товаров физическая доставка не требуется. Условия получения уточните у магазина.');
        }

        return ['places' => $places, 'assessedCostMinor' => $assessedCost];
    }
}
