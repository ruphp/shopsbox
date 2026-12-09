<?php

declare(strict_types=1);

namespace App\Storefront\Application\Service;

final class FavoriteSelection
{
    public const LIMIT = 50;

    /** @return list<string> */
    public static function normalize(mixed $value): array
    {
        if (!is_array($value)) return [];
        $ids = [];
        foreach (array_slice($value, 0, self::LIMIT) as $id) {
            if (is_string($id) && preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $id)) $ids[$id] = $id;
        }
        return array_values($ids);
    }

    /** @param list<string> $ids @return list<string> */
    public static function change(array $ids, string $id, bool $add): array
    {
        if (self::normalize([$id]) !== [$id]) throw new \InvalidArgumentException('Invalid favorite product ID.');
        $ids = self::normalize($ids);
        if (!$add) return array_values(array_filter($ids, static fn (string $existing): bool => $existing !== $id));
        if (in_array($id, $ids, true)) return $ids;
        if (count($ids) >= self::LIMIT) throw new \LengthException('В избранном можно сохранить до 50 товаров.');
        return [...$ids, $id];
    }
}
