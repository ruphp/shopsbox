<?php
declare(strict_types=1);
namespace App\Catalog\Domain;

final class ProductMerchandising
{
    public const BADGES = ['new' => 'Новинка', 'bestseller' => 'Хит'];

    public static function normalize(array $input): array
    {
        $badge = $input['badge'] ?? '';
        if (!is_string($badge) || ($badge !== '' && !isset(self::BADGES[$badge]))) throw new \DomainException('Выберите метку товара.');
        $price = $input['previous_price'] ?? '';
        if (!is_string($price)) throw new \DomainException('Проверьте прежнюю цену.');
        $price = str_replace(',', '.', trim($price));
        if ($price !== '' && !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $price)) throw new \DomainException('Прежняя цена должна быть положительным числом с двумя знаками после запятой.');
        if ($price !== '') {
            [$whole, $fraction] = array_pad(explode('.', $price), 2, '');
            $price = (string)(int)$whole.'.'.str_pad($fraction, 2, '0');
            if ($price === '0.00') throw new \DomainException('Прежняя цена должна быть больше нуля.');
        }
        $ids = $input['related_ids'] ?? [];
        if (!is_array($ids) || count($ids) > 6) throw new \DomainException('Выберите не больше шести сопутствующих товаров.');
        foreach ($ids as $id) if (!is_string($id) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-7][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $id)) throw new \DomainException('Проверьте сопутствующие товары.');
        return ['badge' => $badge, 'previous_price' => $price === '' ? null : $price, 'related_ids' => array_values(array_unique(array_map('strtolower',$ids)))];
    }
}
