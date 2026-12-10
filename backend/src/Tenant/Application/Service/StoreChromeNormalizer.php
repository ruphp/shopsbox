<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;

final class StoreChromeNormalizer
{
    public const HEADER = ['layout' => 'inline', 'sticky' => true, 'brand_text' => '', 'tagline' => '', 'logo_height' => 42, 'show_phone' => false, 'phone_number' => '', 'show_email' => false, 'show_cart' => true, 'buyer_show_name'=>true, 'buyer_label'=>'Войти', 'background_mode'=>'style', 'background' => '', 'text_color' => '', 'links' => [['label' => 'Главная', 'type' => 'home', 'target' => '', 'new_tab' => false], ['label' => 'Каталог', 'type' => 'catalog', 'target' => '', 'new_tab' => false]], 'mobile_layout' => 'legacy', 'tool_style' => 'outline', 'mobile_show_contacts' => true, 'brand_layout' => 'inline'];
    public const FOOTER = ['layout' => 'simple', 'text' => '', 'copyright' => '', 'show_brand' => true, 'show_logo' => false, 'show_domain' => true, 'show_contacts' => false, 'logo_height' => 32, 'background_mode'=>'style', 'background' => '', 'text_color' => '', 'links' => []];
    public const MOBILE_HEADER = ['mobile_sticky' => 'inherit', 'mobile_logo_height' => ''];
    public const HEADER_LAYOUTS = [
        'legacy' => 'Текущая шапка', 'grid' => 'Каркас из конструктора', 'horizontal-left' => 'Меню слева', 'horizontal-center' => 'Меню по центру',
        'horizontal-right' => 'Меню справа', 'horizontal-justify' => 'Меню растянуто в ряд', 'center-logo' => 'Логотип по центру',
        'stacked-center-a' => 'Меню под свободной зоной', 'stacked-center-b' => 'Меню под логотипом', 'stacked-center-c' => 'Свободная зона по бокам',
        'stacked-split-a' => 'Меню вокруг логотипа', 'stacked-split-b' => 'Меню по краям шапки',
        'stacked' => 'Два ряда: меню в центре', 'stacked-justify' => 'Два ряда: меню на всю ширину',
    ];
    public const HEADER_POSITION_DEFAULTS = [
        'scheme' => 'legacy', 'menu' => 'navbar', 'search' => 'off', 'contacts' => 'header', 'tools' => 'header',
        'search_view' => 'icon', 'toggle' => 'navbar', 'toggle_label' => false, 'dialog' => 'offcanvas-right',
        'width' => 'inherit', 'behavior' => 'sticky', 'navbar_style' => 'default', 'overlay' => false, 'switch_at' => '960',
        'dialog_align' => 'top', 'dialog_center' => false, 'dialog_push' => '0',
    ];

    public function normalize(array $input, array $categories, array $pages, array $current = []): array
    {
        if (strlen(json_encode($input, JSON_THROW_ON_ERROR)) > 20000) $this->invalid('Настройки шапки и подвала слишком большие.');
        $result = [];
        foreach (['header' => self::HEADER + self::MOBILE_HEADER, 'footer' => self::FOOTER] as $part => $defaults) {
            $raw = $input[$part] ?? [];
            if (!is_array($raw)) $this->invalid('Неверный формат настроек.');
            $value = $defaults;
            foreach ($defaults as $key => $default) {
                $newHeaderField = $part === 'header' && (isset(self::MOBILE_HEADER[$key]) || in_array($key, ['mobile_layout', 'tool_style', 'mobile_show_contacts', 'brand_layout'], true));
                $item = $newHeaderField
                    ? (array_key_exists($key, $raw) ? $raw[$key] : ($current['header'][$key] ?? $default))
                    : ($raw[$key] ?? $default);
                if ($key === 'links') {
                    $item = $raw['links'] ?? (isset($raw['links_present']) ? [] : $default);
                    $value[$key] = $this->links($item, $categories, $pages);
                } elseif (is_bool($default)) {
                    if (!in_array($item, [true, false, '1', '0', 1, 0], true)) $this->invalid('Неверное значение переключателя.');
                    $value[$key] = in_array($item, [true, '1', 1], true);
                } elseif ($key === 'phone_number') {
                    $value[$key] = $this->text($item,40);
                    if ($value[$key] !== '' && !preg_match('/^[+0-9(). -]+$/D',$value[$key])) $this->invalid('В телефоне допустимы цифры, пробелы, плюс, скобки и дефис.');
                } elseif ($key === 'background_mode') {
                    $item = $raw[$key] ?? (empty($raw['background']) ? 'style' : 'custom');
                    if (!in_array($item, ['style','custom','none'], true)) $this->invalid('Выберите режим фона.');
                    $value[$key] = $item;
                } elseif ($key === 'layout') {
                    if (!in_array($item, $part === 'header' ? ['inline', 'stacked', 'centered', 'search', 'drawer'] : ['simple', 'columns', 'sections'], true)) $this->invalid('Выберите вариант расположения.');
                    $value[$key] = $item;
                } elseif ($key === 'mobile_layout' || $key === 'tool_style' || $key === 'brand_layout') {
                    $allowed = match ($key) {
                        'mobile_layout' => ['legacy', 'compact', 'centered', 'search', 'minimal', 'utility'],
                        'tool_style' => ['outline', 'plain', 'soft'],
                        'brand_layout' => ['inline', 'stacked', 'text'],
                    };
                    if (!in_array($item, $allowed, true)) $this->invalid('Выберите доступный вариант шапки.');
                    $value[$key] = $item;
                } elseif ($key === 'mobile_sticky') {
                    if (!in_array($item, ['inherit', 'sticky', 'static'], true)) $this->invalid('Выберите режим мобильной шапки.');
                    $value[$key] = $item;
                } elseif ($key === 'mobile_logo_height' && $item === '') {
                    $value[$key] = '';
                } elseif (in_array($key, ['logo_height', 'mobile_logo_height'], true)) {
                    if ((!is_int($item) && (!is_string($item) || !preg_match('/^\d{2}$/D', $item))) || (int) $item < 24 || (int) $item > ($part === 'header' ? 96 : 64)) $this->invalid('Проверьте высоту логотипа.');
                    $value[$key] = (int) $item;
                } elseif (in_array($key, ['background', 'text_color'], true)) {
                    if (!is_string($item) || ($item !== '' && !preg_match('/^#[a-f0-9]{6}$/iD', $item))) $this->invalid('Цвет должен быть в формате HEX.');
                    $value[$key] = strtolower($item);
                } else $value[$key] = $this->text($item, ['brand_text' => 80, 'tagline' => 140, 'text' => 1000, 'copyright' => 180,'buyer_label'=>40][$key]);
            }
            if ($value['background_mode'] !== 'custom') $value['background'] = '';
            elseif ($value['background'] === '') $this->invalid('Выберите цвет собственного фона.');
            if ($part === 'header') {
                $positions = $this->headerPositions($raw['positions'] ?? $current['header']['positions'] ?? []);
                if ($positions !== []) $value['positions'] = $positions;
            }
            $result[$part] = $value;
        }
        return $result;
    }

    private function headerPositions(mixed $profiles): array
    {
        if (!is_array($profiles)) $this->invalid('Проверьте настройки позиций шапки.');
        $slots = ['navbar', 'header', 'dialog'];
        $enums = [
            'scheme' => array_keys(self::HEADER_LAYOUTS), 'menu' => $slots, 'search' => ['off', ...$slots, 'logo', 'navbar-start', 'header-start', 'dialog-start'],
            'contacts' => ['off', ...$slots], 'tools' => $slots, 'search_view' => ['icon', 'input'],
            'toggle' => ['navbar', 'header', 'navbar-start', 'header-start'], 'dialog' => ['offcanvas-left', 'offcanvas-right', 'dropbar', 'modal'],
            'dialog_align' => ['top', 'center'], 'dialog_push' => array_map('strval', range(0, 12)),
            'width' => ['inherit', '960', '1240', '1440', 'full'], 'behavior' => ['static', 'sticky', 'scroll-up'],
            'navbar_style' => ['default', 'accent'], 'switch_at' => ['640', '900', '960', '1200'],
        ];
        $result = [];
        foreach (['desktop', 'mobile'] as $device) {
            $raw = $profiles[$device] ?? [];
            if (!is_array($raw)) $this->invalid('Проверьте настройки позиций шапки.');
            $values = $raw + self::HEADER_POSITION_DEFAULTS;
            foreach ($enums as $key => $choices) if (!in_array($values[$key], $choices, true)) $this->invalid('Выберите доступную настройку шапки.');
            foreach (['toggle_label', 'overlay', 'dialog_center'] as $key) {
                if (!in_array($values[$key], [true, false, '0', '1'], true)) $this->invalid('Проверьте переключатели шапки.');
                $values[$key] = in_array($values[$key], [true, '1'], true);
            }
            if ($values['scheme'] !== 'legacy') $result[$device] = array_intersect_key($values, self::HEADER_POSITION_DEFAULTS);
        }
        return $result;
    }

    private function links(mixed $items, array $categories, array $pages): array
    {
        if (!is_array($items) || !array_is_list($items) || count($items) > 8) $this->invalid('В меню может быть не больше 8 ссылок.');
        $result = [];
        foreach ($items as $item) {
            if (!is_array($item)) $this->invalid('Неверный формат ссылки.');
            $label = $this->text($item['label'] ?? '', 60);
            if ($label === '') $this->invalid('Укажите название пункта меню.');
            $type = $item['type'] ?? '';
            if (!in_array($type, ['home', 'catalog', 'category', 'page', 'url'], true)) $this->invalid('Выберите назначение ссылки.');
            $target = $this->text($item['target'] ?? '', 500);
            if ($type === 'category' && !in_array($target, $categories, true)) $this->invalid('Выберите категорию своего магазина.');
            if ($type === 'page' && !in_array($target, $pages, true)) $this->invalid('Выберите опубликованную страницу своего магазина.');
            if ($type === 'url') $this->url($target);
            if (in_array($type, ['home', 'catalog'], true)) $target = '';
            $result[] = ['label' => $label, 'type' => $type, 'target' => $target, 'new_tab' => in_array($item['new_tab'] ?? false, [true, 1, '1'], true)];
        }
        return $result;
    }

    private function url(string $url): void
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_starts_with($url, '//')) $this->invalid('Недопустимый адрес ссылки.');
        if (str_starts_with($url, '/') || preg_match('/^#[a-zA-Z0-9_-]+$/D', $url)) return;
        if (!in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) || !filter_var($url, FILTER_VALIDATE_URL)) $this->invalid('Используйте адрес HTTP/HTTPS или путь страницы.');
    }

    private function text(mixed $value, int $length): string
    {
        if (!is_string($value) || mb_strlen($value) > $length || str_contains($value, "\0")) $this->invalid('Проверьте длину текста.');
        return trim($value);
    }
    private function invalid(string $message): never { throw InvalidTenantInput::forField('chrome', $message); }
}
