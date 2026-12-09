<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Service\StorefrontKitBlueprint;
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
}
