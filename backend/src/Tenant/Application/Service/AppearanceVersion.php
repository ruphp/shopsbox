<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

final class AppearanceVersion
{
    public static function token(array $theme): string
    {
        $sort = static function (array $value) use (&$sort): array {
            if (!array_is_list($value)) ksort($value);
            foreach ($value as &$item) if (is_array($item)) $item = $sort($item);
            return $value;
        };
        return hash('sha256', json_encode($sort($theme), JSON_THROW_ON_ERROR));
    }
}
