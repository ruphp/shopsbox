<?php
declare(strict_types=1);
namespace App\Tests\Storefront;
use App\Storefront\Application\Dto\StorefrontProductView;
use App\Storefront\Application\Dto\StorefrontProductVariantView;
use PHPUnit\Framework\TestCase;
final class ProductPriceRangeTest extends TestCase
{
    public function testVariantPricesDoNotAdvertiseUnavailableBasePrice(): void
    {
        $variants=[new StorefrontProductVariantView('a','Old','A','300.00',[]),new StorefrontProductVariantView('b','Fresh','B','100.00',[])];
        $product=new StorefrontProductView('p','s','Tea','tea',null,variants:$variants,price:'50.00');
        self::assertSame(['min'=>150.0,'max'=>350.0],$product->priceRange());
    }
    public function testActualZeroAdjustmentVariantEnablesBasePriceAndDiscountNeverGoesNegative(): void
    {
        $variants=[new StorefrontProductVariantView('a','Base','A','0.00',[]),new StorefrontProductVariantView('b','Discount','B','-100.00',[])];
        $product=new StorefrontProductView('p','s','Tea','tea',null,variants:$variants,price:'50.00');
        self::assertEquals(['min'=>0,'max'=>50],$product->priceRange());
        self::assertSame(['min'=>50.0,'max'=>50.0],(new StorefrontProductView('p','s','Tea','tea',null,price:'50.00'))->priceRange());
    }

    public function testIndependentPriceDoesNotFollowParentOrLegacyAdjustment(): void
    {
        $variants=[new StorefrontProductVariantView('a','Small','A','300.00',[],price:'150.00'),new StorefrontProductVariantView('b','Large','B','100.00',[],price:'350.00')];
        $product=new StorefrontProductView('p','s','Fish','fish',null,variants:$variants,price:'999.00');
        self::assertSame(['min'=>150.0,'max'=>350.0],$product->priceRange());
    }

    public function testNoActiveVariantsDoesNotAdvertiseAParentPrice(): void
    {
        $product=new StorefrontProductView('p','s','Fish','fish',null,price:'100.00',usesVariants:true);
        self::assertTrue($product->hasVariants());
        self::assertSame(['min'=>null,'max'=>null],$product->priceRange());
    }
}
