<?php
declare(strict_types=1);
namespace App\Tests\Storefront\Application\UseCase;
use App\Storefront\Application\Dto\CatalogCriteria;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
final class CatalogCriteriaTest extends TestCase
{
    public function testIntegerPricesCanonicalParametersAndFeatureGates(): void
    {
        $criteria=CatalogCriteria::fromArray(['q'=>' Розы ','min'=>'0010,05','max'=>'1200','available'=>'1','sort'=>'price_asc']);
        self::assertSame(1005,$criteria->minimum);self::assertSame('10.05',$criteria->minimumInput());self::assertSame('1200.00',$criteria->maximumInput());self::assertTrue($criteria->filtersActive());
        self::assertSame('?q=%D0%A0%D0%BE%D0%B7%D1%8B&min=10.05&max=1200.00&available=1&sort=price_asc&page=2',$criteria->queryString(2));
        self::assertTrue($criteria->allowed([])->isDefault());self::assertSame('Розы',$criteria->allowed(['search_enabled'=>true])->search);self::assertNull($criteria->allowed(['search_enabled'=>true])->minimum);
        self::assertFalse((new CatalogCriteria(sort:'name'))->filtersActive());self::assertSame('?page=3',(new CatalogCriteria())->queryString(3));self::assertSame('',CatalogCriteria::fromArray(['q'=>'','min'=>'','max'=>'','sort'=>'newest'])->queryString());
    }
    #[DataProvider('invalid')]
    public function testMalformedParametersAreRejected(array $input): void{$this->expectException(\InvalidArgumentException::class);CatalogCriteria::fromArray($input);}
    public static function invalid(): iterable
    {
        yield [['q'=>[]]];yield [['q'=>str_repeat('я',101)]];yield [['q'=>"\0rose"]];yield [['q'=>"bad\xff"]];yield [['min'=>'-1']];yield [['min'=>'1e2']];yield [['max'=>[]]];yield [['max'=>'100.001']];yield [['min'=>'20','max'=>'10']];yield [['available'=>'yes']];yield [['sort'=>'price;DROP TABLE products']];
    }
}
