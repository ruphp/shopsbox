<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Tenant\Application\Exception\InvalidTenantInput;

final class LayoutDocumentNormalizer
{
    public const ICONS = ['arrow-down', 'arrow-left', 'arrow-right', 'arrow-up', 'camera-off', 'check', 'chevron-right', 'code', 'columns-2', 'copy', 'external-link', 'eye-off', 'eye', 'folder', 'grid-2x2', 'grip-vertical', 'heading', 'heart', 'history', 'image', 'layers', 'list', 'locate-fixed', 'lock-keyhole', 'message-circle', 'minus', 'monitor', 'mouse-pointer-2', 'panel-left', 'pencil', 'plus', 'redo-2', 'refresh-cw', 'settings-2', 'shopping-bag', 'shopping-cart', 'smartphone', 'tablet', 'ticket-percent', 'trash-2', 'type', 'undo-2', 'user-round', 'x', 'zoom-in'];
    private const PRESENTATIONAL_TYPES = ['list', 'quotation', 'alert', 'code', 'icon', 'description_list', 'table'];
    private const MEDIA_TYPES = ['panel', 'overlay', 'grid', 'gallery'];
    private const COMMERCE_SURFACES = ['catalog', 'product', 'cart'];
    public const FOOTER_TYPES = ['heading', 'text', 'image', 'button', 'accordion', 'contacts', 'html', 'divider', 'footer_menu', ...self::PRESENTATIONAL_TYPES, ...self::MEDIA_TYPES];
    public const SHARED_SURFACES = ['top', 'bottom', 'sidebar'];
    public const HEADER_POSITIONS = ['grid' => 'Каркас шапки', 'logo' => 'Логотип', 'navbar' => 'Меню', 'header' => 'Свободная зона', 'dialog' => 'Панель по кнопке'];
    private const HEADER_MODULES = ['header_logo', 'header_menu', 'header_search', 'header_cart', 'header_account', 'header_favorites'];

    public static function headerSurfaces(): array
    {
        $surfaces = [];
        foreach (['desktop', 'mobile'] as $device) {
            foreach (self::HEADER_POSITIONS as $position => $label) $surfaces["header-$device-$position"] = $label;
        }

        return $surfaces;
    }
    public const SHARED_PAGES = ['home' => 'Главная', 'catalog' => 'Каталог', 'product' => 'Карточка товара', 'cart' => 'Корзина', 'page' => 'Информационные страницы'];
    public const SIDEBAR_DEFAULTS = ['width' => 25, 'breakpoint' => 'medium', 'side' => 'left', 'gap' => 24, 'divider' => false];

    public static function withCommerceSections(array $document): array
    {
        $ids = array_column($document['sections'], 'id');
        foreach (self::COMMERCE_SURFACES as $surface) {
            $section = self::commerceSection($surface);
            if (!in_array($section['id'], $ids, true)) $document['sections'][] = $section;
        }
        return $document;
    }

    public static function commerceSection(string $surface): array
    {
        if (!in_array($surface, self::COMMERCE_SURFACES, true)) throw new \InvalidArgumentException('Unknown commerce surface.');
        $id = 'shopsbox-system-'.$surface;
        return [
            'id' => $id,
            'label' => match ($surface) { 'catalog' => 'Каталог', 'product' => 'Карточка товара', 'cart' => 'Корзина' },
            'surface' => $surface, 'placement' => 'after', 'visibility' => 'all',
            'background' => '', 'padding' => $surface === 'cart' ? null : 0,
            'rows' => [[
                'id' => $id.'-row', 'gap' => 24, 'columns' => [[
                    'id' => $id.'-column', 'span' => 12, 'align' => 'top',
                    'elements' => [['id' => $id.'-element', 'type' => $surface, 'align' => 'left']],
                ]],
            ]],
        ];
    }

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
        $headerSurfaces = array_keys(self::headerSurfaces());
        $placedHeaderModules = [];
        $homeCatalog = false;
        $inputSections = $this->items($document['sections'] ?? [], $page ? 17 : 48 + count(self::COMMERCE_SURFACES));
        $requiredIds = array_map(static fn (string $surface): string => 'shopsbox-system-'.$surface, self::COMMERCE_SURFACES);
        $systemCount = count(array_filter($requiredIds, static fn (string $id): bool => in_array($id, array_column($inputSections, 'id'), true)));
        if (count($inputSections) - $systemCount > 48) $this->invalid('Недопустимое число секций, строк, колонок или элементов.');
        foreach ($inputSections as $section) {
            $surface = $this->choice($section['surface'] ?? ($page ? 'page' : 'home'), $page ? ['page'] : ['home', ...self::COMMERCE_SURFACES, 'footer', ...self::SHARED_SURFACES, ...$headerSurfaces]);
            $shared = in_array($surface, self::SHARED_SURFACES, true);
            $headerPosition = in_array($surface, $headerSurfaces, true);
            $headerSlot = $headerPosition ? explode('-', $surface)[2] : null;
            $sectionId = $this->id($section, $seen);
            $systemId = $page ? MerchantPageLayout::CONTENT : 'shopsbox-system-'.$surface;
            $pageContent = $page && $sectionId === $systemId;
            $required = $pageContent || (in_array($surface, self::COMMERCE_SURFACES, true) && $sectionId === $systemId);
            $requiredElements = $pageContent ? [MerchantPageLayout::HEADING => 'heading', MerchantPageLayout::TEXT => 'text'] : ($required ? [$systemId.'-element' => $surface] : []);
            $foundComponents = 0;
            if (!$required) {
                $surfaceCounts[$surface] = ($surfaceCounts[$surface] ?? 0) + 1;
                if ($headerSlot === 'grid' && $surfaceCounts[$surface] > 1) $this->invalid('Шапка собирается в одной секции.');
                if ($surfaceCounts[$surface] > 16) $this->invalid('На каждой странице может быть не больше 16 дополнительных секций.');
            }
            $this->checkSystemId($sectionId, $required);
            $rows = [];
            foreach ($this->items($section['rows'] ?? [], 6, 1) as $row) {
                $rowId = $this->id($row, $seen);
                $systemRow = $required && $rowId === $systemId.'-row';
                $this->checkSystemId($rowId, $systemRow);
                $columns = [];
                $width = 0;
                foreach ($this->items($row['columns'] ?? [], 4, 1) as $column) {
                    $columnId = $this->id($column, $seen);
                    $systemColumn = $systemRow && $columnId === $systemId.'-column';
                    $this->checkSystemId($columnId, $systemColumn);
                    $span = $column['span'] ?? 12;
                    if (!is_int($span) || $span < 1 || $span > 12) $this->invalid('Некорректная ширина колонки.');
                    if ($systemColumn && ($span !== 12 || !empty($column['responsive']))) $this->invalid('Обязательному элементу нужна видимая колонка на всю ширину.');
                    $width += $span;
                    $elements = [];
                    foreach ($this->items($column['elements'] ?? [], 12) as $element) {
                        if ($surface === 'footer' && ($element['type'] ?? null) === 'footer_menu' && is_string($element['id'] ?? null) && preg_match('/^legacy-footer(?:-[0-9]+)?-footer_menu(?:-[0-9]+)?$/D', $element['id'])) {
                            $element['id'] = str_replace('-footer_menu', '-menu', $element['id']);
                        }
                        $elementId = $this->id($element, $seen);
                        $headerTypes = $headerSlot === 'grid' ? [...self::HEADER_MODULES, 'header_toggle'] : ($headerPosition ? self::HEADER_MODULES : []);
                        $type = $this->choice($element['type'] ?? null, array_merge(['heading', 'text', 'image', 'button', 'products', 'categories', 'accordion', 'contacts', 'html', 'divider', 'form', 'quiz', 'promotion', 'footer_menu'], self::PRESENTATIONAL_TYPES, self::MEDIA_TYPES, self::COMMERCE_SURFACES, $headerTypes));
                        if (($surface === 'footer' || $shared) && !in_array($type, self::FOOTER_TYPES, true)) $this->invalid('Этот элемент нельзя добавить в сквозную позицию.');
                        if ($headerPosition && in_array($type, self::COMMERCE_SURFACES, true)) $this->invalid('Здесь нужен модуль шапки, а не компонент целой страницы.');
                        if (in_array($type, $headerTypes, true)) {
                            $device = explode('-', $surface)[1];
                            $modes = $headerSlot === 'dialog' ? ['grid', 'positions'] : [$headerSlot === 'grid' ? 'grid' : 'positions'];
                            foreach ($modes as $mode) {
                                if (isset($placedHeaderModules[$device][$mode][$type])) $this->invalid('В одной версии шапки модуль можно разместить только один раз.');
                                $placedHeaderModules[$device][$mode][$type] = true;
                            }
                        }
                        if ($type === 'footer_menu' && $surface !== 'footer') $this->invalid('Выберите другую секцию для меню подвала.');
                        $systemElement = $systemColumn && ($requiredElements[$elementId] ?? null) === $type;
                        $boundPageContent = $pageContent && $systemElement;
                        $this->checkSystemId($elementId, $systemElement);
                        if ($systemElement) ++$foundComponents;
                        if (!$systemElement && ++$elementCount > 100) $this->invalid('В макете может быть не больше 100 элементов.');
                        $value = ['id' => $elementId, 'type' => $type, 'align' => $this->choice($element['align'] ?? 'left', ['left', 'center', 'right'])];
                        if (in_array($type, self::COMMERCE_SURFACES, true)) {
                            if ($systemElement) {
                                $elements[] = $value;
                                continue;
                            }
                            if ($type !== 'catalog' || $surface !== 'home' || $homeCatalog) $this->invalid('Дополнительный каталог можно добавить только один раз на главной.');
                            $homeCatalog = true;
                        } elseif ($type === 'heading' || $type === 'text') {
                            // Document copy is stored in the title and body fields, not duplicated in the layout.
                            $value['text'] = $boundPageContent ? '' : $this->text($element['text'] ?? '', $type === 'heading' ? 160 : 5000);
                            $value['color'] = $this->color($element['color'] ?? '');
                            $value['size'] = $this->choice($element['size'] ?? 'normal', ['small', 'normal', 'large']);
                            if(array_key_exists('font_weight',$element))$value['font_weight']=$this->integer($element['font_weight'],[300,400,500,600,700,800]);
                            if($type==='text' && !$boundPageContent && array_key_exists('format',$element))$value['format']=$this->choice($element['format'],['plain','html']);
                            if ($type === 'heading') {
                                $level = $boundPageContent ? 1 : ($element['level'] ?? 2);
                                $levels = $boundPageContent ? [1] : ($allowH1 && !$page && $surface === 'home' ? [1, 2, 3, 4] : [2, 3, 4]);
                                if (!is_int($level) || !in_array($level, $levels, true)) $this->invalid('Выберите доступный уровень заголовка секции.');
                                $value['level'] = $level;
                            }
                        } elseif ($type === 'image') {
                            $imageId = $this->text($element['image_id'] ?? '', 80);
                            if ($imageId !== '' && !isset($images[$imageId])) $this->invalid('Выберите изображение из медиатеки своего магазина.');
                            $value['image_id'] = $imageId;
                            $value['image_url'] = $imageId === '' ? '' : $images[$imageId]->publicUrl;
                            $value += $this->backgroundMedia($element, $images, 'mobile_image_id', 'mobile_image_url');
                            if (array_key_exists('max_width', $element)) {
                                if (!is_int($element['max_width']) || $element['max_width'] < 0 || $element['max_width'] > 1600) $this->invalid('Ширина изображения должна быть от 0 до 1600 пикселей.');
                                $value['max_width'] = $element['max_width'];
                            }
                            $value['alt'] = $this->text($element['alt'] ?? '', 180);
                            $value['ratio'] = $this->choice($element['ratio'] ?? 'auto', ['auto', 'square', 'landscape', 'portrait']);
                            $value['fit'] = $this->choice($element['fit'] ?? 'cover', ['cover', 'contain']);
                            if (array_key_exists('decorative', $element) && !is_bool($element['decorative'])) $this->invalid('Некорректный признак декоративного изображения.');
                            if (($element['decorative'] ?? false) === true) $value['decorative'] = true;
                        } elseif ($type === 'button') {
                            $value['label'] = $this->text($element['label'] ?? '', 60);
                            $value['url'] = $this->url($element['url'] ?? '', true);
                            $value['style'] = $this->choice($element['style'] ?? 'primary', ['primary', 'secondary', 'link']);
                            $value['new_tab'] = ($element['new_tab'] ?? false) === true;
                        } elseif ($type === 'contacts') {
                            $value['title']=$this->text($element['title'] ?? '',160);
                            foreach(['show_phone','show_email','show_address'] as $key){
                                $setting=array_key_exists($key,$element)?$element[$key]:true;
                                if(!is_bool($setting))$this->invalid('Проверьте видимость контактных данных.');
                                $value[$key]=$setting;
                            }
                            if (array_key_exists('contact_gap', $element)) $value['contact_gap'] = $this->integer($element['contact_gap'], range(0, 48));
                            if (array_key_exists('extra_phones', $element)) {
                                $phones = $element['extra_phones'];
                                if (!is_array($phones) || !array_is_list($phones) || count($phones) > 6) $this->invalid('В контактах можно добавить до шести дополнительных номеров.');
                                $value['extra_phones'] = [];
                                foreach ($phones as $phone) {
                                    $phone = $this->text($phone, 45);
                                    if ($phone !== '' && !preg_match('/^\+?(?:[0-9][0-9 ()\.-]*)?$/D', $phone)) $this->invalid('Проверьте дополнительный номер в контактах.');
                                    $value['extra_phones'][] = $phone;
                                }
                            }
                        } elseif ($type === 'categories') {
                            $settings = $element + ['title' => '', 'columns' => 3, 'mobile_columns' => 1, 'image_ratio' => 'square', 'image_fit' => 'cover'];
                            $value['title'] = $this->text($settings['title'], 160);
                            $value['columns'] = $this->integer($settings['columns'], [1, 2, 3, 4]);
                            $value['mobile_columns'] = $this->integer($settings['mobile_columns'], [1, 2]);
                            $value['image_ratio'] = $this->choice($settings['image_ratio'], ['square', 'portrait', 'landscape']);
                            $value['image_fit'] = $this->choice($settings['image_fit'], ['cover', 'contain']);
                        } elseif ($type === 'accordion') {
                            $itemIds = [];
                            $value['items'] = [];
                            foreach ($this->items(array_key_exists('items', $element) ? $element['items'] : [], 12) as $item) {
                                $value['items'][] = [
                                    'id' => $this->id($item, $itemIds),
                                    'title' => $this->text(array_key_exists('title', $item) ? $item['title'] : '', 160),
                                    'text' => $this->text(array_key_exists('text', $item) ? $item['text'] : '', 4000),
                                ];
                            }
                        } elseif (in_array($type, self::PRESENTATIONAL_TYPES, true)) {
                            $value += $this->presentationalElement($type, $element);
                        } elseif (in_array($type, self::MEDIA_TYPES, true)) {
                            try { $value += NativeMediaElementNormalizer::normalize($type, $element, $images); }
                            catch (\DomainException $error) { $this->invalid($error->getMessage()); }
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
                        } elseif ($type === 'products') {
                            $blockId = $this->text($element['block_id'] ?? '', 40);
                            if (!in_array($blockId, $productBlockIds, true)) $this->invalid('Выберите существующую товарную подборку для элемента.');
                            $value['block_id'] = $blockId;
                            $value['columns'] = $this->integer($element['columns'] ?? 1, [1, 2, 3, 4, 5]);
                            $value['layout'] = $this->choice($element['layout'] ?? 'grid', ['grid', 'carousel']);
                        }
                        foreach (['spacing_before', 'spacing_after'] as $key) {
                            if (array_key_exists($key, $element) && ($spacing = $this->integer($element[$key], [0, 8, 16, 24, 32, 48, 64])) !== 0) $value[$key] = $spacing;
                        }
                        if (array_key_exists('responsive', $element)) {
                            $responsive = $this->responsive($element['responsive'], $type);
                            if ($boundPageContent) foreach ($responsive as $device => $settings) {
                                unset($settings['hidden']);
                                if ($settings === []) unset($responsive[$device]);
                                else $responsive[$device] = $settings;
                            }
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
            if ($foundComponents !== count($requiredElements)) $this->invalid('Обязательные элементы страницы нельзя удалить или перенести.');
            $sections[] = [
                'id' => $sectionId, 'label' => $this->text($section['label'] ?? 'Секция', 80),
                'background' => $this->color($section['background'] ?? ''),
                'padding' => isset($section['padding']) ? $this->integer($section['padding'], [0, 16, 32, 48, 64]) : null, 'rows' => $rows,
            ];
            $sectionIndex = array_key_last($sections);
            $sections[$sectionIndex] += $this->backgroundMedia($section, $images);
            $sections[$sectionIndex] += $this->backgroundMedia($section, $images, 'mobile_background_image_id', 'mobile_background_image_url');
            foreach ([
                'background_position' => ['center', 'top', 'bottom', 'left', 'right'],
                'mobile_background_position' => ['center', 'top', 'bottom', 'left', 'right'],
                'background_overlay_tone' => ['dark', 'light'],
                'mobile_background_overlay_tone' => ['dark', 'light'],
                'text_tone' => ['auto', 'light', 'dark'],
                'min_height' => ['auto', 'compact', 'regular', 'tall', 'viewport'],
                'content_width' => ['inherit', 'narrow', 'standard', 'wide', 'full'],
                'vertical_alignment' => ['top', 'center', 'bottom'],
            ] as $key => $choices) {
                if (array_key_exists($key, $section)) $sections[$sectionIndex][$key] = $this->choice($section[$key], $choices);
            }
            foreach (['background_overlay', 'mobile_background_overlay'] as $key) {
                if (array_key_exists($key, $section)) $sections[$sectionIndex][$key] = $this->integer($section[$key], range(0, 90));
            }
            if (!$required && array_key_exists('source_preset', $section)) {
                $source=$section['source_preset'];
                if(!is_array($source)||($source['version']??null)!==1||!is_string($source['id']??null)||!in_array($source['id'],array_column(LandingSectionPresets::catalog()['items'],'id'),true))$this->invalid('Исходная заготовка секции не поддерживается.');
                $sections[array_key_last($sections)]['source_preset']=['id'=>$source['id'],'version'=>1];
            }
            if ($surface !== 'home') {
                $sections[array_key_last($sections)]['surface'] = $surface;
                $sections[array_key_last($sections)]['placement'] = $pageContent ? 'content' : $this->choice($section['placement'] ?? 'after', ['before', 'after']);
                $sections[array_key_last($sections)]['visibility'] = $required ? 'all' : $this->choice($section['visibility'] ?? 'first', ['first', 'all']);
            }
            if ($shared) {
                $pages = $section['pages'] ?? [];
                if (!is_array($pages) || !array_is_list($pages) || count($pages) > count(self::SHARED_PAGES)) $this->invalid('Выберите страницы показа секции.');
                $pages = array_map(fn (mixed $key): string => $this->choice($key, array_keys(self::SHARED_PAGES)), $pages);
                $sections[$sectionIndex]['pages'] = array_values(array_intersect(array_keys(self::SHARED_PAGES), $pages));
            }
            if ($page) {
                if (array_key_exists('enabled', $section) && !is_bool($section['enabled'])) $this->invalid('Некорректная видимость секции.');
                $sections[array_key_last($sections)]['enabled'] = $pageContent || ($section['enabled'] ?? true);
            }
        }

        $result = ['version' => 1, 'sections' => $sections];
        if (!$page && array_key_exists('sidebar', $document)) {
            $sidebar = $document['sidebar'];
            if (!is_array($sidebar)) $this->invalid('Проверьте настройки боковой колонки.');
            $sidebar += self::SIDEBAR_DEFAULTS;
            if (!is_bool($sidebar['divider'])) $this->invalid('Проверьте настройку разделителя.');
            $result['sidebar'] = [
                'width' => $this->integer($sidebar['width'], [20, 25, 30, 33, 40]),
                'breakpoint' => $this->choice($sidebar['breakpoint'], ['small', 'medium', 'large']),
                'side' => $this->choice($sidebar['side'], ['left', 'right']),
                'gap' => $this->integer($sidebar['gap'], [12, 24, 40]),
                'divider' => $sidebar['divider'],
            ];
        }
        return $result;
    }

    private function checkSystemId(string $id, bool $isRequired): void
    {
        if (!$isRequired && preg_match('/^shopsbox-system-(?:(?:catalog|product|cart)(?:-(?:row|column|element))?|page-content(?:-(?:row|column|heading|text))?)$/D', $id)) {
            $this->invalid('Обязательный элемент страницы нельзя перенести.');
        }
    }

    private function presentationalElement(string $type, array $element): array
    {
        if ($type === 'list' || $type === 'description_list') {
            $ids = [];
            $value = ['items' => []];
            foreach ($this->items(($element + ['items' => []])['items'], 12) as $item) {
                $item += ['text' => '', 'title' => '', 'url' => ''];
                $normalized = ['id' => $this->id($item, $ids)];
                if ($type === 'description_list') $normalized['title'] = $this->text($item['title'], 160);
                $normalized['text'] = $this->text($item['text'], 4000);
                if ($type === 'list') $normalized['url'] = $this->url($item['url'], true);
                $value['items'][] = $normalized;
            }
            if ($type === 'list') $value['style'] = $this->choice(($element + ['style' => 'bullet'])['style'], ['plain', 'bullet', 'numbered']);
            else $value['layout'] = $this->choice(($element + ['layout' => 'stacked'])['layout'], ['stacked', 'horizontal']);
            return $value;
        }
        if ($type === 'quotation' || $type === 'alert') {
            $settings = $element + ['text' => '', 'author' => '', 'tone' => 'info'];
            $value = ['text' => $this->text($settings['text'], 4000)];
            if ($type === 'quotation') $value['author'] = $this->text($settings['author'], 160);
            else $value['tone'] = $this->choice($settings['tone'], ['info', 'success', 'warning', 'danger']);
            return $value;
        }
        if ($type === 'code') {
            $settings = $element + ['code' => '', 'language' => 'plain'];
            if (!is_string($settings['code']) || mb_strlen($settings['code']) > 16000 || str_contains($settings['code'], "\0")) $this->invalid('Код слишком длинный или имеет неверный формат.');
            return ['code' => $settings['code'], 'language' => $this->choice($settings['language'], ['plain', 'html', 'css', 'javascript', 'php', 'json'])];
        }
        if ($type === 'icon') {
            $settings = $element + ['icon' => 'check', 'size' => 32, 'color' => '', 'url' => ''];
            return [
                'icon' => $this->choice($settings['icon'], ['', ...self::ICONS]),
                'size' => $this->integer($settings['size'], [24, 32, 48, 64]),
                'color' => $this->color($settings['color']), 'url' => $this->url($settings['url'], true),
            ];
        }
        $settings = $element + ['columns' => [], 'rows' => [], 'striped' => false];
        if (!is_bool($settings['striped'])) $this->invalid('Некорректное чередование строк таблицы.');
        $columnIds = $rowIds = [];
        $value = ['columns' => [], 'rows' => [], 'striped' => $settings['striped']];
        foreach ($this->items($settings['columns'], 6) as $column) {
            $value['columns'][] = ['id' => $this->id($column, $columnIds), 'title' => $this->text(($column + ['title' => ''])['title'], 160)];
        }
        foreach ($this->items($settings['rows'], 20) as $row) {
            $cells = ($row + ['cells' => []])['cells'];
            if (!is_array($cells) || !array_is_list($cells) || count($cells) > count($value['columns'])) $this->invalid('Число ячеек не должно превышать число колонок таблицы.');
            $value['rows'][] = ['id' => $this->id($row, $rowIds), 'cells' => array_map(fn (mixed $cell): string => $this->text($cell, 1000), $cells)];
        }
        return $value;
    }

    /** @param array<string, StoreMediaFileView> $images */
    private function backgroundMedia(array $node, array $images, string $idKey = 'background_image_id', string $urlKey = 'background_image_url'): array
    {
        if (!array_key_exists($idKey, $node) && !array_key_exists($urlKey, $node)) return [];
        $imageId = $this->text(array_key_exists($idKey, $node) ? $node[$idKey] : '', 80);
        if ($imageId !== '' && !isset($images[$imageId])) $this->invalid('Выберите фон из медиатеки своего магазина.');
        return [$idKey => $imageId, $urlKey => $imageId === '' ? '' : $images[$imageId]->publicUrl];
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

    private function url(mixed $value, bool $contactLinks = false): string
    {
        $url = $this->text($value, 500);
        if ($url === '') return '';
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_starts_with($url, '//')) $this->invalid('Недопустимая ссылка кнопки.');
        if (str_starts_with($url, '/') || preg_match('/^#[a-zA-Z0-9_-]+$/D', $url)) return $url;
        if ($contactLinks && str_starts_with($url, 'tel:') && preg_match('/^\+?(?:[().-]*[0-9]){3,32}[().-]*$/D', substr($url, 4))) return $url;
        if ($contactLinks && str_starts_with($url, 'mailto:') && filter_var(substr($url, 7), FILTER_VALIDATE_EMAIL)) return $url;
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (!in_array($scheme, ['https', 'http'], true) || !filter_var($url, FILTER_VALIDATE_URL)) $this->invalid('Используйте относительную ссылку или адрес HTTP/HTTPS.');
        return $url;
    }

    private function invalid(string $message): never
    {
        throw InvalidTenantInput::forField('layout_document', $message);
    }
}
