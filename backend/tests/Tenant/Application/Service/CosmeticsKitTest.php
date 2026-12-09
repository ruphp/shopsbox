<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Service\{StorefrontKitBlueprint, StorefrontKitCatalog};
use App\FileStorage\Application\SystemMediaCatalog;
use PHPUnit\Framework\TestCase;

final class CosmeticsKitTest extends TestCase
{
    public function testFiveCompleteStylesUseDistinctSharedBannersAndProductGuide(): void
    {
        $styles = StorefrontKitCatalog::styles('cosmetics');
        self::assertCount(5, $styles);
        $files = []; $dark = 0;
        foreach ($styles as $id => $style) {
            $theme = StorefrontKitBlueprint::build([], 'Тон и нота', 'cosmetics', $id);
            self::assertCount(4, $theme['layout_document']['sections']);
            self::assertContains('layout:kit-guide', $theme['sections']);
            self::assertSame('system-logo:cosmetics', $theme['logo_image_id']);
            self::assertSame(1, $theme['product_blocks'][0]['mobile_columns']);
            self::assertSame($style['featured_columns'], $theme['product_blocks'][0]['columns']);
            self::assertCount(4, $theme['benefits']);
            self::assertSame(['droplet','palette','flask-conical','package-open'], array_column($theme['benefits'], 'icon'));
            self::assertSame(in_array($id, ['dew','atelier'], true) ? 4 : 2, $theme['collection_layouts']['benefits']['columns']);
            self::assertSame($theme, StorefrontKitBlueprint::build([], 'Тон и нота', 'cosmetics', $id));
            foreach ($theme['hero_slides'] as $slide) {
                self::assertStringStartsWith('system-kit:cosmetics:', $slide['image_id']);
                $path = dirname(__DIR__, 4).'/public'.$slide['image_url'];
                self::assertFileExists($path);
                [$width, $height] = getimagesize($path);
                self::assertGreaterThan(2, $width / $height);
                self::assertLessThan(250000, filesize($path));
                $files[] = $path;
            }
            if ($theme['color_scheme'] === 'dark') ++$dark;
        }
        self::assertCount(15, array_unique($files));
        self::assertSame(2, $dark);
        $logo = SystemMediaCatalog::brandIcon('system-logo:cosmetics', 'logo', '#24645a');
        self::assertNotNull($logo);
        self::assertSame($logo, SystemMediaCatalog::brandIcon('system-logo:cosmetics', 'favicon', '#24645a'));
        foreach (array_slice((new SystemMediaCatalog())->benefitIcons(), -4) as $icon) self::assertFileExists(dirname(__DIR__, 4).'/public'.$icon['url']);
    }

    public function testVolumeAndShadeVariantsHaveIndependentPhotosPricesAndSkus(): void
    {
        $root = dirname(__DIR__, 4);
        $catalog = json_decode(file_get_contents($root.'/resources/storefront-kits/cosmetics/catalog.json'), true, 32, JSON_THROW_ON_ERROR);
        $positions = 0; $skus = [];
        foreach ($catalog['products'] as $product) {
            $positions += max(1, count($product['variants']));
            foreach ($product['variants'] as $variant) {
                self::assertGreaterThan(0, (float) $variant['price']);
                self::assertCount(1, $variant['images']);
                self::assertFileExists($root.'/public/assets/demo/cosmetics/'.$variant['images'][0]);
                $skus[] = $variant['sku'];
            }
            if ($product['variants'] !== []) {
                self::assertCount(3, $product['variants']);
                self::assertCount(3, array_unique(array_map(static fn(array $v): string => $v['images'][0], $product['variants'])));
                self::assertGreaterThan(1, count(array_unique(array_column($product['variants'], 'price'))));
            }
        }
        self::assertSame(14, $positions);
        self::assertCount(6, array_unique($skus));
        $provenance = json_decode(file_get_contents($root.'/resources/storefront-kits/cosmetics/banner-provenance.json'), true, 32, JSON_THROW_ON_ERROR);
        self::assertCount(29, $provenance['assets']);
        foreach ($provenance['assets'] as $asset) self::assertFalse($asset['branded']);
    }
}
