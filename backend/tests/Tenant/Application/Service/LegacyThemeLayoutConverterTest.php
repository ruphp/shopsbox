<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use App\Tenant\Application\Service\LegacyThemeLayoutConverter;
use App\Tenant\Application\Service\StorefrontKitBlueprint;
use App\Tenant\Application\Service\StorefrontKitCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LegacyThemeLayoutConverterTest extends TestCase
{
    public function testLegacyFooterWithNavigationProducesValidUniqueElementIds(): void
    {
        $theme = ['chrome' => ['footer' => ['links' => [['type' => 'home', 'target' => '', 'label' => 'Главная']]]]];
        $projected = (new LegacyThemeLayoutConverter())->withFooter($theme, [], 'Магазин', 'shop.example.test');
        $normalized = (new LayoutDocumentNormalizer())->normalize($projected['layout_document'], [], []);
        $elements = array_merge(...array_column($normalized['sections'][0]['rows'][0]['columns'], 'elements'));
        self::assertSame(['text', 'text', 'footer_menu'], array_column($elements, 'type'));
        self::assertSame('legacy-footer-menu', $elements[2]['id']);
        self::assertSame($theme['chrome'], $projected['chrome']);
        $staleForm = $projected['layout_document'];
        $staleForm['sections'][0]['rows'][0]['columns'][1]['elements'][0]['id'] = 'legacy-footer-footer_menu';
        self::assertSame($normalized, (new LayoutDocumentNormalizer())->normalize($staleForm, [], []));
    }

    public function testMerchantContentRoundTripsWithoutChangingSourceOrBusinessData(): void
    {
        $theme = $this->theme();
        $source = $theme;
        $converter = new LegacyThemeLayoutConverter();
        $result = $converter->convert($theme, $this->images());
        self::assertSame($source, $theme);
        foreach (array_diff(array_keys($source), ['home_layout', 'sections', 'layout_document', 'category_images']) as $key) self::assertSame($source[$key], $result[$key], $key);
        self::assertSame('free', $result['home_layout']);
        self::assertCount(count($theme['sections']), $result['sections']);
        foreach ($result['sections'] as $key) self::assertStringStartsWith('layout:', $key);
        self::assertSame($result, $converter->convert($result, $this->images()));
        self::assertSame($result['layout_document'], (new LayoutDocumentNormalizer())->normalize($result['layout_document'], $this->images(), ['merchant-picks'], allowH1: true));

        $elements = $this->elements($result);
        $texts = array_column($elements, 'text');
        foreach (['Заголовок владельца', '<p>Наш <strong>собственный</strong> текст<br>без потери HTML</p>', 'Второе предложение', '<p>Второй <em>текст</em></p>', 'Свой рассказ', "Первая строка\nВторая строка", 'Доставка владельца', 'Привезем завтра', 'Автор владельца', 'Отзыв владельца', 'Оценка: 4 из 5', 'Вопрос владельца?', 'Ответ владельца'] as $text) self::assertContains($text, $texts);
        $hero = $result['layout_document']['sections'][0];
        self::assertSame(1, $hero['rows'][0]['columns'][0]['elements'][1]['level']);
        self::assertSame('html', $hero['rows'][0]['columns'][0]['elements'][2]['format']);
        self::assertSame('background', $theme['hero_slides'][0]['mobile_layout']);
        self::assertCount(2, $hero['rows']);
        self::assertNotContains('html', array_column($elements, 'type'));
        self::assertContains(['label' => 'Открыть коллекцию', 'url' => '/collection'], array_map(static fn (array $element): array => ['label' => $element['label'] ?? '', 'url' => $element['url'] ?? ''], $elements));
        $contacts = array_values(array_filter($elements, static fn (array $element): bool => $element['type'] === 'contacts'));
        self::assertCount(1, $contacts);
        self::assertSame('', $contacts[0]['title']);
        foreach (['show_phone', 'show_email', 'show_address'] as $key) self::assertTrue($contacts[0][$key]);
        self::assertArrayNotHasKey('phone', $contacts[0]);
        self::assertSame('merchant-picks', array_values(array_filter($elements, static fn (array $element): bool => $element['type'] === 'products'))[0]['block_id']);
    }

    public function testCustomNodesSourcePresetAndAllSurfaceReferencesKeepIdsAndOrder(): void
    {
        $theme = $this->theme();
        $native = $this->nativeSection('legacy-hero');
        $native['source_preset'] = ['id' => 'cta', 'version' => 1];
        $catalog = $this->nativeSection('merchant-catalog');
        $catalog += ['surface' => 'catalog', 'placement' => 'before', 'visibility' => 'all'];
        $inactive = $this->nativeSection('merchant-inactive');
        $theme['layout_document'] = (new LayoutDocumentNormalizer())->normalize(['version' => 1, 'sections' => [$native, $catalog, $inactive]], [], ['merchant-picks']);
        $theme['sections'] = ['layout:legacy-hero', 'hero', 'layout:merchant-catalog', 'content'];
        $result = (new LegacyThemeLayoutConverter())->convert($theme, $this->images());
        self::assertSame(['layout:legacy-hero', 'layout:legacy-hero-2', 'layout:merchant-catalog', 'layout:legacy-content'], $result['sections']);
        self::assertSame($theme['layout_document']['sections'], array_slice($result['layout_document']['sections'], 0, 3));
        $ids = [];
        $walk = static function (array $nodes) use (&$walk, &$ids): void {
            foreach ($nodes as $node) {
                $ids[] = $node['id'];
                foreach (['rows', 'columns', 'elements'] as $key) if (isset($node[$key])) $walk($node[$key]);
            }
        };
        $walk($result['layout_document']['sections']);
        self::assertCount(count(array_unique($ids)), $ids);
        self::assertSame($result, (new LegacyThemeLayoutConverter())->convert($theme, $this->images()));
    }

    public function testMediaUsesAuthorizedIdsAndCanonicalUrlsNotLegacyUrlClaims(): void
    {
        $theme = $this->theme();
        $theme['hero_slides'][0]['image_url'] = 'https://foreign.invalid/forged.jpg';
        $theme['hero_slides'][0]['mobile_image_id'] = 'merchant-mobile';
        $theme['hero_slides'][0]['mobile_image_url'] = 'javascript:forged';
        $theme['hero_slides'][1]['mobile_image_id'] = 'merchant-mobile';
        $theme['hero_slides'][1]['mobile_image_url'] = 'https://foreign.invalid/mobile';
        $theme['benefits'][0]['image_id'] = 'merchant-photo';
        $theme['benefits'][0]['image_url'] = 'https://foreign.invalid/benefit';
        $theme['category_images']['my-category']['image_url'] = 'https://foreign.invalid/category';
        $result = (new LegacyThemeLayoutConverter())->convert($theme, $this->images());
        $hero = $result['layout_document']['sections'][0];
        self::assertSame('/media/merchant-photo.jpg', $hero['background_image_url']);
        self::assertSame('/media/merchant-mobile.jpg', $hero['mobile_background_image_url']);
        self::assertSame('/media/merchant-photo.jpg', $result['category_images']['my-category']['image_url']);
        $images = array_values(array_filter($this->elements($result), static fn (array $element): bool => $element['type'] === 'image'));
        self::assertContains('/media/merchant-photo.jpg', array_column($images, 'image_url'));
        self::assertContains('/media/merchant-mobile.jpg', array_column($images, 'mobile_image_url'));
        $secondaryMedia = $hero['rows'][1]['columns'][1]['elements'];
        self::assertCount(1, $secondaryMedia);
        self::assertSame('image', $secondaryMedia[0]['type']);
        self::assertSame('/assets/system-media/banners/rose.jpg', $secondaryMedia[0]['image_url']);
        self::assertArrayNotHasKey('responsive', $secondaryMedia[0]);
        self::assertContains('/assets/system-media/people/person-4.jpg', array_column($images, 'image_url'));
        self::assertStringNotContainsString('foreign.invalid', json_encode($result['layout_document'], JSON_THROW_ON_ERROR));
        self::assertSame('https://foreign.invalid/forged.jpg', $result['hero_slides'][0]['image_url'], 'Inactive legacy source stays available for recovery, not rendering.');
    }

    public function testSystemMediaAndLegacyHeroFallbackDoNotRequireUploads(): void
    {
        $theme = ['sections' => ['hero', 'featured'], 'hero_title' => 'Старый заголовок', 'hero_text' => '<p>Старый текст</p>', 'hero_image_id' => 'system-banner:sage', 'hero_image_url' => '/untrusted.jpg', 'hero_button_label' => 'Каталог', 'featured_title' => 'Старая подборка'];
        $result = (new LegacyThemeLayoutConverter())->convert($theme, []);
        self::assertSame('/assets/system-media/banners/sage.jpg', $result['layout_document']['sections'][0]['background_image_url']);
        self::assertContains('Старый заголовок', array_column($this->elements($result), 'text'));
        self::assertContains('featured', array_column($this->elements($result), 'block_id'));
        self::assertArrayNotHasKey('product_blocks', $result, 'The storefront already provides its legacy featured fallback.');
    }

    public function testOnlyBenefitImagesAndReviewAvatarsReceiveCompactNativeWidths(): void
    {
        foreach ([false, true] as $uploaded) {
            $theme = $this->theme();
            if ($uploaded) {
                $theme['benefits'][0]['image_id'] = 'merchant-photo';
                $theme['reviews'][0]['avatar_image_id'] = 'merchant-mobile';
            }
            $converter = new LegacyThemeLayoutConverter();
            $result = $converter->convert($theme, $this->images());
            $widths = ['legacy-benefits' => 48, 'legacy-reviews' => 64];
            $compact = $other = 0;
            foreach ($result['layout_document']['sections'] as $section) {
                foreach ($section['rows'] as $row) foreach ($row['columns'] as $column) foreach ($column['elements'] as $element) {
                    if ($element['type'] !== 'image') continue;
                    if (isset($widths[$section['id']])) {
                        ++$compact;
                        self::assertSame($widths[$section['id']], $element['max_width']);
                    } else {
                        ++$other;
                        self::assertArrayNotHasKey('max_width', $element, 'Hero/content media keep their existing native sizing.');
                    }
                }
            }
            self::assertSame(2, $compact);
            self::assertSame(2, $other);
            self::assertSame($theme['benefits'], $result['benefits']);
            self::assertSame($theme['reviews'], $result['reviews']);
            self::assertSame($result, $converter->convert($result, $this->images()));
        }
    }

    public function testFullLegacyHeroHtmlLimitIsPreservedExactly(): void
    {
        $theme = $this->theme();
        $theme['sections'] = ['hero'];
        $html = '<p>'.str_repeat('я', 4993).'</p>';
        self::assertSame(5000, mb_strlen($html));
        $theme['hero_slides'] = [['title' => 'Длинное описание', 'text' => $html]];
        $result = (new LegacyThemeLayoutConverter())->convert($theme, []);
        self::assertSame($html, $result['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][1]['text']);
        self::assertSame('html', $result['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][1]['format']);
        self::assertSame($theme['hero_slides'], $result['hero_slides']);
    }

    public function testHeroFallbackMatchesDisplayedLegacyDefaultsWithoutInjectingSourceFields(): void
    {
        $converter = new LegacyThemeLayoutConverter();
        foreach ([[], ['hero_title' => '', 'hero_text' => '', 'hero_button_label' => '', 'hero_alignment' => '', 'hero_slides' => []], ['hero_title' => null, 'hero_text' => null, 'hero_slides' => null]] as $fields) {
            $theme = ['sections' => ['hero']] + $fields;
            $source = $theme;
            $result = $converter->convert($theme, [], 'Название магазина');
            $section = $result['layout_document']['sections'][0];
            $elements = $section['rows'][0]['columns'][0]['elements'];
            self::assertSame('Название магазина', $elements[0]['text']);
            self::assertSame(1, $elements[0]['level']);
            self::assertSame('Витрина магазина открыта. Ниже первые опубликованные товары.', $elements[1]['text']);
            self::assertSame('html', $elements[1]['format']);
            self::assertSame('Смотреть товары', $elements[2]['label']);
            self::assertSame('', $elements[2]['url']);
            self::assertSame(60, $section['background_overlay']);
            self::assertSame('left', $elements[0]['align']);
            self::assertSame($source, $theme);
            foreach (['hero_title', 'hero_text', 'hero_slides', 'hero_button_label'] as $key) {
                if (array_key_exists($key, $source)) self::assertSame($source[$key], $result[$key]);
                else self::assertArrayNotHasKey($key, $result);
            }
            self::assertSame($result, $converter->convert($result, [], 'Другое имя не должно менять native'));
        }
    }

    public function testHeroUsesH2WhenAnExistingActiveHomeH1IsPreservedRegardlessOfOrder(): void
    {
        $native = $this->nativeSection('merchant-heading');
        $native['rows'][0]['columns'][0]['elements'] = [['id' => 'merchant-h1', 'type' => 'heading', 'level' => 1, 'text' => 'Existing H1']];
        $native = (new LayoutDocumentNormalizer())->normalize(['version' => 1, 'sections' => [$native]], [], [], allowH1: true)['sections'][0];
        foreach ([['hero', 'layout:merchant-heading'], ['layout:merchant-heading', 'hero'], ['hero']] as $active) {
            $theme = ['sections' => $active, 'hero_title' => 'Legacy heading', 'layout_document' => ['version' => 1, 'sections' => [$native]]];
            $converter = new LegacyThemeLayoutConverter();
            $result = $converter->convert($theme, []);
            self::assertSame($native, $result['layout_document']['sections'][0]);
            $heroHeading = $result['layout_document']['sections'][1]['rows'][0]['columns'][0]['elements'][0];
            self::assertSame(in_array('layout:merchant-heading', $active, true) ? 2 : 1, $heroHeading['level']);
            self::assertSame($result, $converter->convert($result, []));
            $this->assertPreviewAcceptsCandidate($theme, $result);
        }
    }

    public function testSecondarySlideWithOnlyMobilePhotoUsesOneAuthorizedImageOnBothViewports(): void
    {
        $theme = $this->theme();
        $theme['sections'] = ['hero'];
        unset($theme['hero_slides'][1]['image_id'], $theme['hero_slides'][1]['image_url']);
        $theme['hero_slides'][1]['mobile_image_id'] = 'merchant-mobile';
        $result = (new LegacyThemeLayoutConverter())->convert($theme, $this->images());
        $media = $result['layout_document']['sections'][0]['rows'][1]['columns'][1]['elements'];
        self::assertCount(1, $media);
        self::assertSame('merchant-mobile', $media[0]['image_id']);
        self::assertSame('/media/merchant-mobile.jpg', $media[0]['image_url']);
        self::assertSame('merchant-mobile', $media[0]['mobile_image_id']);
        self::assertSame('/media/merchant-mobile.jpg', $media[0]['mobile_image_url']);
        self::assertArrayNotHasKey('responsive', $media[0]);
        self::assertSame($theme['hero_slides'], $result['hero_slides']);
        self::assertSame($result, (new LegacyThemeLayoutConverter())->convert($result, $this->images()));
    }

    #[DataProvider('productColumnCounts')]
    public function testProductColumnsArePreservedForExplicitBlocksAndFeaturedFallback(int $columns): void
    {
        foreach (['explicit', 'featured'] as $mode) {
            $theme = $this->theme();
            $theme['sections'] = [$mode === 'explicit' ? 'product:merchant-picks' : 'featured'];
            if ($mode === 'explicit') {
                $theme['product_blocks'][0]['columns'] = $columns;
            } else {
                unset($theme['product_blocks']);
                $theme['featured_columns'] = $columns;
            }
            $converter = new LegacyThemeLayoutConverter();
            $result = $converter->convert($theme, []);
            $products = array_values(array_filter($this->elements($result), static fn (array $element): bool => $element['type'] === 'products'));
            self::assertCount(1, $products);
            self::assertSame(['products'], array_column($this->elements($result), 'type'), 'The products renderer already includes the collection title.');
            self::assertSame($columns, $products[0]['columns']);
            self::assertSame($result, $converter->convert($result, []));
            if ($mode === 'explicit') self::assertSame($theme['product_blocks'], $result['product_blocks']);
            else self::assertSame($columns, $result['featured_columns']);
        }
    }

    public static function productColumnCounts(): iterable
    {
        foreach (range(1, 5) as $columns) yield (string) $columns => [$columns];
    }

    public function testEmptyAndNativeOnlyThemesAreIdempotentAfterCanonicalNormalization(): void
    {
        $converter = new LegacyThemeLayoutConverter();
        $section = $this->nativeSection('merchant-native');
        foreach ([['sections' => []], ['sections' => ['layout:merchant-native'], 'layout_document' => ['version' => 1, 'sections' => [$section]]]] as $theme) {
            $result = $converter->convert($theme, []);
            self::assertSame($theme['sections'], $result['sections']);
            self::assertSame($result, $converter->convert($result, []));
            if ($theme['sections'] !== []) self::assertSame('Existing native content', $result['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][0]['text']);
        }
    }

    public function testExistingActiveNativeCategoriesAlsoResolveOnlyAuthorizedImages(): void
    {
        $theme = $this->theme();
        $section = $this->nativeSection('merchant-categories');
        $section['rows'][0]['columns'][0]['elements'] = [['id' => 'merchant-categories-element', 'type' => 'categories']];
        $theme['sections'] = ['layout:merchant-categories'];
        $theme['layout_document'] = ['version' => 1, 'sections' => [$section]];
        $theme['category_images']['my-category']['image_url'] = 'https://forged.invalid/category.jpg';
        $result = (new LegacyThemeLayoutConverter())->convert($theme, $this->images());
        self::assertSame('/media/merchant-photo.jpg', $result['category_images']['my-category']['image_url']);
    }

    public function testOnlyActiveLegacyBlocksAreConvertedAndEmptyUnrenderedCollectionsAreSkipped(): void
    {
        $theme = $this->theme();
        $theme['sections'] = ['contacts', 'faq', 'reviews', 'benefits'];
        $theme['faqs'] = $theme['reviews'] = $theme['benefits'] = [];
        $theme['hero_slides'][0]['image_id'] = 'not-authorized-but-inactive';
        $theme['unknown_inactive_setting'] = ['recover' => true];
        $result = (new LegacyThemeLayoutConverter())->convert($theme, []);
        self::assertSame(['layout:legacy-contacts'], $result['sections']);
        self::assertCount(1, $result['layout_document']['sections']);
        self::assertSame($theme['hero_slides'], $result['hero_slides']);
        self::assertSame(['recover' => true], $result['unknown_inactive_setting']);
    }

    #[DataProvider('slideCounts')]
    public function testActualSlideCountIsPreservedWithoutForcedThreeBanners(int $count): void
    {
        $theme = $this->theme();
        $theme['sections'] = ['hero'];
        $theme['hero_slides'] = array_fill(0, $count, $theme['hero_slides'][0]);
        $result = (new LegacyThemeLayoutConverter())->convert($theme, $this->images());
        self::assertCount($count, $result['layout_document']['sections'][0]['rows']);
        self::assertSame($theme['hero_slides'], $result['hero_slides']);
    }

    public static function slideCounts(): iterable
    {
        foreach (range(1, 5) as $count) yield (string) $count => [$count];
    }

    #[DataProvider('invalidThemes')]
    public function testUnsupportedAndOverLimitDataFailsAtomically(array $changes): void
    {
        $theme = array_replace($this->theme(), $changes);
        $source = $theme;
        try {
            (new LegacyThemeLayoutConverter())->convert($theme, $this->images());
            self::fail('Expected an explicit conversion refusal.');
        } catch (\DomainException $error) {
            self::assertNotSame('', $error->getMessage());
            self::assertSame($source, $theme);
        }
    }

    public static function invalidThemes(): iterable
    {
        yield 'unknown active block' => [['sections' => ['unknown-widget']]];
        yield 'missing native section' => [['sections' => ['layout:missing']]];
        yield 'duplicate active section' => [['sections' => ['hero', 'hero']]];
        yield 'missing product selection' => [['sections' => ['product:missing']]];
        foreach ([0, 6, '4', 4.5, true] as $columns) {
            yield 'invalid product columns '.json_encode($columns) => [['sections' => ['featured'], 'product_blocks' => [], 'featured_columns' => $columns]];
        }
        yield 'foreign photo' => [['sections' => ['hero'], 'hero_slides' => [['title' => 'Title', 'image_id' => 'foreign-id']]]];
        yield 'foreign mobile photo' => [['sections' => ['hero'], 'hero_slides' => [['title' => 'First'], ['title' => 'Second', 'image_id' => 'system-banner:sage', 'mobile_image_id' => 'foreign-id']]]];
        yield 'URL-only mobile photo' => [['sections' => ['hero'], 'hero_slides' => [['title' => 'First'], ['title' => 'Second', 'image_id' => 'system-banner:sage', 'mobile_image_url' => '/not-authorized.jpg']]]];
        yield 'URL-only photo' => [['sections' => ['content'], 'content_image_id' => '', 'content_image_url' => 'https://foreign.invalid/photo.jpg']];
        yield 'URL-only category' => [['sections' => ['categories'], 'category_images' => ['custom' => ['image_url' => '/not-authorized.jpg']]]];
        yield 'too many slides' => [['sections' => ['hero'], 'hero_slides' => array_fill(0, 7, ['title' => 'Title'])]];
        yield 'six slides cannot survive the save contract' => [['sections' => ['hero'], 'hero_slides' => array_fill(0, 6, ['title' => 'Title'])]];
        yield 'HTML over native text limit is not truncated' => [['sections' => ['hero'], 'hero_slides' => [['title' => 'Title', 'text' => '<p>'.str_repeat('x', 4994).'</p>']]]];
        yield 'unsafe button' => [['sections' => ['hero'], 'hero_slides' => [['title' => 'Title', 'button_label' => 'Click', 'button_url' => 'javascript:alert(1)']]]];
        yield 'too many FAQ rows' => [['sections' => ['faq'], 'faqs' => array_fill(0, 11, ['question' => 'Q', 'answer' => 'A'])]];
        yield 'bad rating' => [['sections' => ['reviews'], 'reviews' => [['author' => 'Name', 'text' => 'Text', 'rating' => 6]]]];
    }

    public function testSectionAndElementBoundariesMatchTheNormalizerIncludingExistingNodes(): void
    {
        foreach ([['sections', 16, true], ['sections', 17, false], ['elements', 100, true], ['elements', 101, false]] as [$limit, $total, $allowed]) {
            $theme = $this->theme();
            $theme['sections'] = ['contacts'];
            $sections = [];
            if ($limit === 'sections') {
                for ($i = 0; $i < $total - 1; ++$i) $sections[] = $this->nativeSection('existing-'.$i);
            } else {
                $remaining = $total - 2;
                for ($i = 0; $remaining > 0; ++$i) {
                    $section = $this->nativeSection('existing-'.$i);
                    $section['rows'][0]['columns'][0]['elements'] = [];
                    $count = min(12, $remaining);
                    for ($j = 0; $j < $count; ++$j) $section['rows'][0]['columns'][0]['elements'][] = ['id' => 'existing-element-'.$i.'-'.$j, 'type' => 'text', 'text' => 'Merchant content'];
                    $remaining -= $count;
                    $sections[] = $section;
                }
            }
            $theme['layout_document'] = ['version' => 1, 'sections' => $sections];
            try {
                $converter = new LegacyThemeLayoutConverter();
                $result = $converter->convert($theme, []);
                self::assertTrue($allowed, 'Expected refusal above '.$limit.' limit.');
                if ($limit === 'sections') self::assertCount($total, $result['layout_document']['sections']);
                else self::assertCount($total, $this->elements($result));
                self::assertSame($result, $converter->convert($result, []));
            } catch (\DomainException $error) {
                self::assertFalse($allowed, $error->getMessage());
                self::assertNotSame('', $error->getMessage());
            }
        }
    }

    public function testActualKitsIncludingArchivedFlowersAreConvertibleWithoutReplacingTheirContent(): void
    {
        foreach (array_keys(StorefrontKitCatalog::THEMES) as $themeId) {
            foreach (StorefrontKitCatalog::styles($themeId, includeArchived: true) as $styleId => $style) {
                $theme = StorefrontKitBlueprint::build([], 'Название владельца', $themeId, $styleId);
                $result = (new LegacyThemeLayoutConverter())->convert($theme, []);
                self::assertSame($theme['hero_slides'], $result['hero_slides'], $themeId.':'.$styleId);
                self::assertSame($theme['product_blocks'], $result['product_blocks'], $themeId.':'.$styleId);
                foreach ($theme['layout_document']['sections'] as $index => $section) self::assertSame($section, $result['layout_document']['sections'][$index]);
                foreach ($result['sections'] as $key) self::assertStringStartsWith('layout:', $key);
                self::assertSame($result, (new LegacyThemeLayoutConverter())->convert($result, []));
            }
        }
    }

    private function theme(): array
    {
        return [
            'home_layout' => 'classic',
            'sections' => ['hero', 'categories', 'product:merchant-picks', 'benefits', 'content', 'reviews', 'faq', 'contacts'],
            'hero_slides' => [
                ['title' => 'Заголовок владельца', 'eyebrow' => 'Своя подпись', 'text' => '<p>Наш <strong>собственный</strong> текст<br>без потери HTML</p>', 'button_label' => 'Открыть коллекцию', 'button_url' => '/collection', 'secondary_label' => 'О нас', 'secondary_url' => '/about', 'image_id' => 'merchant-photo', 'image_url' => '/old/photo.jpg', 'alignment' => 'left', 'mobile_layout' => 'background'],
                ['title' => 'Второе предложение', 'text' => '<p>Второй <em>текст</em></p>', 'image_id' => 'system-banner:rose', 'button_label' => 'Смотреть', 'button_url' => '#catalog'],
            ],
            'product_blocks' => [['id' => 'merchant-picks', 'title' => 'Своя подборка', 'source' => 'manual', 'product_ids' => ['existing-product-id'], 'columns' => 4, 'layout' => 'grid']],
            'category_images' => ['my-category' => ['image_id' => 'merchant-photo', 'image_url' => '/old/photo.jpg']],
            'benefits' => [['title' => 'Доставка владельца', 'text' => 'Привезем завтра', 'icon' => 'delivery', 'media_source' => 'system-benefit:delivery', 'image_id' => null]],
            'content_title' => 'Свой рассказ', 'content_text' => "Первая строка\nВторая строка", 'content_button_label' => 'Подробнее', 'content_button_url' => '/story', 'content_image_id' => 'merchant-photo', 'content_image_position' => 'right',
            'reviews' => [['author' => 'Автор владельца', 'text' => 'Отзыв владельца', 'rating' => 4, 'avatar' => 'person-4', 'avatar_image_id' => null]],
            'faqs' => [['question' => 'Вопрос владельца?', 'answer' => 'Ответ владельца']],
            'seo_title' => 'Не менять SEO', 'merchant_extension' => ['key' => 'Сохранить без изменений'],
        ];
    }

    private function nativeSection(string $id): array
    {
        return ['id' => $id, 'label' => 'Custom native section', 'rows' => [['id' => $id.'-row', 'columns' => [['id' => $id.'-col', 'span' => 12, 'elements' => [['id' => $id.'-text', 'type' => 'text', 'text' => 'Existing native content']]]]]]];
    }

    /** @return array<string, StoreMediaFileView> */
    private function images(): array
    {
        $images = [];
        foreach (['merchant-photo', 'merchant-mobile'] as $id) $images[$id] = new StoreMediaFileView($id, $id.'.jpg', '/media/'.$id.'.jpg', 'image/jpeg', 'image', 10, '', '2026-12-10');
        return $images;
    }

    private function elements(array $theme): array
    {
        $elements = [];
        foreach ($theme['layout_document']['sections'] as $section) foreach ($section['rows'] as $row) foreach ($row['columns'] as $column) array_push($elements, ...$column['elements']);
        return $elements;
    }

    private function assertPreviewAcceptsCandidate(array $source, array $candidate): void
    {
        $repository = $this->createMock(\App\Tenant\Application\Contracts\StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn(new \App\Tenant\Application\Dto\StoreSettingsView(
            tenantId: 'tenant', storeId: 'store', name: 'Shop', slug: 'shop', domain: 'shop.test', status: 'active',
            defaultCurrency: 'RUB', timezone: 'Asia/Yekaterinburg', publicDescription: '', contactEmail: null, contactPhone: null, themeSettings: $source,
        ));
        $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
        $flusher = $this->createMock(\App\Tenant\Application\Contracts\EntityFlusher::class);
        $flusher->expects(self::never())->method('flush');
        $media = $this->createStub(\App\FileStorage\Application\Contracts\StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $preview = (new \App\Tenant\Application\UseCase\UpdateStoreAppearanceUseCase($repository, $flusher, $media))->preview(new \App\Tenant\Application\Dto\UpdateStoreAppearanceInput(
            'owner@example.test', 'classic', '#0077b6', 'Hero', '', $candidate['sections'],
            heroSlides: $candidate['hero_slides'] ?? [], layoutDocument: $candidate['layout_document'], homeLayout: 'free',
        ));
        self::assertSame($candidate['layout_document'], $preview->theme['layout_document']);
        self::assertSame($candidate['sections'], $preview->theme['sections']);
    }
}
