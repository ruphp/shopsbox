<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Service\CommerceTemplateSettings;
use App\Tenant\Application\Service\StoreDesignTokens;
use App\Tenant\Application\Service\StorefrontKitCatalog;
use PHPUnit\Framework\TestCase;

final class StorefrontKitCatalogTest extends TestCase
{
    private const ACTIVE = ['flower-market', 'flower-mosaic', 'flower-atelier', 'flower-collections', 'flower-story'];
    private const ARCHIVED = ['botanical', 'powder', 'gallery', 'garden', 'orchid'];

    public function testFlowersPublishFiveCompleteV2Compositions(): void
    {
        $styles = StorefrontKitCatalog::styles('flowers');
        self::assertSame(self::ACTIVE, array_keys($styles));
        self::assertSame(array_fill(0, 5, 'free'), array_column($styles, 'home_layout'));
        self::assertSame(['catalog', 'promotional', 'brand', 'collections', 'story'], array_column($styles, 'native_composition'));
        self::assertSame(['search', 'inline', 'centered', 'drawer', 'stacked'], array_column($styles, 'header_layout'));
        self::assertSame(['slider', 'mosaic', 'slider', 'slider', 'slider'], array_column($styles, 'hero_presentation'));
        self::assertCount(5, array_unique(array_column($styles, 'name')));
        self::assertSame([4, 0, 0, 32, 6], array_column(array_column($styles, 'tokens'), 'button_radius'));
        self::assertSame([[18, 10], [20, 12], [8, 8], [24, 12], [20, 10]], array_map(static fn(array $style): array => [$style['tokens']['button_x'], $style['tokens']['button_y']], array_values($styles)));
        self::assertSame([1, 3, 1, 1, 1], array_map(static fn(array $style): int => count($style['images']), array_values($styles)));
        foreach ($styles as $style) {
            self::assertMatchesRegularExpression('/[А-Яа-яЁё]/u', $style['name']);
            self::assertCount(8, array_unique($style['sections']));
            foreach ($style['sections'] as $section) self::assertStringStartsWith('layout:', $section);
            self::assertContains($style['featured_columns'], [2, 3, 4]);
            self::assertContains($style['featured_limit'], [4, 6]);
            self::assertContains($style['featured_layout'], ['grid', 'carousel']);
            self::assertSame($style['tokens'], (new StoreDesignTokens())->normalize($style['tokens']));
            $commerce = (new CommerceTemplateSettings())->normalize($style['commerce_templates']);
            foreach ($style['commerce_templates'] as $surface => $overrides) {
                foreach ($overrides as $key => $value) self::assertSame($value, $commerce[$surface][$key]);
            }
            foreach (array_merge($style['images'], $style['mobile_images'] ?? []) as $image) {
                self::assertFileExists(dirname(__DIR__, 4).'/public/assets/demo/flowers/'.$image);
            }
        }
    }

    public function testCompositionsOrderTheSameEditableNodesForTheirPurpose(): void
    {
        $styles = StorefrontKitCatalog::styles('flowers');
        self::assertSame(['layout:kit-intro', 'layout:kit-assortment'], array_slice($styles['flower-market']['sections'], 0, 2));
        self::assertSame(4, $styles['flower-market']['featured_columns']);
        self::assertSame(4, $styles['flower-market']['featured_limit']);
        self::assertSame(['layout:kit-mosaic', 'layout:kit-categories', 'layout:kit-assortment'], array_slice($styles['flower-mosaic']['sections'], 0, 3));
        self::assertSame('tall', $styles['flower-atelier']['hero_height']);
        self::assertSame(2, $styles['flower-atelier']['featured_columns']);
        foreach (['flower-market', 'flower-atelier'] as $id) {
            foreach (array_slice($styles[$id]['slide_overrides'], 0, count($styles[$id]['images'])) as $slide) {
                self::assertSame('background', $slide['mobile_layout']);
                self::assertSame('left', $slide['alignment']);
                self::assertSame('narrow', $slide['content_width']);
                self::assertSame(0, $slide['overlay']);
            }
        }
        self::assertSame(['layout:kit-categories', 'layout:kit-assortment', 'layout:kit-collection', 'layout:kit-intro'], array_slice($styles['flower-collections']['sections'], 0, 4));
        self::assertSame(['layout:kit-intro', 'layout:kit-story', 'layout:kit-benefits', 'layout:kit-selection', 'layout:kit-assortment'], array_slice($styles['flower-story']['sections'], 0, 5));
    }

    public function testArchivedDefinitionsAreUnchangedAndOnlyLoadedExplicitly(): void
    {
        $source = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 4).'/resources/storefront-kits/flowers/archived-styles.json'));
        self::assertSame('c9686a1a831cd1829791cc13f4680f19ce864a6502a9b5cb8a1e6a971010f2e8', hash('sha256', $source));
        $archived = json_decode($source, true, 32, JSON_THROW_ON_ERROR)['styles'];
        self::assertSame(self::ARCHIVED, array_keys($archived));
        $all = StorefrontKitCatalog::styles('flowers', includeArchived: true);
        self::assertSame(array_merge(self::ACTIVE, self::ARCHIVED), array_keys($all));
        foreach ($archived as $id => $style) self::assertSame($style, $all[$id]);
        foreach (StorefrontKitCatalog::styles('flowers') as $id => $style) self::assertSame($style, $all[$id]);
    }

    public function testOtherThemesKeepTheirFiveExistingStylesAndDefaults(): void
    {
        foreach (['gifts', 'cosmetics'] as $theme) {
            $manifest = json_decode(file_get_contents(dirname(__DIR__, 4).'/resources/storefront-kits/'.$theme.'/styles.json'), true, 32, JSON_THROW_ON_ERROR);
            self::assertSame(1, $manifest['version']);
            self::assertCount(5, StorefrontKitCatalog::styles($theme));
            self::assertSame($manifest['styles'], StorefrontKitCatalog::styles($theme));
            self::assertSame($manifest['styles'], StorefrontKitCatalog::styles($theme, includeArchived: true));
            foreach ($manifest['styles'] as $style) {
                self::assertArrayNotHasKey('home_layout', $style);
                self::assertArrayNotHasKey('commerce_templates', $style);
            }
        }
    }

    public function testArchiveResolutionDoesNotAllowUnknownThemes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        StorefrontKitCatalog::styles('../flowers', includeArchived: true);
    }
}
