<?php
declare(strict_types=1);
namespace App\Catalog\Application\Service;

use InvalidArgumentException;

final class VariantCombinationGenerator
{
    public const LIMIT = 20;

    public function batch(array $groups, array $variants, int $limit = self::LIMIT): array
    {
        if ($groups === []) throw new InvalidArgumentException('Сначала добавьте свойства вариантов и их значения.');
        $total = 1;
        foreach ($groups as $group) {
            $count = count($group['values']);
            if ($count === 0) throw new InvalidArgumentException('Добавьте значения свойства «'.$group['name'].'».');
            $total = $total !== null && $total <= intdiv(PHP_INT_MAX, $count) ? $total * $count : null;
        }
        $existing = [];
        foreach ($variants as $variant) $existing[$this->key($variant['optionValueIds'])] = true;
        $indices = array_fill(0, count($groups), 0);
        $missing = [];
        $limit = min(self::LIMIT, max(0, $limit));
        // Enumerate lazily: at most existing combinations plus one small new batch.
        while ($limit > 0) {
            $ids = []; $names = [];
            foreach ($groups as $index => $group) { $value = $group['values'][$indices[$index]]; $ids[] = $value['id']; $names[] = $value['value']; }
            if (!isset($existing[$this->key($ids)])) {
                $name = implode(' / ', $names);
                if (mb_strlen($name) > 120) throw new InvalidArgumentException('Название сочетания длиннее 120 символов. Сократите значения свойств.');
                $missing[] = ['name' => $name, 'optionValueIds' => $ids];
                if (count($missing) >= $limit) break;
            }
            for ($position = count($indices)-1; $position >= 0; $position--) {
                if (++$indices[$position] < count($groups[$position]['values'])) break;
                $indices[$position] = 0;
            }
            if ($position < 0) break;
        }
        return ['total' => $total, 'existing' => count($existing), 'missing' => $missing];
    }

    private function key(array $ids): string
    {
        sort($ids, SORT_STRING);
        return implode('|', $ids);
    }
}
