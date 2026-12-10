<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

final class NativeFlowerKitComposition
{
    private int $counter = 0;

    private function __construct(private array $kit, private array $style, private array $theme)
    {
    }

    public static function build(array $kit, array $style, array $theme): array
    {
        $builder = new self($kit, $style, $theme);
        $family = $style['native_composition'];
        if (!in_array($family, ['catalog', 'promotional', 'brand', 'collections', 'story'], true)) throw new \DomainException('Unknown native flower composition');
        $sections = [];
        foreach ($style['sections'] as $key) {
            if (!str_starts_with($key, 'layout:')) throw new \DomainException('Native kit sections must reference the layout document');
            $id = substr($key, 7);
            $sections[] = match ($id) {
                'kit-intro' => $builder->intro($family),
                'kit-mosaic' => $builder->mosaic(),
                'kit-categories' => $builder->categoriesSection($family),
                'kit-assortment' => $builder->assortment($family),
                'kit-collection' => $builder->collection(),
                'kit-story' => $builder->story($family),
                'kit-benefits' => $builder->benefits(),
                'kit-reviews' => $builder->reviews(),
                'kit-selection' => $builder->selection(),
                'kit-help' => $builder->help(),
                default => throw new \DomainException('Unknown native kit section'),
            };
        }
        return (new LayoutDocumentNormalizer())->normalize(['version'=>1, 'sections'=>$sections], [], array_column($theme['product_blocks'], 'id'), allowH1: true);
    }

    private function intro(string $family): array
    {
        $slide = $this->slide(0);
        $copy = [
            $this->element('text', ['text'=>$slide['eyebrow'], 'size'=>'small']),
            $this->heading($slide['title'], $family === 'collections' ? 2 : 1),
            $this->element('text', ['text'=>$slide['text']]),
            $this->button($slide['button_label'], $slide['button_url'] ?? ''),
        ];
        if ($family === 'story') {
            $image = $this->image($this->style['images'][0], $slide['title']);
            if (isset($this->style['mobile_images'][0])) $image['mobile_image_id'] = 'system-kit:flowers:'.$this->style['mobile_images'][0];
            return $this->section('kit-intro', $slide['title'], [
                $this->row([$this->column(12, $copy)]),
                $this->row([$this->column(12, [$image])]),
            ], ['padding'=>32]);
        }
        $copy[] = $this->button('Помочь выбрать', '#section-kit-selection', 'secondary');
        $background = [
            'background_image_id'=>'system-kit:flowers:'.$this->style['images'][0],
            'background_position'=>'center', 'background_overlay'=>0, 'text_tone'=>$this->style['tone'],
            'min_height'=>$family === 'brand' ? 'tall' : 'regular', 'content_width'=>'wide', 'padding'=>48,
        ];
        if (in_array($family, ['catalog', 'brand', 'collections'], true) && isset($this->style['mobile_images'][0])) {
            $background += [
                'mobile_background_image_id'=>'system-kit:flowers:'.$this->style['mobile_images'][0],
                'mobile_background_position'=>$family === 'catalog' ? 'top' : 'center',
                'mobile_background_overlay'=>65,
                'mobile_background_overlay_tone'=>$this->style['tone'] === 'light' ? 'dark' : 'light',
            ];
        }
        return $this->section('kit-intro', $slide['title'], [
            $this->row([
                $this->column(6, $copy, ['align'=>'center', 'responsive'=>['mobile'=>['span'=>12]]]),
                $this->column(6, [], ['responsive'=>['mobile'=>['hidden'=>true]]]),
            ]),
        ], $background);
    }

    private function mosaic(): array
    {
        $columns = [];
        foreach ($this->style['images'] as $index => $image) {
            $slide = $this->slide($index);
            $columns[] = $this->column($index === 0 ? 6 : 3, [
                $this->image($this->style['mobile_images'][$index] ?? $image, $slide['title'], $index === 0 ? 'landscape' : 'portrait'),
                $this->heading($slide['title'], $index === 0 ? 1 : 2),
                $this->element('text', ['text'=>$slide['text']]),
                $this->button($slide['button_label'], $slide['button_url'] ?? '', $index === 0 ? 'primary' : 'link'),
            ]);
        }
        return $this->section('kit-mosaic', 'Цветочная мозаика', [$this->row($columns, 16)], ['padding'=>16]);
    }

    private function categoriesSection(string $family): array
    {
        $elements = [];
        if ($family === 'collections') {
            $elements[] = $this->heading($this->kit['name'], 1);
            $elements[] = $this->element('text', ['text'=>$this->kit['slides'][0]['text']]);
        }
        $elements[] = $this->categories(3, 'portrait');
        return $this->section('kit-categories', 'Коллекции цветов', [$this->row([$this->column(12, $elements)])]);
    }

    private function assortment(string $family): array
    {
        if ($family === 'catalog') {
            $rows = [$this->row([
                $this->column(3, [$this->categories(1, 'landscape')]),
                $this->column(9, [$this->products('kit-featured')]),
            ])];
        } else {
            $rows = [$this->row([$this->column(12, [$this->products('kit-featured')])])];
            if ($family === 'promotional') {
                $rows[] = $this->row([$this->column(12, [$this->products('kit-collection')])]);
                $rows[] = $this->row([$this->column(12, $this->promotion())]);
            } elseif (in_array($family, ['brand', 'story'], true)) {
                $rows[] = $this->row([$this->column(12, [$this->categories(3)])]);
            }
        }
        return $this->section('kit-assortment', $this->kit['featured_title'], $rows);
    }

    private function collection(): array
    {
        return $this->section('kit-collection', $this->kit['collection_title'], [
            $this->row([$this->column(12, [$this->products('kit-collection')])]),
            $this->row([$this->column(12, $this->promotion())]),
        ]);
    }

    private function story(string $family): array
    {
        $copy = [
            $this->heading($this->kit['content_title']),
            $this->element('text', ['text'=>$this->kit['content_text']]),
            $this->button('Помочь с выбором', '#section-kit-selection', 'secondary'),
        ];
        $photo = [$this->image($this->style['content_image'] ?? $this->kit['category_images']['avtorskie'], $this->kit['content_title'], 'portrait')];
        $columns = $family === 'brand'
            ? [$this->column(7, $photo), $this->column(5, $copy, ['align'=>'center'])]
            : [$this->column(7, $copy, ['align'=>'center']), $this->column(5, $photo)];
        $rows = [$this->row($columns, 32)];
        if ($family === 'collections') array_push($rows, ...$this->reviewRows());
        return $this->section('kit-story', $this->kit['content_title'], $rows);
    }

    private function benefits(): array
    {
        $columns = [];
        foreach ($this->kit['benefits'] as $benefit) {
            $columns[] = $this->column(4, [$this->heading($benefit['title'], 3), $this->element('text', ['text'=>$benefit['text']])]);
        }
        return $this->section('kit-benefits', $this->kit['benefits_title'], [
            $this->row([$this->column(12, [$this->heading($this->kit['benefits_title'])])]),
            $this->row($columns),
        ], ['background'=>$this->theme['design_tokens']['surface_color']]);
    }

    private function reviews(): array
    {
        return $this->section('kit-reviews', $this->kit['reviews_title'], $this->reviewRows());
    }

    private function reviewRows(): array
    {
        $columns = [];
        foreach ($this->kit['reviews'] as $review) {
            $columns[] = $this->column(4, [
                $this->heading($review['author'], 3),
                $this->element('text', ['text'=>$review['text']]),
                $this->element('text', ['text'=>$review['rating'].' / 5', 'size'=>'small']),
            ]);
        }
        return [$this->row([$this->column(12, [$this->heading($this->kit['reviews_title'])])]), $this->row($columns)];
    }

    private function selection(): array
    {
        return $this->section('kit-selection', $this->kit['quiz_title'], [$this->row([$this->column(12, [$this->element('quiz', [
            'title'=>$this->kit['quiz_title'], 'description'=>$this->kit['quiz_description'], 'questions'=>$this->kit['quiz_questions'],
            'submit_label'=>'Передать пожелания', 'display'=>'inline', ...$this->documentLinks(),
        ])])])]);
    }

    private function help(): array
    {
        $items = [];
        foreach ($this->kit['faqs'] as $faq) $items[] = ['id'=>$this->id('answer'), 'title'=>$faq['question'], 'text'=>$faq['answer']];
        return $this->section('kit-help', $this->kit['faq_title'], [$this->row([
            $this->column(8, [$this->heading($this->kit['faq_title']), $this->element('accordion', ['items'=>$items])]),
            $this->column(4, [
                $this->heading($this->kit['contact_title']),
                $this->element('text', ['text'=>$this->kit['contact_text']]),
                $this->element('form', ['kind'=>'callback', 'title'=>$this->kit['contact_title'], 'display'=>'popup', 'trigger_label'=>'Обсудить с нами', 'submit_label'=>'Жду звонка', ...$this->documentLinks()]),
            ]),
        ])]);
    }

    private function promotion(): array
    {
        return [$this->heading($this->kit['promotion_title']), $this->element('text', ['text'=>$this->kit['promotion_text']]), $this->button('Выбрать в каталоге')];
    }

    private function products(string $id): array
    {
        foreach ($this->theme['product_blocks'] as $block) {
            if ($block['id'] === $id) return $this->element('products', ['block_id'=>$id, 'columns'=>$block['columns'], 'layout'=>$block['layout'] ?? 'grid']);
        }
        throw new \DomainException('Native kit product block missing');
    }

    private function categories(int $columns, string $ratio = 'square'): array
    {
        return $this->element('categories', ['title'=>'', 'columns'=>$columns, 'mobile_columns'=>2, 'image_ratio'=>$ratio, 'image_fit'=>'cover']);
    }

    private function image(string $filename, string $alt, string $ratio = 'landscape'): array
    {
        return $this->element('image', ['image_id'=>'system-kit:flowers:'.$filename, 'alt'=>$alt, 'ratio'=>$ratio, 'fit'=>'cover']);
    }

    private function heading(string $text, int $level = 2): array
    {
        $weight = match ($this->style['native_composition']) {
            'brand', 'story'=>400,
            'collections'=>500,
            default=>600,
        };
        return $this->element('heading', ['text'=>$text, 'level'=>$level, 'size'=>$level === 1 ? 'large' : 'normal', 'font_weight'=>$weight]);
    }

    private function button(string $label, string $url = '', string $style = 'primary'): array
    {
        if ($style === 'primary') $style = match ($this->style['native_composition']) {
            'brand'=>'link',
            'story'=>'secondary',
            default=>'primary',
        };
        return $this->element('button', ['label'=>$label, 'url'=>$url, 'style'=>$style]);
    }

    private function element(string $type, array $fields): array
    {
        return ['id'=>$this->id('element'), 'type'=>$type] + $fields;
    }

    private function column(int $span, array $elements, array $fields = []): array
    {
        return ['id'=>$this->id('column'), 'span'=>$span, 'elements'=>$elements] + $fields;
    }

    private function row(array $columns, int $gap = 24): array
    {
        return ['id'=>$this->id('row'), 'gap'=>$gap, 'responsive'=>['mobile'=>['columns'=>1]], 'columns'=>$columns];
    }

    private function section(string $id, string $label, array $rows, array $fields = []): array
    {
        return ['id'=>$id, 'label'=>$label, 'rows'=>$rows] + $fields;
    }

    private function slide(int $index): array
    {
        return array_replace($this->kit['slides'][$index] ?? $this->kit['slides'][0], $this->style['slide_overrides'][$index] ?? []);
    }

    private function documentLinks(): array
    {
        $feedback = $this->theme['storefront_tools']['feedback'] ?? [];
        return ['privacy_slug'=>$feedback['privacy_slug'] ?? 'privacy', 'consent_slug'=>$feedback['consent_slug'] ?? ''];
    }

    private function id(string $kind): string
    {
        return 'flower-'.$kind.'-'.++$this->counter;
    }
}
