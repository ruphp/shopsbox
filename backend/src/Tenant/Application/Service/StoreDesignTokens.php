<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;

final class StoreDesignTokens
{
    public const GROUPS = [
        'Цвета' => [
            'text_color' => ['Цвет текста', 'color', '#10263d'], 'heading_color' => ['Цвет заголовков', 'color', '#10263d'],
            'muted_color' => ['Второстепенный текст', 'color', '#53677c'], 'page_color' => ['Фон страницы', 'color', '#ffffff'],
            'surface_color' => ['Фон блоков и карточек', 'color', '#f4f7fa'], 'border_color' => ['Цвет рамок', 'color', '#d4deea'],
        ],
        'Отступы и сетка' => [
            'section_space' => ['Отступ секций, px', 0, 96, 36], 'mobile_section_space' => ['Отступ секций на телефоне, px', 0, 64, 24],
            'grid_gap' => ['Расстояние между карточками, px', 8, 40, 18], 'card_padding' => ['Отступ внутри карточек, px', 8, 40, 20],
        ],
        'Скругления' => [
            'card_radius' => ['Карточки и блоки, px', 0, 32, 8], 'image_radius' => ['Изображения, px', 0, 32, 8],
            'button_radius' => ['Кнопки, px', 0, 32, 8], 'input_radius' => ['Поля ввода, px', 0, 24, 8],
        ],
        'Текст и заголовки' => [
            'text_size' => ['Основной текст, px', 14, 20, 16], 'heading_size' => ['Заголовки секций, px', 22, 40, 26],
            'line_height' => ['Межстрочный интервал, %', 130, 190, 150],
        ],
        'Кнопки и поля' => [
            'button_x' => ['Отступ кнопки по горизонтали, px', 8, 40, 16], 'button_y' => ['Отступ кнопки по вертикали, px', 6, 20, 10],
            'input_height' => ['Высота поля ввода, px', 40, 60, 44],
        ],
        'Рамки и тени' => [
            'card_border' => ['Толщина рамки карточки, px', 0, 3, 1],
            'card_shadow' => ['Тень карточек', 'select', ['none' => 'Без тени', 'small' => 'Небольшая', 'medium' => 'Выраженная']],
        ],
        'Шапка и подвал' => [
            'header_padding' => ['Отступ шапки по вертикали, px', 8, 32, 16], 'footer_padding' => ['Отступ подвала по вертикали, px', 16, 64, 24],
        ],
    ];

    public function normalize(array $input): array
    {
        $result = [];
        $schema = array_merge(...array_values(self::GROUPS));
        foreach ($input as $key => $value) {
            if (!isset($schema[$key])) throw InvalidTenantInput::forField('design_tokens', 'Неизвестная настройка общего стиля.');
            if ($value === '' || $value === null) continue;
            $field = $schema[$key];
            if ($field[1] === 'color') {
                if (!is_string($value) || !preg_match('/^#[a-f0-9]{6}$/iD', $value)) $this->invalid($field[0]);
                $result[$key] = strtolower($value);
            } elseif ($field[1] === 'select') {
                if (!is_string($value) || !isset($field[2][$value])) $this->invalid($field[0]);
                $result[$key] = $value;
            } else {
                if ((!is_int($value) && (!is_string($value) || !preg_match('/^\d{1,3}$/D', $value))) || (int) $value < $field[1] || (int) $value > $field[2]) $this->invalid($field[0]);
                $result[$key] = (int) $value;
            }
        }
        return $result;
    }

    public function styleKey(array $theme): string
    {
        if (is_string($theme['design_style'] ?? null)) return $theme['design_style'];
        $kit = $theme['launch_setup']['theme'] ?? null;
        $style = $theme['launch_setup']['style'] ?? null;
        if (is_string($kit) && isset(StorefrontKitCatalog::THEMES[$kit]) && is_string($style) && isset(StorefrontKitCatalog::styles($kit, true)[$style])) return "kit:$kit:$style";
        $preset = $theme['style_preset'] ?? null;
        return is_string($preset) && isset(StoreStylePresets::all()[$preset]) ? "preset:$preset" : '';
    }

    public function styleDefaults(string $key): array
    {
        if ($key === '') return [];
        $presets = StoreStylePresets::all();
        $parts = explode(':', $key);
        if (count($parts) === 2 && $parts[0] === 'preset' && isset($presets[$parts[1]])) return $presets[$parts[1]]['design_tokens'];
        if (count($parts) === 3 && $parts[0] === 'kit' && isset(StorefrontKitCatalog::THEMES[$parts[1]])) {
            $style = StorefrontKitCatalog::styles($parts[1], true)[$parts[2]] ?? null;
            if ($style !== null) return $this->normalize(array_replace($presets[$style['preset']]['design_tokens'], $style['tokens']));
        }
        throw InvalidTenantInput::forField('design_tokens', 'Выберите доступный стиль.');
    }

    public function editorValues(array $theme): array
    {
        $style = $this->styleKey($theme);
        $defaults = $this->styleDefaults($style);
        $saved = $this->normalize($theme['design_tokens'] ?? []);
        return ['style' => $style, 'defaults' => $defaults, 'overrides' => array_diff_assoc($saved, $defaults)];
    }

    public static function colorScheme(string $color): string
    {
        return self::luminance($color) < 0.179 ? 'dark' : 'light';
    }

    public static function buttonTextColor(string $color): string
    {
        $luminance = self::luminance($color);
        return ($luminance + 0.05) / (self::luminance('#101518') + 0.05) > 1.05 / ($luminance + 0.05) ? '#101518' : '#ffffff';
    }

    private static function luminance(string $color): float
    {
        if (!preg_match('/^#[a-f0-9]{6}$/iD', $color)) return 1.0;
        $channels = array_map(static function (int $value): float { $s = $value / 255; return $s <= 0.04045 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4; }, sscanf($color, '#%02x%02x%02x'));
        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private function invalid(string $label): never
    {
        throw InvalidTenantInput::forField('design_tokens', 'Проверьте настройку: ' . $label . '.');
    }
}
