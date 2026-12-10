<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Service\StorefrontKitBlueprint;
use App\Tenant\Application\Service\StorefrontKitCatalog;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use PHPUnit\Framework\TestCase;

final class StorefrontKitBlueprintTest extends TestCase
{
    public function testFiveOriginalsAreFreshAndPreserveBusinessReferences(): void
    {
        $current=['product_blocks'=>[['id'=>'my-products','source'=>'manual','product_ids'=>['merchant-product']]],'logo_image_id'=>'merchant-logo','logo_image_url'=>'/my-logo.png','storefront_tools'=>['analytics'=>['enabled'=>false]],'starter_product_ids'=>['merchant-product']];
        foreach (['botanical','powder','gallery','garden','orchid'] as $style) {
            $theme=StorefrontKitBlueprint::flowers($current,'Мой магазин',$style);
            self::assertCount(3,$theme['hero_slides']);self::assertCount(3,$theme['layout_document']['sections']);
            self::assertSame(['merchant-product'],$theme['product_blocks'][0]['product_ids']);
            self::assertSame('merchant-logo',$theme['logo_image_id']);self::assertSame(['enabled'=>false],$theme['storefront_tools']['analytics']);
            self::assertSame(['merchant-product'],$theme['starter_product_ids']);
            self::assertSame('Каталог',$theme['chrome']['header']['links'][1]['label']);self::assertTrue($theme['chrome']['header']['show_phone']);
            self::assertSame($theme,StorefrontKitBlueprint::flowers($current,'Мой магазин',$style));
            foreach ($theme['hero_slides'] as $slide) {self::assertStringStartsWith('system-kit:flowers:',$slide['image_id']);self::assertFileExists(dirname(__DIR__,4).'/public'.$slide['image_url']);}
            $normalized=(new LayoutDocumentNormalizer())->normalize($theme['layout_document'],[],['kit-featured','kit-collection']);
            self::assertSame($theme['layout_document'],$normalized);
            $promo=$theme['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][0];self::assertSame('',$promo['coupon_code']);self::assertFalse($promo['show_timer']);
        }
        self::assertSame('my-products',$current['product_blocks'][0]['id']);
    }

    public function testUnknownStyleIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        StorefrontKitBlueprint::flowers([],'Магазин','not-a-style');
    }

    public function testActiveFlowerBlueprintsBuildOnlyTheirConfiguredSlides(): void
    {
        $counts = ['flower-market'=>1, 'flower-mosaic'=>3, 'flower-atelier'=>1, 'flower-collections'=>1, 'flower-story'=>1];
        $styles = StorefrontKitCatalog::styles('flowers');
        $kit = json_decode(file_get_contents(dirname(__DIR__, 4).'/resources/storefront-kits/flowers/kit.json'), true, 32, JSON_THROW_ON_ERROR);
        foreach ($counts as $id => $count) {
            $theme = StorefrontKitBlueprint::flowers([], 'Мой магазин', $id);
            self::assertCount($count, $theme['hero_slides']);
            self::assertSame($styles[$id]['home_layout'], $theme['home_layout']);
            foreach ($theme['hero_slides'] as $index => $slide) {
                self::assertSame($styles[$id]['slide_overrides'][$index]['title'] ?? $kit['slides'][$index]['title'], $slide['title']);
                self::assertSame('system-kit:flowers:'.$styles[$id]['images'][$index], $slide['image_id']);
                if (isset($styles[$id]['mobile_images'][$index])) {
                    self::assertSame('system-kit:flowers:'.$styles[$id]['mobile_images'][$index], $slide['mobile_image_id']);
                    self::assertSame('/assets/demo/flowers/'.$styles[$id]['mobile_images'][$index], $slide['mobile_image_url']);
                }
            }
        }
    }

    public function testOtherThemesRetainTheirThreeSlidesAndBusinessReferences(): void
    {
        $current = ['logo_image_id'=>'merchant-logo', 'logo_image_url'=>'/merchant-logo.png', 'product_blocks'=>[['source'=>'manual', 'product_ids'=>['merchant-product']]]];
        foreach (['gifts', 'cosmetics'] as $themeId) {
            foreach (StorefrontKitCatalog::styles($themeId) as $styleId => $style) {
                $theme = StorefrontKitBlueprint::build($current, 'Мой магазин', $themeId, $styleId);
                self::assertCount(3, $theme['hero_slides']);
                self::assertSame('merchant-logo', $theme['logo_image_id']);
                self::assertSame('/merchant-logo.png', $theme['logo_image_url']);
                self::assertSame(['merchant-product'], $theme['product_blocks'][0]['product_ids']);
                foreach ($theme['hero_slides'] as $index => $slide) {
                    self::assertSame('system-kit:'.$themeId.':'.$style['images'][$index], $slide['image_id']);
                    self::assertSame('below', $slide['mobile_layout']);
                    self::assertSame(0, $slide['overlay']);
                }
            }
        }
    }

    public function testExistingHeaderPhoneAndMenuArePreserved(): void
    {
        $header=['show_phone'=>false,'phone_number'=>'+7 (999) 123-45-67','links'=>[['label'=>'Коллекция','type'=>'catalog','target'=>'','new_tab'=>false]]];
        $theme=StorefrontKitBlueprint::flowers(['chrome'=>['header'=>$header]],'Магазин','botanical');
        foreach($header as $key=>$value) self::assertSame($value,$theme['chrome']['header'][$key]);
    }
}
