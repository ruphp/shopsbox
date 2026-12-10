<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\FileStorage\Application\Contracts\StoreMediaLibraryRepository;
use App\Tenant\Application\Contracts\EntityFlusher;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Dto\UpdateStoreAppearanceInput;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use App\Tenant\Application\Service\StorefrontKitBlueprint;
use App\Tenant\Application\Service\StorefrontKitCatalog;
use App\Tenant\Application\UseCase\UpdateStoreAppearanceUseCase;
use PHPUnit\Framework\TestCase;

final class NativeFlowerKitCompositionTest extends TestCase
{
    public function testEveryNewPageIsOnlyNativeEditableHomeSectionsWithOneH1(): void
    {
        foreach (array_keys(StorefrontKitCatalog::styles('flowers')) as $id) {
            $theme = StorefrontKitBlueprint::flowers([], 'Мой магазин', $id);
            self::assertSame('free', $theme['home_layout']);
            self::assertCount(8, $theme['layout_document']['sections']);
            self::assertSame(array_map(static fn(array $section): string => 'layout:'.$section['id'], $theme['layout_document']['sections']), $theme['sections']);
            $ids = [];
            foreach ($theme['layout_document']['sections'] as $section) {
                self::assertSame('home', $section['surface'] ?? 'home');
                self::assertNotEmpty($section['label']);
                $ids[] = $section['id'];
                self::assertNotEmpty($section['rows']);
                foreach ($section['rows'] as $row) {
                    $ids[] = $row['id'];
                    self::assertNotEmpty($row['columns']);
                    self::assertSame(12, array_sum(array_column($row['columns'], 'span')));
                    foreach ($row['columns'] as $column) {
                        $ids[] = $column['id'];
                        foreach ($column['elements'] as $element) {
                            $ids[] = $element['id'];
                            self::assertNotSame('html', $element['type']);
                            self::assertContains($element['type'], ['heading', 'text', 'image', 'button', 'products', 'categories', 'accordion', 'quiz', 'form']);
                        }
                    }
                }
            }
            self::assertSame($ids, array_values(array_unique($ids)));
            $elements = $this->elements($theme['layout_document']);
            self::assertCount(1, array_filter($elements, static fn(array $element): bool => $element['type'] === 'heading' && $element['level'] === 1));
            self::assertSame($theme['layout_document'], (new LayoutDocumentNormalizer())->normalize($theme['layout_document'], [], ['kit-featured', 'kit-collection'], allowH1: true));
        }
    }

    public function testNativeContentUsesActualKitDataAndDynamicBindings(): void
    {
        $kit = json_decode(file_get_contents(dirname(__DIR__, 4).'/resources/storefront-kits/flowers/kit.json'), true, 32, JSON_THROW_ON_ERROR);
        foreach (array_keys(StorefrontKitCatalog::styles('flowers')) as $id) {
            $theme = StorefrontKitBlueprint::flowers(['storefront_tools'=>['feedback'=>['privacy_slug'=>'my-privacy', 'consent_slug'=>'my-consent']]], 'Мой магазин', $id);
            $elements = $this->elements($theme['layout_document']);
            $texts = array_column($elements, 'text');
            self::assertContains($kit['content_title'], $texts);
            self::assertContains($kit['content_text'], $texts);
            foreach ($kit['benefits'] as $benefit) {
                self::assertContains($benefit['title'], $texts);
                self::assertContains($benefit['text'], $texts);
            }
            foreach ($kit['reviews'] as $review) {
                self::assertContains($review['author'], $texts);
                self::assertContains($review['text'], $texts);
            }
            $products = array_values(array_filter($elements, static fn(array $element): bool => $element['type'] === 'products'));
            self::assertEqualsCanonicalizing(['kit-featured', 'kit-collection'], array_column($products, 'block_id'));
            $categories = array_values(array_filter($elements, static fn(array $element): bool => $element['type'] === 'categories'));
            self::assertCount(1, $categories);
            self::assertArrayNotHasKey('items', $categories[0]);
            self::assertArrayNotHasKey('urls', $categories[0]);
            $accordions = array_values(array_filter($elements, static fn(array $element): bool => $element['type'] === 'accordion'));
            self::assertCount(1, $accordions);
            self::assertSame(array_column($kit['faqs'], 'question'), array_column($accordions[0]['items'], 'title'));
            self::assertSame(array_column($kit['faqs'], 'answer'), array_column($accordions[0]['items'], 'text'));
            $quizzes = array_values(array_filter($elements, static fn(array $element): bool => $element['type'] === 'quiz'));
            self::assertCount(1, $quizzes);
            self::assertSame($kit['quiz_questions'], $quizzes[0]['questions']);
            foreach ($elements as $element) {
                if (in_array($element['type'], ['quiz', 'form'], true)) {
                    self::assertSame('my-privacy', $element['privacy_slug']);
                    self::assertSame('my-consent', $element['consent_slug']);
                }
                if ($element['type'] === 'image') self::assertFileExists(dirname(__DIR__, 4).'/public'.$element['image_url']);
            }
        }
    }

    public function testTheFiveCompositionsHaveDifferentNativeStructures(): void
    {
        $pages = [];
        foreach (array_keys(StorefrontKitCatalog::styles('flowers')) as $id) $pages[$id] = StorefrontKitBlueprint::flowers([], 'Мой магазин', $id);
        self::assertSame('search', $pages['flower-market']['chrome']['header']['layout']);
        $assortment = $this->section($pages['flower-market'], 'kit-assortment');
        self::assertSame([3, 9], array_column($assortment['rows'][0]['columns'], 'span'));
        self::assertSame('categories', $assortment['rows'][0]['columns'][0]['elements'][0]['type']);
        self::assertSame(4, $assortment['rows'][0]['columns'][1]['elements'][0]['columns']);
        self::assertSame([6, 3, 3], array_column($this->section($pages['flower-mosaic'], 'kit-mosaic')['rows'][0]['columns'], 'span'));
        self::assertSame('centered', $pages['flower-atelier']['chrome']['header']['layout']);
        self::assertSame('tall', $this->section($pages['flower-atelier'], 'kit-intro')['min_height']);
        self::assertSame('drawer', $pages['flower-collections']['chrome']['header']['layout']);
        self::assertSame('layout:kit-categories', $pages['flower-collections']['sections'][0]);
        self::assertSame(['layout:kit-intro', 'layout:kit-story', 'layout:kit-benefits', 'layout:kit-selection'], array_slice($pages['flower-story']['sections'], 0, 4));
        self::assertCount(2, $this->section($pages['flower-story'], 'kit-intro')['rows']);
        $storyImage = $this->section($pages['flower-story'], 'kit-intro')['rows'][1]['columns'][0]['elements'][0];
        self::assertSame('system-kit:flowers:roses-white.webp', $storyImage['mobile_image_id']);
        self::assertSame('/assets/demo/flowers/roses-white.webp', $storyImage['mobile_image_url']);
    }

    public function testEveryBackgroundIntroUsesACanonicalMobilePhotoAndContrastingOverlay(): void
    {
        $styles = StorefrontKitCatalog::styles('flowers');
        foreach (['flower-market'=>['top', 'regular', 'light', 'dark'], 'flower-atelier'=>['center', 'tall', 'light', 'dark'], 'flower-collections'=>['center', 'regular', 'dark', 'light']] as $id=>[$position, $height, $overlayTone, $textTone]) {
            $theme = StorefrontKitBlueprint::flowers([], 'Мой магазин', $id);
            $section = $this->section($theme, 'kit-intro');
            self::assertSame('system-kit:flowers:'.$styles[$id]['mobile_images'][0], $section['mobile_background_image_id']);
            self::assertSame('/assets/demo/flowers/'.$styles[$id]['mobile_images'][0], $section['mobile_background_image_url']);
            self::assertSame(65, $section['mobile_background_overlay']);
            self::assertSame($overlayTone, $section['mobile_background_overlay_tone']);
            self::assertSame($position, $section['mobile_background_position']);
            self::assertSame($height, $section['min_height']);
            self::assertSame($textTone, $section['text_tone']);
            self::assertCount(1, $theme['hero_slides']);
        }
    }

    public function testNativeHeadingWeightsDifferByCompositionAndRemainEditable(): void
    {
        foreach (['flower-market'=>600, 'flower-mosaic'=>600, 'flower-atelier'=>400, 'flower-collections'=>500, 'flower-story'=>400] as $id=>$weight) {
            $theme = StorefrontKitBlueprint::flowers([], 'Мой магазин', $id);
            $headings = array_values(array_filter($this->elements($theme['layout_document']), static fn(array $element): bool => $element['type'] === 'heading'));
            self::assertNotEmpty($headings);
            foreach ($headings as $heading) self::assertSame($weight, $heading['font_weight']);
            self::assertSame($theme['layout_document'], (new LayoutDocumentNormalizer())->normalize($theme['layout_document'], [], ['kit-featured', 'kit-collection'], allowH1: true));
        }
    }

    public function testNativeButtonsDifferWithoutLosingTheirLabelsOrDestinations(): void
    {
        $styles = StorefrontKitCatalog::styles('flowers');
        foreach (['flower-market'=>'primary', 'flower-mosaic'=>'primary', 'flower-atelier'=>'link', 'flower-collections'=>'primary', 'flower-story'=>'secondary'] as $id=>$primaryStyle) {
            $theme = StorefrontKitBlueprint::flowers([], 'Мой магазин', $id);
            $buttons = array_values(array_filter($this->elements($theme['layout_document']), static fn(array $element): bool => $element['type'] === 'button'));
            self::assertNotEmpty($buttons);
            self::assertSame($primaryStyle, $buttons[0]['style']);
            foreach ($buttons as $button) {
                self::assertNotSame('', $button['label']);
                self::assertContains($button['style'], ['primary', 'secondary', 'link']);
                self::assertContains($button['url'], ['', '#section-kit-selection']);
            }
            self::assertSame($styles[$id]['tokens']['button_radius'], $theme['design_tokens']['button_radius']);
        }
        self::assertSame(0, $styles['flower-mosaic']['tokens']['button_radius']);
        self::assertSame(32, $styles['flower-collections']['tokens']['button_radius']);
    }

    public function testEachDemoLeavesRoomForEightMoreNativeSections(): void
    {
        foreach (array_keys(StorefrontKitCatalog::styles('flowers')) as $id) {
            $document = StorefrontKitBlueprint::flowers([], 'Мой магазин', $id)['layout_document'];
            foreach (range(1, 8) as $index) {
                $document['sections'][] = ['id'=>'merchant-section-'.$index, 'label'=>'Моя секция', 'rows'=>[
                    ['id'=>'merchant-row-'.$index, 'columns'=>[
                        ['id'=>'merchant-column-'.$index, 'span'=>12, 'elements'=>[
                            ['id'=>'merchant-heading-'.$index, 'type'=>'heading', 'level'=>2, 'text'=>'Мой заголовок'],
                        ]],
                    ]],
                ]];
            }
            $normalizer = new LayoutDocumentNormalizer();
            $normalized = $normalizer->normalize($document, [], ['kit-featured', 'kit-collection'], allowH1: true);
            self::assertCount(16, $normalized['sections']);
            self::assertSame($normalized, $normalizer->normalize($normalized, [], ['kit-featured', 'kit-collection'], allowH1: true));
            $document['sections'][] = ['id'=>'merchant-section-17', 'rows'=>[['id'=>'merchant-row-17', 'columns'=>[['id'=>'merchant-column-17', 'span'=>12, 'elements'=>[]]]]]];
            try {
                $normalizer->normalize($document, [], ['kit-featured', 'kit-collection'], allowH1: true);
                self::fail('Seventeenth home section accepted');
            } catch (\App\Tenant\Application\Exception\InvalidTenantInput $error) {
                self::assertSame('layout_document', $error->field);
                self::assertStringContainsString('16', $error->getMessage());
            }
        }
    }

    public function testEditingNativeElementsRoundTripsThroughTheActualSaveValidation(): void
    {
        foreach (array_keys(StorefrontKitCatalog::styles('flowers')) as $id) {
            $theme = StorefrontKitBlueprint::flowers(['logo_image_id'=>'merchant-logo', 'logo_image_url'=>'/own-logo.png'], 'Мой магазин', $id);
            $document = $theme['layout_document'];
            foreach ($document['sections'] as &$section) foreach ($section['rows'] as &$row) {
                $row['gap'] = 32;
                foreach ($row['columns'] as &$column) foreach ($column['elements'] as &$element) {
                    if ($element['type'] === 'heading' && $element['level'] === 1) $element['text'] = 'Мой заголовок';
                    if ($element['type'] === 'categories') { $element['columns'] = 2; $element['mobile_columns'] = 1; }
                    if ($element['type'] === 'accordion') $element['items'][0]['text'] = 'Мой ответ';
                    if ($element['type'] === 'image') $element['alt'] = 'Моя фотография';
                }
            }
            unset($section, $row, $column, $element);
            $repository = $this->createMock(StoreRepository::class);
            $repository->method('findSettingsByOwnerEmail')->willReturn(new StoreSettingsView('tenant', 'store', 'Магазин', 'shop', 'shop.test', 'active', 'RUB', 'UTC', null, null, null, themeSettings: $theme));
            $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
            $flusher = $this->createMock(EntityFlusher::class);
            $flusher->expects(self::never())->method('flush');
            $media = $this->createStub(StoreMediaLibraryRepository::class);
            $media->method('listByStore')->willReturn([]);
            $preview = (new UpdateStoreAppearanceUseCase($repository, $flusher, $media))->preview(new UpdateStoreAppearanceInput(
                'owner@example.test', 'classic', '#0077b6', 'Unused source banner', '', $theme['sections'],
                heroSlides: $theme['hero_slides'], productBlocks: $theme['product_blocks'], layoutDocument: $document, homeLayout: 'free',
            ));
            self::assertSame($document, $preview->theme['layout_document']);
            self::assertSame($theme['sections'], $preview->theme['sections']);
            self::assertNotContains('hero', $preview->theme['sections']);
        }
    }

    public function testArchivedBuiltPagesKeepTheBaselineAndCompatibleHeaderDefaults(): void
    {
        foreach ([
            'botanical'=>'0df1ccc2447ebf6c50208ac60d8213a378fed886506ea4241b364e85d84d2609',
            'powder'=>'0c974f05d30e5828b47cf719ac6cd922c47ac60a52e8a63947164c6cf37c3566',
            'gallery'=>'84b53ea9d664a3a2e75b91cf070c03ea2976fca0c8bf83f4d2c9fcdf25300701',
            'garden'=>'dd2e005eb75570db4024eb06922c7561939a9a7cf67d14db9f10588d9e9cfccf',
            'orchid'=>'73e56d9fda2798fcb6453b65c0c79cdac48d8e33c1351e7550d907a63f28ba78',
        ] as $id => $hash) {
            $theme = StorefrontKitBlueprint::flowers([], 'Archive baseline', $id);
            // These optional header fields were added after the frozen legacy snapshot.
            foreach (['mobile_layout'=>'legacy', 'tool_style'=>'outline', 'mobile_show_contacts'=>true, 'brand_layout'=>'inline'] as $field=>$default) {
                self::assertSame($default, $theme['chrome']['header'][$field]);
                unset($theme['chrome']['header'][$field]);
            }
            self::assertSame($hash, hash('sha256', json_encode($theme, JSON_THROW_ON_ERROR)));
        }
    }

    private function elements(array $document): array
    {
        $elements = [];
        foreach ($document['sections'] as $section) foreach ($section['rows'] as $row) foreach ($row['columns'] as $column) array_push($elements, ...$column['elements']);
        return $elements;
    }

    private function section(array $theme, string $id): array
    {
        foreach ($theme['layout_document']['sections'] as $section) if ($section['id'] === $id) return $section;
        self::fail('Native section not found: '.$id);
    }
}
