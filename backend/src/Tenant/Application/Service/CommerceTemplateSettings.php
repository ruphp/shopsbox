<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;

final class CommerceTemplateSettings
{
    public const DEFAULTS = [
        'catalog' => ['columns' => 4, 'mobile_columns' => 1, 'per_page' => 12, 'image_ratio' => 'square', 'image_fit' => 'cover', 'purchase_controls' => 'compact', 'show_description' => true, 'show_category' => true, 'show_variants' => true, 'show_variant_picker' => true, 'variant_picker' => 'select', 'search_enabled'=>false,'filters_enabled'=>false,'sort_enabled'=>false,'favorites_enabled'=>false,'quick_view_enabled'=>false],
        'product' => ['layout' => 'balanced', 'image_ratio' => 'square', 'thumbnails' => 'below', 'description' => 'summary', 'attributes' => 'summary', 'variant_picker' => 'cards'],
    ];

    public function normalize(array $input,array $previous=[]): array
    {
        $result = self::DEFAULTS;
        foreach ($result as $surface => $fields) {
            $raw = $input[$surface] ?? [];
            if (!is_array($raw)) $this->invalid();
            foreach ($fields as $key => $default) {
                $value = $raw[$key] ?? (in_array($key,['search_enabled','filters_enabled','sort_enabled','favorites_enabled','quick_view_enabled'],true) ? ($previous[$surface][$key] ?? $default) : $default);
                if (is_bool($default)) {
                    if (!in_array($value, [true, false, 1, 0, '1', '0'], true)) $this->invalid();
                    $result[$surface][$key] = in_array($value, [true, 1, '1'], true);
                    continue;
                }
                $allowed = match ($key) {
                    'columns' => [2, 3, 4, 5], 'mobile_columns' => [1, 2], 'per_page' => [12, 24, 36],
                    'image_ratio' => ['square', 'landscape', 'portrait'], 'image_fit' => ['cover', 'contain'],
                    'purchase_controls' => ['compact', 'separate', 'button', 'none'],
                    'layout' => ['balanced', 'wide', 'reverse'], 'thumbnails' => ['below', 'left'],
                    'description', 'attributes' => ['summary', 'below'],
                    'variant_picker' => $surface === 'catalog' ? ['select', 'buttons'] : ['buttons', 'cards'],
                };
                if (is_int($default) && is_string($value) && ctype_digit($value)) $value = (int) $value;
                if (!in_array($value, $allowed, true)) $this->invalid();
                $result[$surface][$key] = $value;
            }
        }
        return $result;
    }

    private function invalid(): never { throw InvalidTenantInput::forField('commerce_templates', 'Проверьте настройки каталога и карточки товара.'); }
}
