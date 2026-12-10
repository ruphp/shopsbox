<?php

declare(strict_types=1);

namespace App\Tenant\Application\UseCase;

use App\FileStorage\Application\Contracts\StoreMediaLibraryRepository;
use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Tenant\Application\Contracts\EntityFlusher;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Dto\AppearancePreviewView;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use App\Tenant\Application\Service\LegacyThemeLayoutConverter;
use App\Tenant\Application\Service\StoreDesignTokens;
use App\Tenant\Application\Dto\UpdateStoreAppearanceInput;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;

final readonly class UpdateStoreAppearanceUseCase
{
    private const TEMPLATES = ['classic', 'catalog', 'accent'];
    private const HOME_LAYOUTS = ['classic', 'catalog', 'promotional', 'brand', 'collections', 'story', 'free'];
    private const HERO_PRESENTATIONS = ['slider', 'mosaic'];
    private const FONT_FAMILIES = ['system', 'modern', 'humanist', 'serif'];
    private const CONTENT_WIDTHS = ['compact', 'standard', 'wide'];
    private const PAGE_BACKGROUNDS = ['white', 'soft', 'cool'];
    private const CORNER_STYLES = ['square', 'soft', 'rounded'];
    private const SECTION_SPACINGS = ['compact', 'standard', 'spacious'];
    private const CARD_STYLES = ['outlined', 'shadow', 'flat'];
    private const SECTIONS = ['hero', 'categories', 'featured', 'benefits', 'content', 'reviews', 'faq', 'contacts'];
    private const BENEFIT_ICONS = ['delivery', 'quality', 'support', 'payment', 'return', 'secure', 'gift', 'stock', 'pickup', 'custom', 'droplet', 'palette', 'flask-conical', 'package-open'];
    private const REVIEW_AVATARS = ['person-1', 'person-2', 'person-3', 'person-4', 'person-5', 'person-6', 'person-7', 'person-8', 'person-9', 'person-10'];

    public function __construct(
        private StoreRepository $storeRepository,
        private EntityFlusher $entityFlusher,
        private StoreMediaLibraryRepository $mediaLibraryRepository,
        private ?\App\Tenant\Application\Contracts\AppearanceRevisionRepository $revisions = null,
        private ?\App\Catalog\Application\Contracts\CategoryRepository $categories = null,
        private ?\App\Tenant\Application\Contracts\MerchantPagesRepository $merchantPages = null,
    ) {
    }

    private function prepare(UpdateStoreAppearanceInput $input, bool $preview = false): AppearancePreviewView
    {
        $email = strtolower(trim($input->ownerEmail));
        $current = $this->storeRepository->findSettingsByOwnerEmail($email);
        if (!$current instanceof StoreSettingsView) {
            throw new StoreSettingsAccessDenied('Настройки магазина недоступны для этой учётной записи.');
        }

        if (!in_array($input->action, ['draft', 'publish'], true)) {
            throw InvalidTenantInput::forField('appearance_action', 'Неизвестное действие с оформлением.');
        }

        $template = trim($input->template);
        if (!in_array($template, self::TEMPLATES, true)) {
            throw InvalidTenantInput::forField('template', 'Выберите доступный шаблон витрины.');
        }

        $primaryColor = strtolower(trim($input->primaryColor));
        if (!preg_match('/^#[0-9a-f]{6}$/', $primaryColor)) {
            throw InvalidTenantInput::forField('primary_color', 'Укажите основной цвет в формате #RRGGBB.');
        }
        $fontFamily = in_array($input->fontFamily, self::FONT_FAMILIES, true) ? $input->fontFamily : 'system';
        $contentWidth = in_array($input->contentWidth, self::CONTENT_WIDTHS, true) ? $input->contentWidth : 'standard';
        $pageBackground = in_array($input->pageBackground, self::PAGE_BACKGROUNDS, true) ? $input->pageBackground : 'white';
        $cornerStyle = in_array($input->cornerStyle, self::CORNER_STYLES, true) ? $input->cornerStyle : 'soft';
        $sectionSpacing = in_array($input->sectionSpacing, self::SECTION_SPACINGS, true) ? $input->sectionSpacing : 'standard';
        $cardStyle = in_array($input->cardStyle, self::CARD_STYLES, true) ? $input->cardStyle : 'outlined';

        $images = [];
        foreach ((new \App\FileStorage\Application\SystemMediaCatalog())->bannerImages() as $image) $images[$image->id] = $image;
        foreach ((new \App\FileStorage\Application\SystemMediaCatalog())->logoImages() as $image) $images[$image->id] = $image;
        foreach ((new \App\FileStorage\Application\SystemMediaCatalog())->decorativeImages() as $image) $images[$image->id] = $image;
        foreach ((new \App\FileStorage\Application\SystemMediaCatalog())->kitImages() as $image) $images[$image->id] = $image;
        foreach ($this->mediaLibraryRepository->listByStore($current->storeId, 'image') as $image) {
            $images[$image->id] = $image;
        }

        $heroTitle = trim($input->heroTitle);
        $heroText = trim($input->heroText);
        if (mb_strlen($heroTitle) > 120) {
            throw InvalidTenantInput::forField('hero_title', 'Заголовок баннера должен быть не длиннее 120 символов.');
        }
        if (mb_strlen($heroText) > 5000) {
            throw InvalidTenantInput::forField('hero_text', 'Текст баннера должен быть не длиннее 5000 символов.');
        }

        $heroEyebrow = trim($input->heroEyebrow);
        $heroButtonLabel = trim($input->heroButtonLabel);
        $featuredTitle = trim($input->featuredTitle);
        $seoTitle = trim($input->seoTitle);
        $seoDescription = trim($input->seoDescription);
        if (mb_strlen($heroEyebrow) > 60) {
            throw InvalidTenantInput::forField('hero_eyebrow', 'Надзаголовок баннера должен быть не длиннее 60 символов.');
        }
        if ($heroButtonLabel === '' || mb_strlen($heroButtonLabel) > 40) {
            throw InvalidTenantInput::forField('hero_button_label', 'Укажите текст кнопки баннера, до 40 символов.');
        }
        if ($featuredTitle === '' || mb_strlen($featuredTitle) > 80) {
            throw InvalidTenantInput::forField('featured_title', 'Укажите заголовок товарной подборки, до 80 символов.');
        }
        if (mb_strlen($seoTitle) > 70) {
            throw InvalidTenantInput::forField('seo_title', 'SEO-заголовок должен быть не длиннее 70 символов.');
        }
        if (mb_strlen($seoDescription) > 180) {
            throw InvalidTenantInput::forField('seo_description', 'SEO-описание должно быть не длиннее 180 символов.');
        }
        $heroAlignment = in_array($input->heroAlignment, ['left', 'center', 'right'], true)
            ? $input->heroAlignment
            : 'left';
        $heroOverlay = max(0, min(90, $input->heroOverlay));
        $featuredColumns = in_array($input->featuredColumns, [2, 3, 4, 5], true)
            ? $input->featuredColumns
            : 4;
        $featuredLayout = in_array($input->featuredLayout, ['grid', 'carousel'], true)
            ? $input->featuredLayout
            : 'grid';
        $featuredLimit = max(4, min(12, $input->featuredLimit));
        $featuredInterval = in_array($input->featuredInterval, [3, 5, 7, 10], true)
            ? $input->featuredInterval
            : 5;
        $featuredSource = in_array($input->featuredSource, ['latest', 'popular', 'category', 'manual'], true)
            ? $input->featuredSource
            : 'latest';
        $featuredCategorySlug = mb_substr(trim($input->featuredCategorySlug), 0, 120);
        $featuredProductIds = array_values(array_unique(array_slice(array_filter(
            array_map('trim', $input->featuredProductIds),
            static fn (string $id): bool => preg_match('/^[0-9a-f-]{20,40}$/i', $id) === 1,
        ), 0, 20)));
        if ($featuredSource === 'category' && $featuredCategorySlug === '') {
            throw InvalidTenantInput::forField('featured_category_slug', 'Выберите категорию для товарной подборки.');
        }
        if ($featuredSource === 'manual' && $featuredProductIds === []) {
            throw InvalidTenantInput::forField('featured_product_ids', 'Выберите хотя бы один товар для подборки.');
        }

        $productBlockInputs = $input->productBlocks;
        if ($productBlockInputs === []) {
            $productBlockInputs = [[
                'id' => 'featured',
                'title' => $featuredTitle,
                'columns' => $featuredColumns,
                'show_description' => $input->featuredShowDescription,
                'layout' => $featuredLayout,
                'limit' => $featuredLimit,
                'source' => $featuredSource,
                'category_slug' => $featuredCategorySlug,
                'product_ids' => $featuredProductIds,
                'autoplay' => $input->featuredAutoplay,
                'interval' => $featuredInterval,
            ]];
        }
        $productBlocks = $this->normalizeProductBlocks($productBlockInputs);
        $currentAppearance = is_array($current->themeSettings['appearance_draft'] ?? null) ? $current->themeSettings['appearance_draft'] : $current->themeSettings;
        $homeLayout = $input->homeLayout ?? $currentAppearance['home_layout'] ?? $current->themeSettings['home_layout'] ?? 'classic';
        if (!in_array($homeLayout, self::HOME_LAYOUTS, true)) {
            throw InvalidTenantInput::forField('home_layout', 'Выберите композицию главной страницы.');
        }
        $heroPresentation = $input->heroPresentation ?? $currentAppearance['hero_presentation'] ?? $current->themeSettings['hero_presentation'] ?? 'slider';
        if (!in_array($heroPresentation, self::HERO_PRESENTATIONS, true)) {
            throw InvalidTenantInput::forField('hero_presentation', 'Выберите вид главного блока.');
        }
        $design = new StoreDesignTokens();
        $designStyle = $input->designStyle ?? $design->styleKey($currentAppearance);
        $designTokens = $design->normalize($input->designTokens ?? (array) ($currentAppearance['design_tokens'] ?? []));
        if ($input->designTokens !== null) $designTokens = array_replace($design->styleDefaults($designStyle), $designTokens);
        $existingLayout = $currentAppearance['layout_document'] ?? ['version' => 1, 'sections' => []];
        if (!is_array($existingLayout)) throw InvalidTenantInput::forField('layout_document', 'Некорректный сохраненный макет.');
        if ($input->layoutDocument === null && !empty($existingLayout['sections'])) {
            throw InvalidTenantInput::forField('layout_document', 'Обновите редактор перед изменением витрины со свободными секциями.');
        }
        $layoutNormalizer = new LayoutDocumentNormalizer();
        $layout = $layoutNormalizer->normalize($input->layoutDocument ?? $existingLayout, $images, array_column($productBlocks, 'id'), allowH1: $homeLayout === 'free');
        $footerSections = static fn (array $doc): array => array_values(array_filter($doc['sections'], static fn (array $item): bool => ($item['surface'] ?? '') === 'footer'));
        $footerChanged = false;
        if ($input->layoutDocument !== null && ($input->chrome['footer']['native_editor'] ?? '') === '1' && ($currentAppearance['chrome']['footer']['layout'] ?? '') !== 'sections') {
            $projected = (new LegacyThemeLayoutConverter())->withFooter($currentAppearance, $images, $current->name, $current->previewDomain());
            $original = $layoutNormalizer->normalize(['version' => 1, 'sections' => $footerSections($projected['layout_document'])], $images, array_column($productBlocks, 'id'));
            $activeFooter = static function (array $keys, array $doc) use ($footerSections): array {
                return array_values(array_intersect($keys, array_map(static fn (array $section): string => 'layout:'.$section['id'], $footerSections($doc))));
            };
            $footerChanged = $footerSections($original) !== $footerSections($layout) || $activeFooter($projected['sections'], $original) !== $activeFooter($input->sections, $layout);
            if (!$preview && !$footerChanged) {
                $storedIds = array_column($existingLayout['sections'], 'id');
                $layout['sections'] = array_values(array_filter($layout['sections'], static fn (array $section): bool => ($section['surface'] ?? '') !== 'footer' || in_array($section['id'], $storedIds, true)));
            }
        }
        $layoutIds = array_column($layout['sections'], 'id');
        $firstProductBlock = $productBlocks[0];
        $featuredTitle = $firstProductBlock['title'];
        $featuredColumns = $firstProductBlock['columns'];
        $featuredLayout = $firstProductBlock['layout'];
        $featuredLimit = $firstProductBlock['limit'];
        $featuredSource = $firstProductBlock['source'];
        $featuredCategorySlug = $firstProductBlock['category_slug'];
        $featuredProductIds = $firstProductBlock['product_ids'];
        $featuredInterval = $firstProductBlock['interval'];

        $benefitsTitle = trim($input->benefitsTitle);
        if ($benefitsTitle === '' || mb_strlen($benefitsTitle) > 80) {
            throw InvalidTenantInput::forField('benefits_title', 'Укажите заголовок преимуществ, до 80 символов.');
        }
        $benefits = [];
        foreach (array_slice($input->benefits, 0, 6) as $benefitIndex => $benefit) {
            $title = trim((string) ($benefit['title'] ?? ''));
            $text = trim((string) ($benefit['text'] ?? ''));
            if ($title === '' && $text === '') {
                continue;
            }
            if ($title === '' || mb_strlen($title) > 60 || mb_strlen($text) > 240) {
                throw InvalidTenantInput::forField('benefits', 'Укажите для каждого преимущества заголовок до 60 символов и текст до 240 символов.');
            }
            $fallbackIcon = self::BENEFIT_ICONS[$benefitIndex % count(self::BENEFIT_ICONS)];
            $legacyIcon = trim((string) ($benefit['icon'] ?? ''));
            $media = $this->normalizeMediaChoice(
                (string) ($benefit['media'] ?? ($legacyIcon === '' ? '' : 'system-benefit:'.$legacyIcon)),
                'benefit',
                $fallbackIcon,
                $images,
            );
            $color = strtolower(trim((string) ($benefit['color'] ?? $primaryColor)));
            if (!preg_match('/^#[0-9a-f]{6}$/', $color)) {
                $color = $primaryColor;
            }
            $benefits[] = [
                'title' => $title,
                'text' => $text,
                'icon' => $media['legacy_key'],
                'media_source' => $media['source'],
                'image_id' => $media['image_id'],
                'image_url' => $media['image_url'],
                'color' => $color,
            ];
        }
        $contentTitle = trim($input->contentTitle);
        $contentText = trim($input->contentText);
        $contentButtonLabel = trim($input->contentButtonLabel);
        $contentButtonUrl = $this->normalizeSlideUrl($input->contentButtonUrl, 'content_button_url');
        if ($contentTitle === '' || mb_strlen($contentTitle) > 120) {
            throw InvalidTenantInput::forField('content_title', 'Укажите заголовок текстового блока, до 120 символов.');
        }
        if (mb_strlen($contentText) > 1500) {
            throw InvalidTenantInput::forField('content_text', 'Текст блока должен быть не длиннее 1500 символов.');
        }
        if (mb_strlen($contentButtonLabel) > 40) {
            throw InvalidTenantInput::forField('content_button_label', 'Текст кнопки должен быть не длиннее 40 символов.');
        }
        if ($contentButtonLabel !== '' && $contentButtonUrl === '') {
            throw InvalidTenantInput::forField('content_button_url', 'Укажите ссылку для кнопки текстового блока.');
        }
        $contentImagePosition = in_array($input->contentImagePosition, ['left', 'right'], true)
            ? $input->contentImagePosition
            : 'left';
        $reviewsTitle = $this->requiredHeading($input->reviewsTitle, 'reviews_title');
        $reviews = [];
        foreach (array_slice($input->reviews, 0, 8) as $reviewIndex => $review) {
            $author = trim((string) ($review['author'] ?? ''));
            $text = trim((string) ($review['text'] ?? ''));
            if ($author === '' && $text === '') {
                continue;
            }
            if ($author === '' || mb_strlen($author) > 80 || $text === '' || mb_strlen($text) > 600) {
                throw InvalidTenantInput::forField('reviews', 'Укажите для каждого отзыва имя автора до 80 символов и текст до 600 символов.');
            }
            $fallbackAvatar = self::REVIEW_AVATARS[$reviewIndex % count(self::REVIEW_AVATARS)];
            $legacyAvatar = trim((string) ($review['avatar'] ?? ''));
            $media = $this->normalizeMediaChoice(
                (string) ($review['media'] ?? ($legacyAvatar === '' ? '' : 'system-review:'.$legacyAvatar)),
                'review',
                $fallbackAvatar,
                $images,
            );
            $avatarShape = in_array(($review['avatar_shape'] ?? null), ['circle', 'rounded', 'square'], true)
                ? (string) $review['avatar_shape']
                : 'circle';
            $reviews[] = [
                'author' => $author,
                'text' => $text,
                'rating' => max(1, min(5, (int) ($review['rating'] ?? 5))),
                'avatar' => $media['legacy_key'],
                'media_source' => $media['source'],
                'avatar_image_id' => $media['image_id'],
                'avatar_url' => $media['image_url'],
                'avatar_shape' => $avatarShape,
            ];
        }
        $faqTitle = $this->requiredHeading($input->faqTitle, 'faq_title');
        $faqs = [];
        foreach (array_slice($input->faqs, 0, 10) as $faq) {
            $question = trim((string) ($faq['question'] ?? ''));
            $answer = trim((string) ($faq['answer'] ?? ''));
            if ($question === '' && $answer === '') {
                continue;
            }
            if ($question === '' || mb_strlen($question) > 180 || $answer === '' || mb_strlen($answer) > 1000) {
                throw InvalidTenantInput::forField('faqs', 'Укажите вопрос до 180 символов и ответ до 1000 символов.');
            }
            $faqs[] = ['question' => $question, 'answer' => $answer];
        }

        $productBlockIds = array_column($productBlocks, 'id');
        $sections = array_map(
            static fn (string $section): string => $section === 'featured' ? 'product:'.$productBlockIds[0] : $section,
            $input->sections,
        );
        $sections = array_values(array_unique(array_filter(
            $sections,
            static fn (string $section): bool => in_array($section, self::SECTIONS, true)
                || (str_starts_with($section, 'product:') && in_array(substr($section, 8), $productBlockIds, true))
                || (str_starts_with($section, 'layout:') && in_array(substr($section, 7), $layoutIds, true)),
        )));
        if ($sections === [] && $homeLayout !== 'free') {
            throw InvalidTenantInput::forField('sections', 'Добавьте хотя бы один блок витрины.');
        }
        if ($homeLayout !== 'free' && ($homeLayout === 'classic' || !in_array('hero', $sections, true))) {
            $sections = array_values(array_filter($sections, static fn (string $section): bool => $section !== 'hero'));
            array_unshift($sections, 'hero');
        }
        $homeH1Count = in_array('hero', $sections, true) ? 1 : 0;
        foreach ($layout['sections'] as $section) {
            if (($section['surface'] ?? 'home') !== 'home' || !in_array('layout:'.$section['id'], $sections, true)) continue;
            foreach ($section['rows'] as $row) foreach ($row['columns'] as $column) foreach ($column['elements'] as $element) {
                if ($element['type'] === 'heading' && $element['level'] === 1) ++$homeH1Count;
            }
        }
        if ($homeH1Count > 1) throw InvalidTenantInput::forField('layout_document', 'На главной странице может быть только один заголовок H1. Скройте баннер или измените уровень заголовка секции.');

        $logo = $this->selectedImage($input->logoImageId, $images, 'logo_image_id');
        $heroImage = $this->selectedImage($input->heroImageId, $images, 'hero_image_id');
        $contentImage = $this->selectedImage($input->contentImageId, $images, 'content_image_id');
        $categoryImages = [];
        foreach ($input->categoryImageIds as $categorySlug => $imageId) {
            $categorySlug = trim((string) $categorySlug);
            $imageId = trim((string) $imageId);
            if ($imageId === '') {
                continue;
            }
            if (!preg_match('/^[a-z0-9][a-z0-9-]{0,119}$/', $categorySlug)) {
                throw InvalidTenantInput::forField('category_image_ids', 'В настройках изображений выбрана недоступная категория.');
            }
            $image = $this->selectedImage($imageId, $images, 'category_image_ids');
            $categoryImages[$categorySlug] = [
                'image_id' => $image?->id,
                'image_url' => $image?->publicUrl,
            ];
        }

        $heroSlides = [];
        if ($input->heroSlides !== []) {
            if (count($input->heroSlides) > 5) {
                throw InvalidTenantInput::forField('hero_slides', 'В баннере может быть не больше пяти слайдов.');
            }
            foreach ($input->heroSlides as $index => $slide) {
                if (!is_array($slide)) throw InvalidTenantInput::forField('hero_slides','Проверьте данные слайда.');
                $previousSlide = $currentAppearance['hero_slides'][$index] ?? [];
                if (!is_array($previousSlide)) $previousSlide=[];
                if (($slide['image_id'] ?? '') === ($previousSlide['image_id'] ?? '') && ($slide['title'] ?? '') === ($previousSlide['title'] ?? '')) {
                    foreach (['mobile_image_id','mobile_layout'] as $field) if (!array_key_exists($field,$slide) && array_key_exists($field,$previousSlide)) $slide[$field]=$previousSlide[$field];
                }
                $heroSlides[] = $this->normalizeSlide($slide, $images, $index);
            }
            $firstSlide = $heroSlides[0];
            $heroTitle = $firstSlide['title'];
            $heroText = $firstSlide['text'];
            $heroEyebrow = $firstSlide['eyebrow'];
            $heroButtonLabel = $firstSlide['button_label'];
            $heroAlignment = $firstSlide['alignment'];
            $heroOverlay = $firstSlide['overlay'];
            $heroImage = $firstSlide['image_id'] === null ? null : $images[$firstSlide['image_id']];
        }
        $heroInterval = in_array($input->heroInterval, [3, 5, 7, 10], true) ? $input->heroInterval : 5;

        $themeSettings = [
            'configured' => true,
            'template' => $template,
            'home_layout' => $homeLayout,
            'hero_presentation' => $heroPresentation,
            'primary_color' => $primaryColor,
            'accent' => $this->legacyAccent($primaryColor),
            'font_family' => $fontFamily,
            'content_width' => $contentWidth,
            'page_background' => $pageBackground,
            'corner_style' => $cornerStyle,
            'section_spacing' => $sectionSpacing,
            'card_style' => $cardStyle,
            'hero_title' => $heroTitle,
            'hero_text' => $heroText,
            'hero_eyebrow' => $heroEyebrow,
            'hero_button_label' => $heroButtonLabel,
            'hero_alignment' => $heroAlignment,
            'hero_overlay' => $heroOverlay,
            'featured_title' => $featuredTitle,
            'featured_columns' => $featuredColumns,
            'featured_show_description' => $input->featuredShowDescription,
            'seo_title' => $seoTitle,
            'seo_description' => $seoDescription,
            'hero_slides' => $heroSlides,
            'hero_autoplay' => $input->heroAutoplay,
            'hero_interval' => $heroInterval,
            'featured_layout' => $featuredLayout,
            'featured_limit' => $featuredLimit,
            'featured_source' => $featuredSource,
            'featured_category_slug' => $featuredCategorySlug,
            'featured_product_ids' => $featuredProductIds,
            'featured_autoplay' => $firstProductBlock['autoplay'],
            'featured_interval' => $featuredInterval,
            'product_blocks' => $productBlocks,
            'category_images' => $categoryImages,
            'benefits_title' => $benefitsTitle,
            'benefits' => $benefits,
            'content_title' => $contentTitle,
            'content_text' => $contentText,
            'content_image_id' => $contentImage?->id,
            'content_image_url' => $contentImage?->publicUrl,
            'content_image_position' => $contentImagePosition,
            'content_button_label' => $contentButtonLabel,
            'content_button_url' => $contentButtonUrl,
            'reviews_title' => $reviewsTitle,
            'reviews' => $reviews,
            'faq_title' => $faqTitle,
            'faqs' => $faqs,
            'sections' => $sections,
            'logo_image_id' => $logo?->id,
            'logo_image_url' => \App\FileStorage\Application\SystemMediaCatalog::brandIcon($logo?->id,'logo',$primaryColor) ?? $logo?->publicUrl,
            'show_store_name_with_logo' => $input->showStoreNameWithLogo,
            'hero_image_id' => $heroImage?->id,
            'hero_image_url' => $heroImage?->publicUrl,
        ];
        if (isset($current->themeSettings['starter_product_ids'])) $themeSettings['starter_product_ids'] = $current->themeSettings['starter_product_ids'];
        foreach (['starter_product_keys','starter_hidden_ids','indexing'] as $key) if (isset($current->themeSettings[$key])) $themeSettings[$key]=$current->themeSettings[$key];
        if (isset($current->themeSettings['launch_setup'])) $themeSettings['launch_setup'] = $current->themeSettings['launch_setup'];

        if ($input->stylePreset !== null) {
            if (!isset(\App\Tenant\Application\Service\StoreStylePresets::all()[$input->stylePreset])) throw InvalidTenantInput::forField('style_preset', 'Выберите готовое оформление.');
            $themeSettings['style_preset'] = $input->stylePreset;
        }

        if ($input->layoutDocument !== null || array_key_exists('layout_document', $currentAppearance)) {
            $themeSettings['layout_document'] = $layout;
        }
        if ($input->designTokens !== null || array_key_exists('design_tokens', $currentAppearance)) $themeSettings['design_tokens'] = $designTokens;
        if ($input->designStyle !== null || array_key_exists('design_style', $currentAppearance)) $themeSettings['design_style'] = $designStyle;
        $themeSettings['color_scheme'] = StoreDesignTokens::colorScheme($designTokens['page_color'] ?? '#ffffff');
        $themeSettings['button_text_color'] = StoreDesignTokens::buttonTextColor($primaryColor);
        if ($input->chrome !== null || array_key_exists('chrome', $currentAppearance)) {
            $themeSettings['chrome'] = (new \App\Tenant\Application\Service\StoreChromeNormalizer())->normalize(
                $input->chrome ?? $currentAppearance['chrome'],
                array_map(static fn ($category): string => $category->slug, $this->categories?->listByStore($current->storeId) ?? []),
                array_column(array_filter($this->merchantPages?->listForOwner($email, $current->storeId) ?? [], static fn (array $page): bool => $page['published_title'] !== null), 'slug'),
                is_array($currentAppearance['chrome'] ?? null) ? $currentAppearance['chrome'] : [],
            );
        }
        if ($footerChanged) {
            $themeSettings['chrome']['footer'] ??= \App\Tenant\Application\Service\StoreChromeNormalizer::FOOTER;
            $themeSettings['chrome']['footer']['layout'] = 'sections';
        }
        if ($input->commerceTemplates !== null || array_key_exists('commerce_templates', $currentAppearance)) {
            $themeSettings['commerce_templates'] = (new \App\Tenant\Application\Service\CommerceTemplateSettings())->normalize($input->commerceTemplates ?? $currentAppearance['commerce_templates'],$currentAppearance['commerce_templates'] ?? []);
        }
        if ($input->collectionLayouts !== null || array_key_exists('collection_layouts', $currentAppearance)) {
            $themeSettings['collection_layouts'] = (new \App\Tenant\Application\Service\CollectionLayoutSettings())->normalize($input->collectionLayouts ?? $currentAppearance['collection_layouts']);
        }

        if ($input->storefrontTools !== null || isset($currentAppearance['storefront_tools'])) {
            $tools = $input->storefrontTools ?? $currentAppearance['storefront_tools'];
            $icon = $tools['icon_set'] ?? 'cart';
            if (!in_array($icon, ['cart', 'bag'], true)) throw InvalidTenantInput::forField('storefront_tools', 'Выберите набор иконок.');
            $placeholderId = $tools['placeholder_image_id'] ?? '';
            if (!is_string($placeholderId) || strlen($placeholderId) > 160) throw InvalidTenantInput::forField('placeholder_image_id', 'Выберите изображение своего магазина.');
            $placeholder = $this->selectedImage(trim($placeholderId) ?: null, $images, 'placeholder_image_id');
            $themeSettings['storefront_tools'] = ['icon_set' => $icon, 'placeholder_image_id' => $placeholder?->id, 'placeholder_url' => $placeholder?->publicUrl];
            $hideBranding = $tools['hide_platform_branding'] ?? $currentAppearance['storefront_tools']['hide_platform_branding'] ?? null;
            if ($hideBranding !== null) {
                if (!in_array($hideBranding, [true, false, '0', '1'], true)) {
                    throw InvalidTenantInput::forField('storefront_tools', 'Проверьте настройку ссылки на ShopsBox.');
                }
                $themeSettings['storefront_tools']['hide_platform_branding'] = in_array($hideBranding, [true, '1'], true);
            }
            $analytics = $tools['analytics'] ?? $currentAppearance['storefront_tools']['analytics'] ?? null;
            if ($analytics !== null) {
                try { $themeSettings['storefront_tools']['analytics'] = \App\Tenant\Application\Service\StoreAnalyticsSettings::normalize($analytics); }
                catch (\DomainException $error) { throw InvalidTenantInput::forField('storefront_tools', $error->getMessage()); }
            }
            $progress=$tools['delivery_progress'] ?? $currentAppearance['storefront_tools']['delivery_progress'] ?? null;
            if($progress!==null) {
                if(!in_array($progress,[true,false,'0','1'],true)) throw InvalidTenantInput::forField('storefront_tools','Проверьте настройку индикатора доставки.');
                $themeSettings['storefront_tools']['delivery_progress']=in_array($progress,[true,'1'],true);
            }
            $feedback=$tools['feedback'] ?? $currentAppearance['storefront_tools']['feedback'] ?? null;
            if ($feedback!==null) {
                if (!is_array($feedback)) throw InvalidTenantInput::forField('storefront_tools', 'Проверьте настройки виджета связи.');
                try { $themeSettings['storefront_tools']['feedback']=\App\Commerce\Leads\ContactWidgetSettings::normalize($feedback); }
                catch (\DomainException $error) { throw InvalidTenantInput::forField('storefront_tools',$error->getMessage()); }
            }
        }
        return new AppearancePreviewView($current, $themeSettings);
    }

    public function preview(UpdateStoreAppearanceInput $input): AppearancePreviewView
    {
        return $this->prepare($input, preview: true);
    }

    public function execute(UpdateStoreAppearanceInput $input): StoreSettingsView
    {
        $preview = $this->prepare($input);
        $current = $preview->settings;
        $themeSettings = $preview->theme;
        $email = strtolower(trim($input->ownerEmail));

        if ($this->revisions !== null) {
            if ($input->appearanceVersion === null) throw InvalidTenantInput::forField('appearance_version', 'Обновите редактор перед сохранением оформления.');
            $this->revisions->save($current->storeId, $current->tenantId, $input->appearanceVersion, $themeSettings, $input->action);
            return $this->storeRepository->findSettingsByOwnerEmail($email) ?? throw new StoreSettingsAccessDenied('Настройки магазина недоступны.');
        }

        if ($input->action === 'draft') {
            $publishedTheme = $current->themeSettings;
            unset($publishedTheme['appearance_draft']);
            $publishedTheme['appearance_draft'] = $themeSettings;
            $themeSettings = $publishedTheme;
        }

        $view = $this->storeRepository->updateSettingsForOwnerEmail(
            $email,
            $current->name,
            $current->publicDescription,
            $current->contactEmail,
            $current->contactPhone,
            $current->contactCity,
            $current->contactAddress,
            $current->sellerLegalName,
            $current->sellerInn,
            $current->sellerLegalText,
            $current->deliveryText,
            $current->paymentText,
            $current->defaultCurrency,
            $current->timezone,
            $themeSettings,
        );

        if (!$view instanceof StoreSettingsView) {
            throw new StoreSettingsAccessDenied('Настройки магазина недоступны для этой учётной записи.');
        }

        $this->entityFlusher->flush();

        return $view;
    }

    private function legacyAccent(string $color): string
    {
        return match ($color) {
            '#16876b' => 'green',
            '#ff5a3c' => 'coral',
            default => 'blue',
        };
    }

    /**
     * @param list<array<string, mixed>> $blocks
     *
     * @return list<array<string, mixed>>
     */
    private function normalizeProductBlocks(array $blocks): array
    {
        if (count($blocks) > 6) {
            throw InvalidTenantInput::forField('product_blocks', 'На главной может быть не больше шести товарных подборок.');
        }

        $normalized = [];
        $usedIds = [];
        foreach ($blocks as $index => $block) {
            $id = strtolower(trim((string) ($block['id'] ?? '')));
            if (!preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $id) || isset($usedIds[$id])) {
                $id = 'products-'.($index + 1);
            }
            while (isset($usedIds[$id])) {
                $id = 'products-'.($index + 1).'-'.count($usedIds);
            }
            $usedIds[$id] = true;

            $title = trim((string) ($block['title'] ?? ''));
            if ($title === '' || mb_strlen($title) > 80) {
                throw InvalidTenantInput::forField('product_blocks', 'Укажите заголовок каждой товарной подборки, до 80 символов.');
            }
            $source = in_array(($block['source'] ?? null), ['latest', 'popular', 'category', 'manual'], true)
                ? (string) $block['source']
                : 'latest';
            $categorySlug = mb_substr(trim((string) ($block['category_slug'] ?? '')), 0, 120);
            $productIds = array_values(array_unique(array_slice(array_filter(
                array_map(static fn (mixed $productId): string => trim((string) $productId), (array) ($block['product_ids'] ?? [])),
                static fn (string $productId): bool => preg_match('/^[0-9a-f-]{20,40}$/i', $productId) === 1,
            ), 0, 20)));
            if ($source === 'category' && $categorySlug === '') {
                throw InvalidTenantInput::forField('product_blocks', 'Выберите категорию для каждой подборки по категории.');
            }
            if ($source === 'manual' && $productIds === []) {
                throw InvalidTenantInput::forField('product_blocks', 'Выберите хотя бы один товар в каждой ручной подборке.');
            }

            $normalized[] = [
                'id' => $id,
                'title' => $title,
                'columns' => in_array((int) ($block['columns'] ?? 4), [2, 3, 4, 5], true) ? (int) ($block['columns'] ?? 4) : 4,
                'mobile_columns' => in_array((int) ($block['mobile_columns'] ?? 1), [1, 2, 3, 4], true) ? (int) ($block['mobile_columns'] ?? 1) : 1,
                'show_description' => filter_var($block['show_description'] ?? false, FILTER_VALIDATE_BOOL),
                'layout' => in_array(($block['layout'] ?? null), ['grid', 'carousel'], true) ? (string) $block['layout'] : 'carousel',
                'limit' => max(4, min(12, (int) ($block['limit'] ?? 6))),
                'source' => $source,
                'category_slug' => $categorySlug,
                'product_ids' => $productIds,
                'autoplay' => filter_var($block['autoplay'] ?? false, FILTER_VALIDATE_BOOL),
                'interval' => in_array((int) ($block['interval'] ?? 5), [3, 5, 7, 10], true) ? (int) ($block['interval'] ?? 5) : 5,
            ];
        }

        if ($normalized === []) {
            throw InvalidTenantInput::forField('product_blocks', 'Добавьте хотя бы одну товарную подборку.');
        }

        return $normalized;
    }

    /**
     * @param array<string, StoreMediaFileView> $images
     */
    private function selectedImage(?string $imageId, array $images, string $field): ?StoreMediaFileView
    {
        if ($imageId === null) {
            return null;
        }
        if (!isset($images[$imageId])) {
            throw InvalidTenantInput::forField($field, 'Выберите изображение из медиатеки своего магазина.');
        }

        return $images[$imageId];
    }

    /**
     * @param array<string, StoreMediaFileView> $images
     *
     * @return array{source: string, image_id: ?string, image_url: string, legacy_key: string}
     */
    private function normalizeMediaChoice(string $choice, string $kind, string $fallbackKey, array $images): array
    {
        $choice = trim($choice);
        if (str_starts_with($choice, 'media:')) {
            $image = $this->selectedImage(substr($choice, 6) ?: null, $images, $kind === 'benefit' ? 'benefits' : 'reviews');

            return [
                'source' => 'media:'.$image->id,
                'image_id' => $image->id,
                'image_url' => $image->publicUrl,
                'legacy_key' => $fallbackKey,
            ];
        }

        $prefix = $kind === 'benefit' ? 'system-benefit:' : 'system-review:';
        $allowed = $kind === 'benefit' ? self::BENEFIT_ICONS : self::REVIEW_AVATARS;
        $key = str_starts_with($choice, $prefix) ? substr($choice, strlen($prefix)) : '';
        if (!in_array($key, $allowed, true)) {
            $key = $fallbackKey;
        }
        $folder = $kind === 'benefit' ? 'benefits' : 'people';
        $extension = $kind === 'benefit' ? 'svg' : 'jpg';

        return [
            'source' => $prefix.$key,
            'image_id' => null,
            'image_url' => sprintf('/assets/system-media/%s/%s.%s', $folder, $key, $extension),
            'legacy_key' => $key,
        ];
    }

    /**
     * @param array<string, mixed> $slide
     * @param array<string, StoreMediaFileView> $images
     *
     * @return array<string, mixed>
     */
    private function normalizeSlide(array $slide, array $images, int $index): array
    {
        $number = $index + 1;
        $title = trim((string) ($slide['title'] ?? ''));
        $eyebrow = trim((string) ($slide['eyebrow'] ?? ''));
        $text = trim((string) ($slide['text'] ?? ''));
        $buttonLabel = trim((string) ($slide['button_label'] ?? ''));
        $buttonUrl = $this->normalizeSlideUrl((string) ($slide['button_url'] ?? ''), 'hero_slides');
        $secondaryLabel = trim((string) ($slide['secondary_label'] ?? ''));
        $secondaryUrl = $this->normalizeSlideUrl((string) ($slide['secondary_url'] ?? ''), 'hero_slides');
        if ($title === '' || mb_strlen($title) > 120) {
            throw InvalidTenantInput::forField('hero_slides', sprintf('Укажите заголовок слайда %d, до 120 символов.', $number));
        }
        if (mb_strlen($eyebrow) > 60 || mb_strlen($text) > 5000) {
            throw InvalidTenantInput::forField('hero_slides', sprintf('Слишком длинный текст слайда %d.', $number));
        }
        if (mb_strlen($buttonLabel) > 40 || mb_strlen($secondaryLabel) > 40) {
            throw InvalidTenantInput::forField('hero_slides', sprintf('Слишком длинный текст кнопки слайда %d.', $number));
        }
        if ($secondaryLabel !== '' && $secondaryUrl === '') {
            throw InvalidTenantInput::forField('hero_slides', sprintf('Укажите ссылку для второй кнопки слайда %d.', $number));
        }

        $imageId = trim((string) ($slide['image_id'] ?? '')) ?: null;
        $image = $this->selectedImage($imageId, $images, 'hero_slides');
        if (isset($slide['mobile_image_id']) && !is_string($slide['mobile_image_id'])) throw InvalidTenantInput::forField('hero_slides','Выберите мобильное изображение.');
        $mobileImage = $this->selectedImage(trim($slide['mobile_image_id'] ?? '') ?: null, $images, 'hero_slides');
        $mobileLayout = $slide['mobile_layout'] ?? 'background';
        if (!in_array($mobileLayout,['background','below'],true)) throw InvalidTenantInput::forField('hero_slides','Проверьте вид баннера на узком экране.');
        $alignment = in_array(($slide['alignment'] ?? null), ['left', 'center', 'right'], true)
            ? (string) $slide['alignment']
            : 'left';
        $verticalAlignment = in_array(($slide['vertical_alignment'] ?? null), ['top', 'center', 'bottom'], true)
            ? (string) $slide['vertical_alignment']
            : 'center';
        $contentWidth = in_array(($slide['content_width'] ?? null), ['narrow', 'medium', 'wide'], true)
            ? (string) $slide['content_width']
            : 'medium';
        $imagePosition = in_array(($slide['image_position'] ?? null), ['left', 'center', 'right'], true)
            ? (string) $slide['image_position']
            : 'center';
        $height = in_array(($slide['height'] ?? null), ['compact', 'regular', 'tall'], true)
            ? (string) $slide['height']
            : 'regular';
        $textTone = in_array(($slide['text_tone'] ?? null), ['auto', 'light', 'dark'], true)
            ? (string) $slide['text_tone']
            : 'auto';
        $buttonStyle = in_array(($slide['button_style'] ?? null), ['accent', 'light', 'outline'], true)
            ? (string) $slide['button_style']
            : 'accent';
        $contentOrder = in_array(($slide['content_order'] ?? null), ['text-first', 'buttons-first'], true)
            ? (string) $slide['content_order']
            : 'text-first';

        return [
            'eyebrow' => $eyebrow,
            'title' => $title,
            'text' => $text,
            'button_label' => $buttonLabel,
            'button_url' => $buttonUrl,
            'secondary_label' => $secondaryLabel,
            'secondary_url' => $secondaryUrl,
            'alignment' => $alignment,
            'vertical_alignment' => $verticalAlignment,
            'content_width' => $contentWidth,
            'image_position' => $imagePosition,
            'height' => $height,
            'text_tone' => $textTone,
            'button_style' => $buttonStyle,
            'content_order' => $contentOrder,
            'overlay' => max(0, min(90, (int) ($slide['overlay'] ?? 60))),
            'image_id' => $image?->id,
            'image_url' => $image?->publicUrl,
            'mobile_image_id' => $mobileImage?->id,
            'mobile_image_url' => $mobileImage?->publicUrl,
            'mobile_layout' => $mobileLayout,
        ];
    }

    private function normalizeSlideUrl(string $url, string $field): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (!preg_match('~^(?:https?://|/[^/]|\#)~i', $url)) {
            throw InvalidTenantInput::forField($field, 'Ссылка должна начинаться с https://, http://, / или #.');
        }

        return mb_substr($url, 0, 500);
    }

    private function requiredHeading(string $heading, string $field): string
    {
        $heading = trim($heading);
        if ($heading === '' || mb_strlen($heading) > 80) {
            throw InvalidTenantInput::forField($field, 'Укажите заголовок блока, до 80 символов.');
        }

        return $heading;
    }
}
