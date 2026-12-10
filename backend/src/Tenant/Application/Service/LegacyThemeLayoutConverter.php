<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\FileStorage\Application\SystemMediaCatalog;
use App\Tenant\Application\Exception\InvalidTenantInput;

/** Builds an explicit editor candidate only. It never saves or changes business data. */
final class LegacyThemeLayoutConverter
{
    public function withFooter(array $theme, array $images, string $name, string $domain): array
    {
        $stored = $theme['chrome']['footer'] ?? null;
        if (($stored['layout'] ?? '') === 'sections') return $theme;
        $footer = array_replace(StoreChromeNormalizer::FOOTER, $stored ?? []);
        $document = $theme['layout_document'] ?? ['version' => 1, 'sections' => []];
        $seen = [];
        $this->reserveIds($document['sections'], $seen);
        $id = $this->id('legacy-footer', $seen);
        $brand = [];
        $logoId = $theme['logo_image_id'] ?? '';
        if ($footer['show_logo'] && isset($images[$logoId])) {
            $brand[] = array_replace($this->image($id, $logoId, $seen), [
                'image_url' => $images[$logoId]->publicUrl, 'alt' => $name, 'max_width' => 4 * $footer['logo_height'],
            ]);
        }
        if ($footer['show_brand']) $brand[] = $this->element($id, 'text', ['text' => $name, 'font_weight' => 700], $seen);
        if ($footer['text'] !== '') $brand[] = $this->text($id, $footer['text'], $seen);
        if ($footer['show_domain'] && $domain !== '') $brand[] = $this->text($id, $domain, $seen);
        $menu = $footer['links'] === [] ? [] : [['id' => $this->id($id.'-menu', $seen), 'type' => 'footer_menu']];
        $contacts = $footer['show_contacts'] ? [$this->element($id, 'contacts', ['show_phone' => true, 'show_email' => true, 'show_address' => true, 'title' => ''], $seen)] : [];
        $columns = array_values(array_filter([$brand, $menu, $contacts]));
        $rows = [$this->row($id, $columns ?: [[]], $seen)];
        if ($footer['copyright'] !== '') $rows[] = $this->row($id, [[$this->text($id, $footer['copyright'], $seen)]], $seen);
        $document['sections'][] = ['id' => $id, 'label' => 'Подвал', 'surface' => 'footer', 'placement' => 'after', 'visibility' => 'all', 'background' => '', 'padding' => null, 'rows' => $rows];
        $theme['sections'] ??= ['hero', 'featured'];
        $theme['sections'][] = 'layout:'.$id;
        $theme['layout_document'] = $document;
        return $theme;
    }

    /** @param array<string, StoreMediaFileView> $authorizedImages */
    public function convert(array $theme, array $authorizedImages, string $storeName = ''): array
    {
        $images = [];
        foreach ($authorizedImages as $image) {
            if (!$image instanceof StoreMediaFileView || $image->mediaType !== 'image') {
                throw new \DomainException('Передайте разрешенные изображения магазина.');
            }
            $images[$image->id] = $image;
        }
        $system = new SystemMediaCatalog();
        foreach (array_merge($system->bannerImages(), $system->logoImages(), $system->decorativeImages(), $system->kitImages()) as $image) {
            $images[$image->id] = $image;
        }

        $blocks = $this->productBlocks($theme);
        $normalizer = new LayoutDocumentNormalizer();
        try {
            $document = $normalizer->normalize($theme['layout_document'] ?? ['version' => 1, 'sections' => []], $images, array_keys($blocks), allowH1: true);
            $seen = [];
            $this->reserveIds($document['sections'], $seen);
            $existing = array_column($document['sections'], null, 'id');
            $active = $theme['sections'] ?? ['hero', 'featured'];
            if (!is_array($active) || !array_is_list($active)) throw new \DomainException('Некорректный порядок секций главной.');
            $homeH1Count = 0;
            foreach ($document['sections'] as $section) {
                if (($section['surface'] ?? 'home') !== 'home' || !in_array('layout:'.$section['id'], $active, true)) continue;
                foreach ($section['rows'] as $row) foreach ($row['columns'] as $column) foreach ($column['elements'] as $element) {
                    if ($element['type'] === 'heading' && $element['level'] === 1) ++$homeH1Count;
                }
            }
            if ($homeH1Count > 1) throw new \DomainException('На главной странице уже есть несколько активных заголовков H1.');
            $sections = [];
            $used = [];
            foreach ($active as $key) {
                if (!is_string($key) || isset($used[$key])) throw new \DomainException('Секции главной должны быть уникальными.');
                $used[$key] = true;
                if (str_starts_with($key, 'layout:')) {
                    $id = substr($key, 7);
                    if (!isset($existing[$id])) throw new \DomainException('Не найдена native-секция.');
                    $sections[] = $key;
                    continue;
                }
                $section = $this->section($key, $theme, $blocks, $images, $seen, $storeName, $homeH1Count === 0);
                if ($section === null) continue; // These empty legacy collections were not rendered either.
                $document['sections'][] = $section;
                $sections[] = 'layout:'.$section['id'];
            }
            $usesCategoryImages = in_array('categories', $active, true);
            foreach ($document['sections'] as $section) {
                if (!in_array('layout:'.$section['id'], $sections, true)) continue;
                foreach ($section['rows'] as $row) foreach ($row['columns'] as $column) foreach ($column['elements'] as $element) {
                    if ($element['type'] === 'categories') $usesCategoryImages = true;
                }
            }
            if ($usesCategoryImages) {
                $categoryImages = $theme['category_images'] ?? [];
                if (!is_array($categoryImages)) throw new \DomainException('Некорректные изображения категорий.');
                foreach ($categoryImages as $slug => $image) {
                    if (!is_array($image)) throw new \DomainException('Некорректное изображение категории.');
                    $id = $this->imageId($image, 'image_id', 'image_url', $images);
                    $theme['category_images'][$slug] = array_replace($image, ['image_id' => $id, 'image_url' => $id === '' ? '' : $images[$id]->publicUrl]);
                }
            }
            $document = $normalizer->normalize($document, $images, array_keys($blocks), allowH1: true);
        } catch (InvalidTenantInput | \TypeError $error) {
            throw new \DomainException('Главную нельзя преобразовать без потери данных: '.$error->getMessage(), 0, $error);
        }

        // All legacy content, inactive block settings and merchant-owned data remain recoverable.
        return array_replace($theme, ['home_layout' => 'free', 'sections' => $sections, 'layout_document' => $document]);
    }

    private function section(string $key, array $theme, array $blocks, array $images, array &$seen, string $storeName, bool $heroH1): ?array
    {
        $id = $this->id('legacy-'.preg_replace('/[^a-z0-9-]/', '-', $key), $seen);
        if ($key === 'hero') return $this->hero($id, $theme, $images, $seen, $storeName, $heroH1);
        $labels = ['categories' => 'Категории', 'benefits' => 'Почему выбирают нас', 'content' => 'О магазине', 'reviews' => 'Отзывы покупателей', 'faq' => 'Частые вопросы', 'contacts' => 'Контакты магазина'];
        $rows = [];
        if ($key === 'featured' || str_starts_with($key, 'product:')) {
            $blockId = $key === 'featured' ? array_key_first($blocks) : substr($key, 8);
            $block = $blocks[$blockId] ?? null;
            if ($block === null) throw new \DomainException('Не найдена товарная подборка: '.$key);
            $elements = [$this->element($id, 'products', ['block_id' => $blockId, 'columns' => $block['columns'] ?? 3, 'layout' => $block['layout'] ?? 'grid'], $seen)];
            $rows[] = $this->row($id, [$elements], $seen);
            return ['id' => $id, 'label' => $block['title'] ?? 'Товары', 'rows' => $rows];
        }
        if (!isset($labels[$key])) throw new \DomainException('Секция пока не поддерживает преобразование: '.$key);
        $label = $theme[$key.'_title'] ?? $labels[$key];
        if ($key === 'categories') {
            $rows[] = $this->row($id, [[$this->element($id, 'categories', ['title' => $labels[$key], 'columns' => 3, 'mobile_columns' => 1], $seen)]], $seen);
        } elseif ($key === 'contacts') {
            $rows[] = $this->row($id, [[$this->heading($id, $labels[$key], 2, $seen), $this->element($id, 'contacts', ['title' => '', 'show_phone' => true, 'show_email' => true, 'show_address' => true], $seen)]], $seen);
        } elseif ($key === 'content') {
            $elements = [$this->heading($id, $label, 2, $seen), $this->text($id, $theme['content_text'] ?? '', $seen)];
            $this->buttons($id, ['button_label' => $theme['content_button_label'] ?? '', 'button_url' => $theme['content_button_url'] ?? ''], $elements, $seen);
            $imageId = $this->imageId($theme, 'content_image_id', 'content_image_url', $images);
            $columns = [$elements];
            if ($imageId !== '') {
                $image = [$this->image($id, $imageId, $seen)];
                $columns = ($theme['content_image_position'] ?? 'left') === 'left' ? [$image, $elements] : [$elements, $image];
            }
            $rows[] = $this->row($id, $columns, $seen);
        } else {
            $items = $theme[$key === 'faq' ? 'faqs' : $key] ?? [];
            if (!is_array($items) || !array_is_list($items)) throw new \DomainException('Некорректные данные секции: '.$key);
            if ($items === []) return null;
            $rows[] = $this->row($id, [[$this->heading($id, $label, 2, $seen)]], $seen);
            $columns = [];
            foreach ($items as $item) {
                if (!is_array($item)) throw new \DomainException('Некорректная карточка секции: '.$key);
                $elements = [];
                if ($key !== 'faq') {
                    $imageId = $this->imageId($item, $key === 'reviews' ? 'avatar_image_id' : 'image_id', $key === 'reviews' ? 'avatar_url' : 'image_url', $images,
                        $item['media_source'] ?? (isset($item[$key === 'reviews' ? 'avatar' : 'icon']) ? 'system-'.($key === 'reviews' ? 'review:' : 'benefit:').$item[$key === 'reviews' ? 'avatar' : 'icon'] : ''));
                    if ($imageId !== '') {
                        $image = $this->image($id, $imageId, $seen);
                        $image['max_width'] = $key === 'reviews' ? 64 : 48;
                        $elements[] = $image;
                    }
                }
                $elements[] = $this->heading($id, $item[$key === 'reviews' ? 'author' : ($key === 'faq' ? 'question' : 'title')] ?? '', 3, $seen);
                $elements[] = $this->text($id, $item[$key === 'faq' ? 'answer' : 'text'] ?? '', $seen);
                if ($key === 'reviews' && isset($item['rating'])) {
                    if (!is_int($item['rating']) || $item['rating'] < 1 || $item['rating'] > 5) throw new \DomainException('Некорректная оценка отзыва.');
                    $elements[] = $this->text($id, 'Оценка: '.$item['rating'].' из 5', $seen);
                }
                $columns[] = $elements;
            }
            foreach (array_chunk($columns, $key === 'faq' ? 2 : 3) as $chunk) $rows[] = $this->row($id, $chunk, $seen);
        }
        return ['id' => $id, 'label' => $label, 'rows' => $rows];
    }

    private function hero(string $id, array $theme, array $images, array &$seen, string $storeName, bool $heroH1): array
    {
        $slides = $theme['hero_slides'] ?? [];
        if ($slides === []) {
            // Mirror home.html.twig's displayed fallback without overwriting legacy source fields.
            $slides = [[
                'eyebrow' => ($theme['hero_eyebrow'] ?? '') ?: '',
                'title' => ($theme['hero_title'] ?? '') ?: $storeName,
                'text' => ($theme['hero_text'] ?? '') ?: 'Витрина магазина открыта. Ниже первые опубликованные товары.',
                'button_label' => ($theme['hero_button_label'] ?? '') ?: 'Смотреть товары', 'button_url' => '',
                'secondary_label' => '', 'secondary_url' => '',
                'alignment' => ($theme['hero_alignment'] ?? '') ?: 'left', 'overlay' => $theme['hero_overlay'] ?? 60,
                'vertical_alignment' => 'center', 'content_width' => 'medium', 'image_position' => 'center',
                'image_id' => $theme['hero_image_id'] ?? '', 'image_url' => $theme['hero_image_url'] ?? '',
            ]];
        }
        if (!is_array($slides) || !array_is_list($slides) || count($slides) > 5) throw new \DomainException('Можно преобразовать не больше пяти слайдов без потери данных.');
        $section = ['id' => $id, 'label' => 'Главные предложения', 'padding' => 48, 'rows' => []];
        foreach ($slides as $index => $slide) {
            if (!is_array($slide)) throw new \DomainException('Некорректный слайд.');
            $alignment = $slide['alignment'] ?? 'left';
            $elements = [];
            if (($slide['eyebrow'] ?? '') !== '') $elements[] = $this->text($id, $slide['eyebrow'], $seen);
            $elements[] = $this->heading($id, $slide['title'] ?? '', $index === 0 && $heroH1 ? 1 : 2, $seen);
            $copy = $this->text($id, $slide['text'] ?? '', $seen, 'html');
            $buttons = [];
            $this->buttons($id, $slide, $buttons, $seen);
            $elements = array_merge($elements, ($slide['content_order'] ?? 'text-first') === 'buttons-first' ? array_merge($buttons, [$copy]) : array_merge([$copy], $buttons));
            foreach ($elements as &$element) $element['align'] = $alignment;
            unset($element);
            $imageId = $this->imageId($slide, 'image_id', 'image_url', $images);
            $mobileId = $this->imageId($slide, 'mobile_image_id', 'mobile_image_url', $images);
            $columns = [$elements];
            if ($index === 0) {
                $section += ['background_image_id' => $imageId, 'mobile_background_image_id' => $mobileId ?: $imageId,
                    'background_position' => $slide['image_position'] ?? 'center', 'background_overlay' => $slide['overlay'] ?? 0,
                    'text_tone' => $slide['text_tone'] ?? 'auto', 'min_height' => $slide['height'] ?? 'regular',
                    'content_width' => match ($slide['content_width'] ?? 'medium') {'medium' => 'standard', default => $slide['content_width']},
                    'vertical_alignment' => $slide['vertical_alignment'] ?? 'center'];
            } elseif ($imageId !== '' || $mobileId !== '') {
                $image = $this->image($id, $imageId ?: $mobileId, $seen);
                if ($mobileId !== '') $image['mobile_image_id'] = $mobileId;
                $columns[] = [$image];
            }
            $section['rows'][] = $this->row($id, $columns, $seen);
        }
        return $section;
    }

    private function productBlocks(array $theme): array
    {
        $blocks = $theme['product_blocks'] ?? [];
        if (!is_array($blocks) || !array_is_list($blocks)) throw new \DomainException('Некорректные товарные подборки.');
        if ($blocks === []) return ['featured' => ['title' => $theme['featured_title'] ?? 'Популярное', 'columns' => $theme['featured_columns'] ?? 4, 'layout' => $theme['featured_layout'] ?? 'grid']];
        $result = [];
        foreach ($blocks as $block) {
            if (!is_array($block) || !is_string($block['id'] ?? null) || !preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/D', $block['id']) || isset($result[$block['id']])) throw new \DomainException('Некорректный идентификатор товарной подборки.');
            $result[$block['id']] = $block;
        }
        return $result;
    }

    private function imageId(array $value, string $idKey, string $urlKey, array $images, mixed $fallback = ''): string
    {
        $id = $value[$idKey] ?? '';
        if (!is_string($id) || !is_string($fallback)) throw new \DomainException('Некорректный идентификатор изображения.');
        if ($id === '' && $fallback !== '') {
            $id = str_starts_with($fallback, 'media:') ? substr($fallback, 6) : $fallback;
        }
        if ($id !== '' && !isset($images[$id])) throw new \DomainException('Изображение не разрешено для этого магазина: '.$id);
        if ($id === '' && ($value[$urlKey] ?? '') !== '') throw new \DomainException('Изображение без разрешенного ID нельзя перенести по одному URL.');
        return $id;
    }

    private function buttons(string $id, array $slide, array &$elements, array &$seen): void
    {
        foreach (['button' => 'primary', 'secondary' => 'secondary'] as $prefix => $style) {
            $labelKey = $prefix === 'button' ? 'button_label' : 'secondary_label';
            $urlKey = $prefix === 'button' ? 'button_url' : 'secondary_url';
            if (($slide[$labelKey] ?? '') !== '') $elements[] = $this->element($id, 'button', ['label' => $slide[$labelKey], 'url' => $slide[$urlKey] ?? '', 'style' => $style], $seen);
        }
    }

    private function row(string $id, array $elementsByColumn, array &$seen): array
    {
        $columns = [];
        foreach ($elementsByColumn as $elements) $columns[] = ['id' => $this->id($id.'-column', $seen), 'span' => 12 / count($elementsByColumn), 'elements' => $elements];
        return ['id' => $this->id($id.'-row', $seen), 'gap' => 24, 'columns' => $columns];
    }

    private function heading(string $id, mixed $text, int $level, array &$seen): array
    {
        return $this->element($id, 'heading', ['text' => $text, 'level' => $level], $seen);
    }

    private function text(string $id, mixed $text, array &$seen, string $format = 'plain'): array
    {
        return $this->element($id, 'text', ['text' => $text, 'format' => $format], $seen);
    }

    private function image(string $id, string $imageId, array &$seen): array
    {
        return $this->element($id, 'image', ['image_id' => $imageId, 'alt' => '', 'ratio' => 'auto', 'fit' => 'contain'], $seen);
    }

    private function element(string $id, string $type, array $value, array &$seen): array
    {
        return ['id' => $this->id($id.'-'.$type, $seen), 'type' => $type] + $value;
    }

    private function id(string $base, array &$seen): string
    {
        $base = substr($base, 0, 40);
        $id = $base;
        for ($suffix = 2; isset($seen[$id]); ++$suffix) $id = $base.'-'.$suffix;
        $seen[$id] = true;
        return $id;
    }

    private function reserveIds(array $nodes, array &$seen): void
    {
        foreach ($nodes as $node) {
            $seen[$node['id']] = true;
            foreach (['rows', 'columns', 'elements'] as $key) if (isset($node[$key]) && is_array($node[$key])) $this->reserveIds($node[$key], $seen);
        }
    }
}
