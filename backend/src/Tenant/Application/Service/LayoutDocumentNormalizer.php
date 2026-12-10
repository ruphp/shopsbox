<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Tenant\Application\Exception\InvalidTenantInput;

final class LayoutDocumentNormalizer
{
    /** @param array<string, StoreMediaFileView> $images @param list<string> $productBlockIds */
    public function normalize(array $document, array $images, array $productBlockIds, bool $page = false, bool $allowH1 = false): array
    {
        foreach ((new \App\FileStorage\Application\SystemMediaCatalog())->bannerImages() as $image) $images[$image->id] = $image;
        foreach ((new \App\FileStorage\Application\SystemMediaCatalog())->logoImages() as $image) $images[$image->id] = $image;
        foreach ((new \App\FileStorage\Application\SystemMediaCatalog())->decorativeImages() as $image) $images[$image->id] = $image;
        foreach ((new \App\FileStorage\Application\SystemMediaCatalog())->kitImages() as $image) $images[$image->id] = $image;
        if (($document['version'] ?? null) !== 1) $this->invalid('Версия макета не поддерживается. Обновите редактор.');
        try {
            if (strlen(json_encode($document, JSON_THROW_ON_ERROR)) > 131072) $this->invalid('Макет слишком большой.');
        } catch (\JsonException) { $this->invalid('Некорректный документ макета.'); }
        $seen = [];
        $elementCount = 0;
        $sections = [];
        $surfaceCounts = [];
        foreach ($this->items($document['sections'] ?? [], $page ? 8 : 24) as $section) {
            $surface = $this->choice($section['surface'] ?? ($page ? 'page' : 'home'), $page ? ['page'] : ['home', 'catalog', 'product']);
            $surfaceCounts[$surface] = ($surfaceCounts[$surface] ?? 0) + 1;
            if ($surfaceCounts[$surface] > 8) $this->invalid('На каждой странице может быть не больше 8 дополнительных секций.');
            $sectionId = $this->id($section, $seen);
            $rows = [];
            foreach ($this->items($section['rows'] ?? [], 6, 1) as $row) {
                $rowId = $this->id($row, $seen);
                $columns = [];
                $width = 0;
                foreach ($this->items($row['columns'] ?? [], 4, 1) as $column) {
                    $columnId = $this->id($column, $seen);
                    $span = $column['span'] ?? 12;
                    if (!is_int($span) || $span < 1 || $span > 12) $this->invalid('Некорректная ширина колонки.');
                    $width += $span;
                    $elements = [];
                    foreach ($this->items($column['elements'] ?? [], 12) as $element) {
                        if (++$elementCount > 100) $this->invalid('В макете может быть не больше 100 элементов.');
                        $elementId = $this->id($element, $seen);
                        $type = $this->choice($element['type'] ?? null, ['heading', 'text', 'image', 'button', 'products', 'html', 'divider', 'form', 'quiz', 'promotion']);
                        $value = ['id' => $elementId, 'type' => $type, 'align' => $this->choice($element['align'] ?? 'left', ['left', 'center', 'right'])];
                        if ($type === 'heading' || $type === 'text') {
                            $value['text'] = $this->text($element['text'] ?? '', $type === 'heading' ? 160 : 4000);
                            $value['color'] = $this->color($element['color'] ?? '');
                            $value['size'] = $this->choice($element['size'] ?? 'normal', ['small', 'normal', 'large']);
                            if ($type === 'heading') {
                                $level = $element['level'] ?? 2;
                                $levels = $allowH1 && !$page && $surface === 'home' ? [1, 2, 3, 4] : [2, 3, 4];
                                if (!is_int($level) || !in_array($level, $levels, true)) $this->invalid('Выберите доступный уровень заголовка секции.');
                                $value['level'] = $level;
                            }
                        } elseif ($type === 'image') {
                            $imageId = $this->text($element['image_id'] ?? '', 80);
                            if ($imageId !== '' && !isset($images[$imageId])) $this->invalid('Выберите изображение из медиатеки своего магазина.');
                            $value['image_id'] = $imageId;
                            $value['image_url'] = $imageId === '' ? '' : $images[$imageId]->publicUrl;
                            $value['alt'] = $this->text($element['alt'] ?? '', 180);
                            $value['ratio'] = $this->choice($element['ratio'] ?? 'auto', ['auto', 'square', 'landscape', 'portrait']);
                            $value['fit'] = $this->choice($element['fit'] ?? 'cover', ['cover', 'contain']);
                            if (array_key_exists('decorative', $element) && !is_bool($element['decorative'])) $this->invalid('Некорректный признак декоративного изображения.');
                            if (($element['decorative'] ?? false) === true) $value['decorative'] = true;
                        } elseif ($type === 'button') {
                            $value['label'] = $this->text($element['label'] ?? '', 60);
                            $value['url'] = $this->url($element['url'] ?? '');
                            $value['style'] = $this->choice($element['style'] ?? 'primary', ['primary', 'secondary', 'link']);
                            $value['new_tab'] = ($element['new_tab'] ?? false) === true;
                        } elseif ($type === 'form' || $type==='quiz') {
                            try { $value = array_merge($value, $type==='quiz' ? \App\Commerce\Leads\QuizDefinition::normalize($element) : \App\Commerce\Leads\LeadFormDefinition::normalize($element)); }
                            catch (\DomainException $error) { $this->invalid($error->getMessage()); }
                        } elseif ($type === 'promotion') {
                            $value['title']=$this->text($element['title'] ?? 'Специальное предложение',120);
                            $value['text']=$this->text($element['text'] ?? '',400);
                            $value['coupon_code']=$this->text($element['coupon_code'] ?? '',40);
                            if($value['coupon_code']!=='') { try {$value['coupon_code']=\App\Commerce\Promotions\CouponRule::code($value['coupon_code']);} catch(\DomainException $error){$this->invalid($error->getMessage());} }
                            if(!is_bool($element['show_timer'] ?? true)) $this->invalid('Проверьте настройку таймера.');
                            $value['show_timer']=$element['show_timer'] ?? true;
                            $value['button_label']=$this->text($element['button_label'] ?? 'Смотреть товары',60);
                            $value['button_url']=$this->url($element['button_url'] ?? '');
                        } elseif ($type === 'html') {
                            $value['html'] = $this->text($element['html'] ?? '', 16000);
                            $height = $element['height'] ?? 240;
                            if (!is_int($height) || $height < 80 || $height > 1200) $this->invalid('Высота HTML-блока должна быть от 80 до 1200 пикселей.');
                            $value['height'] = $height;
                        } elseif ($type === 'divider') {
                            $value['color'] = $this->color($element['color'] ?? '');
                        } else {
                            $blockId = $this->text($element['block_id'] ?? '', 40);
                            if (!in_array($blockId, $productBlockIds, true)) $this->invalid('Выберите существующую товарную подборку для элемента.');
                            $value['block_id'] = $blockId;
                            $value['columns'] = $this->integer($element['columns'] ?? 1, [1, 2, 3]);
                            $value['layout'] = $this->choice($element['layout'] ?? 'grid', ['grid', 'carousel']);
                        }
                        foreach (['spacing_before', 'spacing_after'] as $key) {
                            if (array_key_exists($key, $element) && ($spacing = $this->integer($element[$key], [0, 8, 16, 24, 32, 48, 64])) !== 0) $value[$key] = $spacing;
                        }
                        if (array_key_exists('responsive', $element)) {
                            $responsive = $this->responsive($element['responsive'], $type);
                            if ($responsive !== []) $value['responsive'] = $responsive;
                        }
                        $elements[] = $value;
                    }
                    $columns[] = ['id' => $columnId, 'span' => $span, 'align' => $this->choice($column['align'] ?? 'top', ['top', 'center', 'bottom']), 'elements' => $elements];
                    $columnIndex = array_key_last($columns);
                    $columns[$columnIndex] += $this->backgroundMedia($column, $images);
                    if (array_key_exists('background', $column)) $columns[$columnIndex]['background'] = $this->color($column['background']);
                    if (array_key_exists('padding', $column)) $columns[$columnIndex]['padding'] = $this->integer($column['padding'], [0, 16, 32, 48, 64]);
                    if (array_key_exists('min_height', $column)) $columns[$columnIndex]['min_height'] = $this->choice($column['min_height'], ['auto', 'compact', 'regular', 'tall']);
                    if (array_key_exists('responsive', $column)) {
                        $responsive = $this->responsiveColumn($column['responsive']);
                        if ($responsive !== []) $columns[$columnIndex]['responsive'] = $responsive;
                    }
                }
                if ($width !== 12) $this->invalid('Ширина колонок в строке должна составлять 12 долей.');
                $rows[] = ['id' => $rowId, 'gap' => $this->integer($row['gap'] ?? 24, [8, 16, 24, 32]), 'columns' => $columns];
                if (array_key_exists('responsive', $row)) {
                    $responsive = $this->responsiveRow($row['responsive'], count($columns));
                    if ($responsive !== []) $rows[array_key_last($rows)]['responsive'] = $responsive;
                }
            }
            $sections[] = [
                'id' => $sectionId, 'label' => $this->text($section['label'] ?? 'Секция', 80),
                'background' => $this->color($section['background'] ?? ''),
                'padding' => isset($section['padding']) ? $this->integer($section['padding'], [0, 16, 32, 48, 64]) : null, 'rows' => $rows,
            ];
            $sectionIndex = array_key_last($sections);
            $sections[$sectionIndex] += $this->backgroundMedia($section, $images);
            foreach ([
                'background_position' => ['center', 'top', 'bottom', 'left', 'right'],
                'text_tone' => ['auto', 'light', 'dark'],
                'min_height' => ['auto', 'compact', 'regular', 'tall', 'viewport'],
                'content_width' => ['inherit', 'narrow', 'standard', 'wide', 'full'],
            ] as $key => $choices) {
                if (array_key_exists($key, $section)) $sections[$sectionIndex][$key] = $this->choice($section[$key], $choices);
            }
            if (array_key_exists('background_overlay', $section)) {
                $sections[$sectionIndex]['background_overlay'] = $this->integer($section['background_overlay'], range(0, 90));
            }
            if (array_key_exists('source_preset', $section)) {
                $source=$section['source_preset'];
                if(!is_array($source)||($source['version']??null)!==1||!is_string($source['id']??null)||!in_array($source['id'],array_column(LandingSectionPresets::catalog()['items'],'id'),true))$this->invalid('Исходная заготовка секции не поддерживается.');
                $sections[array_key_last($sections)]['source_preset']=['id'=>$source['id'],'version'=>1];
            }
            if ($surface !== 'home') {
                $sections[array_key_last($sections)]['surface'] = $surface;
                $sections[array_key_last($sections)]['placement'] = $this->choice($section['placement'] ?? 'after', ['before', 'after']);
                $sections[array_key_last($sections)]['visibility'] = $this->choice($section['visibility'] ?? 'first', ['first', 'all']);
            }
            if ($page) {
                if (array_key_exists('enabled', $section) && !is_bool($section['enabled'])) $this->invalid('Некорректная видимость секции.');
                $sections[array_key_last($sections)]['enabled'] = $section['enabled'] ?? true;
            }
        }

        return ['version' => 1, 'sections' => $sections];
    }

    /** @param array<string, StoreMediaFileView> $images */
    private function backgroundMedia(array $node, array $images): array
    {
        if (!array_key_exists('background_image_id', $node) && !array_key_exists('background_image_url', $node)) return [];
        $imageId = $this->text(array_key_exists('background_image_id', $node) ? $node['background_image_id'] : '', 80);
        if ($imageId !== '' && !isset($images[$imageId])) $this->invalid('Выберите фон из медиатеки своего магазина.');
        return ['background_image_id' => $imageId, 'background_image_url' => $imageId === '' ? '' : $images[$imageId]->publicUrl];
    }

    private function responsiveColumn(mixed $value): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) $this->invalid('Некорректные адаптивные настройки колонки.');
        $result = [];
        foreach (['tablet', 'mobile'] as $device) {
            if (!array_key_exists($device, $value)) continue;
            $settings = $value[$device];
            if (!is_array($settings) || ($settings !== [] && array_is_list($settings))) $this->invalid('Некорректные настройки колонки устройства.');
            $normalized = [];
            if (array_key_exists('span', $settings)) $normalized['span'] = $this->integer($settings['span'], range(0, 12));
            if (array_key_exists('order', $settings)) $normalized['order'] = $this->integer($settings['order'], range(0, 4));
            if (array_key_exists('hidden', $settings)) {
                if (!is_bool($settings['hidden'])) $this->invalid('Некорректная видимость колонки.');
                $normalized['hidden'] = $settings['hidden'];
            }
            if ($normalized !== []) $result[$device] = $normalized;
        }
        return $result;
    }

    private function responsiveRow(mixed $value, int $columnCount): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) $this->invalid('Некорректные адаптивные настройки строки.');
        $result = [];
        foreach (['tablet', 'mobile'] as $device) {
            if (!array_key_exists($device, $value)) continue;
            $settings = $value[$device];
            if (!is_array($settings) || ($settings !== [] && array_is_list($settings))) $this->invalid('Некорректные настройки сетки устройства.');
            $normalized = [];
            if (array_key_exists('columns', $settings)) {
                $normalized['columns'] = $device === 'mobile' && $settings['columns'] === 'inherit' ? 'inherit' : $this->integer($settings['columns'], range(1, $columnCount));
            }
            if (array_key_exists('gap', $settings)) $normalized['gap'] = $this->integer($settings['gap'], [8, 16, 24, 32]);
            if ($normalized !== []) $result[$device] = $normalized;
        }
        return $result;
    }

    private function responsive(mixed $value, string $type): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) $this->invalid('Некорректные адаптивные настройки элемента.');
        $result = [];
        foreach (['tablet', 'mobile'] as $device) {
            if (!array_key_exists($device, $value)) continue;
            $settings = $value[$device];
            if (!is_array($settings) || ($settings !== [] && array_is_list($settings))) $this->invalid('Некорректные настройки устройства.');
            $normalized = [];
            if (array_key_exists('align', $settings)) $normalized['align'] = $this->choice($settings['align'], ['left', 'center', 'right']);
            if (array_key_exists('size', $settings)) {
                if (!in_array($type, ['heading', 'text'], true)) $this->invalid('Размер текста доступен только для заголовка и текста.');
                $normalized['size'] = $this->choice($settings['size'], ['small', 'normal', 'large']);
            }
            foreach (['spacing_before', 'spacing_after'] as $key) {
                if (array_key_exists($key, $settings)) $normalized[$key] = $this->integer($settings[$key], [0, 8, 16, 24, 32, 48, 64]);
            }
            if (array_key_exists('hidden', $settings)) {
                if (!is_bool($settings['hidden'])) $this->invalid('Некорректная видимость элемента.');
                $normalized['hidden'] = $settings['hidden'];
            }
            if ($normalized !== []) $result[$device] = $normalized;
        }
        return $result;
    }

    private function items(mixed $value, int $maximum, int $minimum = 0): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > $maximum || count($value) < $minimum) $this->invalid('Недопустимое число секций, строк, колонок или элементов.');
        foreach ($value as $item) if (!is_array($item)) $this->invalid('Некорректная структура макета.');
        return $value;
    }

    private function id(array $node, array &$seen): string
    {
        $id = $node['id'] ?? '';
        if (!is_string($id) || !preg_match('/^[a-z][a-z0-9-]{2,47}$/D', $id) || isset($seen[$id])) $this->invalid('Идентификаторы элементов макета должны быть уникальными.');
        $seen[$id] = true;
        return $id;
    }

    private function text(mixed $value, int $maximum): string
    {
        if (!is_string($value) || mb_strlen($value) > $maximum || str_contains($value, "\0")) $this->invalid('Текст элемента слишком длинный или имеет неверный формат.');
        return trim($value);
    }

    private function color(mixed $value): string
    {
        if (!is_string($value) || ($value !== '' && !preg_match('/^#[0-9a-f]{6}$/iD', $value))) $this->invalid('Цвет должен быть в формате HEX.');
        return strtolower($value);
    }

    private function integer(mixed $value, array $allowed): int
    {
        if (!is_int($value) || !in_array($value, $allowed, true)) $this->invalid('Некорректный размер элемента макета.');
        return $value;
    }

    private function choice(mixed $value, array $allowed): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) $this->invalid('Недопустимая настройка элемента макета.');
        return $value;
    }

    private function url(mixed $value): string
    {
        $url = $this->text($value, 500);
        if ($url === '') return '';
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_starts_with($url, '//')) $this->invalid('Недопустимая ссылка кнопки.');
        if (str_starts_with($url, '/') || preg_match('/^#[a-zA-Z0-9_-]+$/D', $url)) return $url;
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (!in_array($scheme, ['https', 'http'], true) || !filter_var($url, FILTER_VALIDATE_URL)) $this->invalid('Используйте относительную ссылку или адрес HTTP/HTTPS.');
        return $url;
    }

    private function invalid(string $message): never
    {
        throw InvalidTenantInput::forField('layout_document', $message);
    }
}
