<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Service\{StorefrontKitBlueprint,StorefrontKitCatalog};
use App\FileStorage\Application\SystemMediaCatalog;
use PHPUnit\Framework\TestCase;

final class GiftKitTest extends TestCase
{
    public function testFiveCompleteStylesAndImmutableCanonicalImages(): void
    {
        $styles=StorefrontKitCatalog::styles('gifts');self::assertCount(5,$styles);$files=[];$dark=0;
        foreach($styles as $id=>$style){
            $theme=StorefrontKitBlueprint::build([],'Магазин подарков','gifts',$id);
            self::assertCount(4,$theme['layout_document']['sections']);self::assertContains('layout:kit-corporate',$theme['sections']);self::assertSame('system-logo:gifts',$theme['logo_image_id']);
            self::assertSame($style['featured_columns'],$theme['product_blocks'][0]['columns']);
            foreach($theme['hero_slides'] as $slide){self::assertStringStartsWith('system-kit:gifts:',$slide['image_id']);$path=dirname(__DIR__,4).'/public'.$slide['image_url'];self::assertFileExists($path);[$w,$h]=getimagesize($path);self::assertGreaterThan(2,$w/$h);self::assertLessThan(250000,filesize($path));$files[]=$path;}
            if($theme['color_scheme']==='dark')$dark++;
            self::assertSame($theme,StorefrontKitBlueprint::build([],'Магазин подарков','gifts',$id));
        }
        self::assertCount(15,array_unique($files));self::assertSame(2,$dark);
        self::assertSame(SystemMediaCatalog::brandIcon('system-logo:gifts','logo','#a92d45'),SystemMediaCatalog::brandIcon('system-logo:gifts','favicon','#a92d45'));
        self::assertStringContainsString('stroke="#a92d45"',rawurldecode(SystemMediaCatalog::brandIcon('system-logo:gifts','logo','#a92d45')));
    }

    public function testRealisticTwoPropertyCombinationsHaveOwnPricesAndSkus(): void
    {
        $catalog=json_decode(file_get_contents(dirname(__DIR__,4).'/resources/storefront-kits/gifts/catalog.json'),true,32,JSON_THROW_ON_ERROR);
        $product=array_values(array_filter($catalog['products'],static fn(array $p):bool=>$p['slug']==='nabor-upakovki-lenta'))[0];
        self::assertCount(2,$product['options']);self::assertCount(4,$product['variants']);$combinations=[];$skus=[];
        foreach($product['variants'] as $variant){self::assertCount(2,$variant['selection']);foreach($variant['selection'] as $key=>$value)self::assertArrayHasKey($value,$product['options'][$key]['values']);$combinations[]=json_encode($variant['selection']);$skus[]=$variant['sku'];self::assertGreaterThan(0,(float)$variant['price']);}
        self::assertCount(4,array_unique($combinations));self::assertCount(4,array_unique($skus));self::assertCount(4,array_unique(array_column($product['variants'],'price')));
    }
}
