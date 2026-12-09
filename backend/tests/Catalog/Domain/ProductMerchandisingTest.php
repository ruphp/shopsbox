<?php
declare(strict_types=1);
namespace App\Tests\Catalog\Domain;
use App\Catalog\Domain\ProductMerchandising;
use App\Storefront\Application\Dto\StorefrontProductView;
use PHPUnit\Framework\TestCase;
final class ProductMerchandisingTest extends TestCase
{
    public function testNormalizationAndNoInventedDiscount(): void
    {
        $settings = ProductMerchandising::normalize(['badge'=>'new','previous_price'=>'001200,5']);
        self::assertSame('1200.50', $settings['previous_price']);
        $simple = new StorefrontProductView('a','s','Test','test',null,price:'1000.00',merchandising:$settings);
        self::assertSame('1200.50',$simple->previousPrice()); self::assertSame('Новинка',$simple->badge());
        self::assertNull((new StorefrontProductView('a','s','Test','test',null,price:'1300.00',merchandising:$settings))->previousPrice());
        self::assertNull((new StorefrontProductView('a','s','Test','test',null,price:'1000.00',usesVariants:true,merchandising:$settings))->previousPrice());
    }
    public function testInvalidValuesRejected(): void
    {
        foreach ([['badge'=>'<script>'],['previous_price'=>['5']],['previous_price'=>'-1'],['previous_price'=>'0'],['related_ids'=>['foreign']],['related_ids'=>array_fill(0,7,'bad')]] as $input) {
            try { ProductMerchandising::normalize($input); self::fail('Invalid input accepted'); } catch (\DomainException) { self::assertTrue(true); }
        }
    }
}
