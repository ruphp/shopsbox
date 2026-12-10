<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http\Form;

use App\Tenant\Application\Dto\UpdateStoreAppearanceInput;
use App\Tenant\Application\Exception\InvalidTenantInput;
use Symfony\Component\HttpFoundation\Request;

final readonly class UpdateStoreAppearanceForm
{
    public function fromRequest(Request $request, string $ownerEmail): UpdateStoreAppearanceInput
    {
        $layout = null;
        if ($request->request->has('layout_document')) {
            $json = $request->request->getString('layout_document');
            if (strlen($json) > 131072) throw InvalidTenantInput::forField('layout_document', 'Макет слишком большой.');
            try { $layout = json_decode($json, true, 16, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { throw InvalidTenantInput::forField('layout_document', 'Некорректный документ макета.'); }
            if (!is_array($layout)) throw InvalidTenantInput::forField('layout_document', 'Некорректный документ макета.');
        }
        $homeLayout = $request->request->has('home_layout') ? $request->request->getString('home_layout') : null;
        $heroPresentation = $request->request->has('hero_presentation') ? $request->request->getString('hero_presentation') : null;
        $enabled = array_values(array_map('strval', $request->request->all('enabled_sections')));
        $positions = $request->request->all('section_positions');
        usort($enabled, static function (string $left, string $right) use ($positions): int {
            return ((int) ($positions[$left] ?? 99)) <=> ((int) ($positions[$right] ?? 99));
        });
        // Missing layout is resolved against saved settings by the use case.
        if ($homeLayout === 'classic' && ($heroIndex = array_search('hero', $enabled, true)) !== false) {
            array_splice($enabled, $heroIndex, 1);
            array_unshift($enabled, 'hero');
        }

        return new UpdateStoreAppearanceInput(
            $ownerEmail,
            (string) $request->request->get('template', 'classic'),
            (string) $request->request->get('primary_color', '#0077b6'),
            (string) $request->request->get('hero_title', ''),
            (string) $request->request->get('hero_text', ''),
            $enabled,
            $this->emptyToNull($request->request->getString('logo_image_id')),
            $this->emptyToNull($request->request->getString('hero_image_id')),
            $request->request->getBoolean('show_store_name_with_logo'),
            (string) $request->request->get('hero_eyebrow', ''),
            (string) $request->request->get('hero_button_label', 'Смотреть товары'),
            (string) $request->request->get('hero_alignment', 'left'),
            $request->request->getInt('hero_overlay', 60),
            (string) $request->request->get('featured_title', 'Популярное'),
            $request->request->getInt('featured_columns', 4),
            $request->request->getBoolean('featured_show_description'),
            (string) $request->request->get('seo_title', ''),
            (string) $request->request->get('seo_description', ''),
            array_values(array_filter(
                $request->request->all('hero_slides'),
                static fn (mixed $slide): bool => is_array($slide),
            )),
            $request->request->getBoolean('hero_autoplay'),
            $request->request->getInt('hero_interval', 5),
            (string) $request->request->get('featured_layout', 'grid'),
            $request->request->getInt('featured_limit', 6),
            (string) $request->request->get('featured_source', 'latest'),
            (string) $request->request->get('featured_category_slug', ''),
            array_values(array_map('strval', $request->request->all('featured_product_ids'))),
            array_map('strval', $request->request->all('category_image_ids')),
            (string) $request->request->get('benefits_title', 'Почему выбирают нас'),
            array_values(array_filter(
                $request->request->all('benefits'),
                static fn (mixed $benefit): bool => is_array($benefit),
            )),
            (string) $request->request->get('content_title', 'О магазине'),
            (string) $request->request->get('content_text', ''),
            $this->emptyToNull($request->request->getString('content_image_id')),
            (string) $request->request->get('content_image_position', 'left'),
            (string) $request->request->get('content_button_label', ''),
            (string) $request->request->get('content_button_url', ''),
            (string) $request->request->get('reviews_title', 'Отзывы покупателей'),
            array_values(array_filter($request->request->all('reviews'), static fn (mixed $review): bool => is_array($review))),
            (string) $request->request->get('faq_title', 'Частые вопросы'),
            array_values(array_filter($request->request->all('faqs'), static fn (mixed $faq): bool => is_array($faq))),
            (string) $request->request->get('appearance_action', 'draft'),
            $request->request->getBoolean('featured_autoplay'),
            $request->request->getInt('featured_interval', 5),
            array_values(array_filter(
                $request->request->all('product_blocks'),
                static fn (mixed $block): bool => is_array($block),
            )),
            (string) $request->request->get('font_family', 'system'),
            (string) $request->request->get('content_width', 'standard'),
            (string) $request->request->get('page_background', 'white'),
            (string) $request->request->get('corner_style', 'soft'),
            (string) $request->request->get('section_spacing', 'standard'),
            (string) $request->request->get('card_style', 'outlined'),
            $layout,
            $request->request->has('design_tokens_present') ? $request->request->all('design_tokens') : null,
            $request->request->getString('appearance_version') ?: null,
            $request->request->has('chrome_present') ? $request->request->all('chrome') : null,
            $request->request->has('commerce_templates_present') ? $request->request->all('commerce_templates') : null,
            $request->request->has('collection_layouts_present') ? $request->request->all('collection_layouts') : null,
            $request->request->getString('style_preset') ?: null,
            $request->request->has('storefront_tools_present') ? $request->request->all('storefront_tools') : null,
            $homeLayout,
            $heroPresentation,
            $request->request->has('design_style') ? $request->request->getString('design_style') : null,
        );
    }

    private function emptyToNull(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
