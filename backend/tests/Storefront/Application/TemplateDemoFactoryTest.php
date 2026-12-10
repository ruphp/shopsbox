<?php
declare(strict_types=1);
namespace App\Tests\Storefront\Application;

use App\Storefront\Application\TemplateDemoFactory;
use App\Tenant\Application\Service\StorefrontKitCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class TemplateDemoFactoryTest extends TestCase
{
    public function testEveryPublishedStyleBuildsAnIsolatedCompleteDemo(): void
    {
        $factory = new TemplateDemoFactory();
        self::assertCount(3, $factory->catalog());
        foreach ($factory->catalog() as $theme) {
            self::assertCount(5, $theme['styles']);
            foreach ($theme['styles'] as $style) {
                $view = $factory->home($style['slug']);
                self::assertTrue(Uuid::isValid($view->store->id));
                self::assertSame($view->store->id, $factory->home($style['slug'])->store->id);
                self::assertCount(10, $view->featuredProducts);
                self::assertCount(3, $view->categories);
                self::assertCount(count(StorefrontKitCatalog::styles($theme['id'])[$style['id']]['images']), $view->store->themeSettings['hero_slides']);
                self::assertCount(2, $view->productBlocks);
                self::assertSame('Каталог',$view->store->themeSettings['chrome']['header']['links'][1]['label']);
                self::assertSame('+777777777',$view->store->themeSettings['chrome']['header']['phone_number']);
                self::assertTrue($view->store->themeSettings['chrome']['header']['show_phone']);
                self::assertCount(3,$view->store->themeSettings['reviews']);
                self::assertSame('Примеры отзывов',$view->store->themeSettings['reviews_title']);
                if ($theme['id'] === 'flowers') {
                    self::assertSame('free', $view->store->themeSettings['home_layout']);
                    self::assertCount(8, $view->store->themeSettings['sections']);
                    foreach ($view->store->themeSettings['sections'] as $section) self::assertStringStartsWith('layout:', $section);
                } else {
                    self::assertContains('reviews', $view->store->themeSettings['sections']);
                    self::assertSame('', $view->store->themeSettings['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][0]['coupon_code']);
                }
                foreach ($view->featuredProducts as $product) {
                    self::assertNotEmpty($product->imageUrl);
                    self::assertSame($view->store->id, $product->storeId);
                    foreach ($product->variants as $variant) {
                        self::assertNotEmpty($variant->optionValueCodes);
                        self::assertArrayHasKey('name', $variant->optionDetails[0]);
                    }
                }
            }
        }
    }

    public function testUnknownOrPathLikeSelectionsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new TemplateDemoFactory())->home('../gifts--daylight');
    }

    public function testCatalogListsOnlyActiveStylesWithTheirNewPreviewPaths(): void
    {
        $factory = new TemplateDemoFactory();
        foreach ($factory->catalog() as $theme) {
            self::assertSame(array_keys(StorefrontKitCatalog::styles($theme['id'])), array_column($theme['styles'], 'id'));
            foreach ($theme['styles'] as $style) {
                self::assertSame('/assets/system-media/kit-previews/'.$theme['id'].'/'.$style['id'].'.webp', $style['preview']);
                self::assertFalse($factory->selection($style['slug'])['archived']);
            }
        }
    }

    public function testOldFlowerUrlsStillResolveWithAnArchiveMarker(): void
    {
        $factory = new TemplateDemoFactory();
        $activeIds = array_column($factory->catalog()[0]['styles'], 'id');
        $all = StorefrontKitCatalog::styles('flowers', includeArchived: true);
        foreach (['botanical', 'powder', 'gallery', 'garden', 'orchid'] as $id) {
            self::assertNotContains($id, $activeIds);
            $selection = $factory->selection('flowers--'.$id);
            self::assertSame('flowers', $selection['theme']);
            self::assertSame($id, $selection['style']);
            self::assertTrue($selection['archived']);
            self::assertSame($all[$id]['name'].' (архивный стиль)', $selection['name']);
            $view = $factory->home('flowers--'.$id);
            self::assertCount(3, $view->store->themeSettings['hero_slides']);
            self::assertSame($all[$id]['images'][0], basename($view->store->themeSettings['hero_image_url']));
        }
    }

    public function testDemoProductBlocksRespectTheConfiguredLimit(): void
    {
        $factory = new TemplateDemoFactory();
        foreach (StorefrontKitCatalog::styles('flowers') as $id => $style) {
            $view = $factory->home('flowers--'.$id);
            $theme = $view->store->themeSettings;
            self::assertSame($style['home_layout'], $theme['home_layout']);
            self::assertSame($style['header_layout'], $theme['chrome']['header']['layout']);
            self::assertSame($style['hero_presentation'], $theme['hero_presentation']);
            self::assertSame($style['featured_limit'], $theme['product_blocks'][0]['limit']);
            self::assertSame($style['featured_layout'], $theme['product_blocks'][0]['layout']);
            foreach ($style['commerce_templates'] as $surface => $overrides) {
                foreach ($overrides as $key => $value) self::assertSame($value, $theme['commerce_templates'][$surface][$key]);
            }
            foreach ($theme['hero_slides'] as $index => $slide) {
                self::assertSame($style['slide_overrides'][$index]['mobile_layout'] ?? 'background', $slide['mobile_layout']);
                self::assertSame(0, $slide['overlay']);
            }
            foreach ($view->store->themeSettings['product_blocks'] as $index => $config) {
                $available = $config['id'] === 'kit-featured' ? 6 : 4;
                self::assertCount(min($available, $config['limit']), $view->productBlocks[$index]->products);
                self::assertSame($config['columns'], $view->productBlocks[$index]->columns);
                self::assertSame($config['layout'], $view->productBlocks[$index]->layout);
            }
        }
    }
}
