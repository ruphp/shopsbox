<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;

final class CollectionLayoutSettings
{
    public const DEFAULTS = [
        'benefits' => ['layout' => 'grid', 'columns' => 3, 'tablet_columns' => 2, 'mobile_columns' => 1, 'gap' => 16, 'arrows' => true, 'autoplay' => false, 'interval' => 5],
        'reviews' => ['layout' => 'grid', 'columns' => 3, 'tablet_columns' => 2, 'mobile_columns' => 1, 'gap' => 16, 'arrows' => true, 'autoplay' => false, 'interval' => 5],
    ];

    public function normalize(array $input): array
    {
        $result = self::DEFAULTS;
        foreach ($result as $section => $fields) {
            $raw = $input[$section] ?? [];
            if (!is_array($raw)) $this->invalid();
            foreach ($fields as $key => $default) {
                $value = $raw[$key] ?? $default;
                if (is_bool($default)) {
                    if (!in_array($value, [true, false, 1, 0, '1', '0'], true)) $this->invalid();
                    $result[$section][$key] = in_array($value, [true, 1, '1'], true);
                    continue;
                }
                $allowed = match ($key) {
                    'layout' => ['grid', 'carousel'], 'columns' => [1, 2, 3, 4],
                    'tablet_columns' => [1, 2, 3], 'mobile_columns' => [1, 2],
                    'gap' => [8, 16, 24, 32], 'interval' => range(3, 15),
                };
                if (is_int($default) && is_string($value) && ctype_digit($value)) $value = (int) $value;
                if (!in_array($value, $allowed, true)) $this->invalid();
                $result[$section][$key] = $value;
            }
        }
        return $result;
    }

    private function invalid(): never { throw InvalidTenantInput::forField('collection_layouts', 'Проверьте сетку преимуществ и отзывов.'); }
}
