<?php
declare(strict_types=1);
namespace App\Tests\Catalog\Application\Service;

use App\Catalog\Application\Service\ProductSlug;
use PHPUnit\Framework\TestCase;

final class ProductSlugTest extends TestCase
{
    public function testRussianNamesAndFallback(): void
    {
        self::assertSame('kitayskiy-chay',ProductSlug::fromName('Китайский чай'));
        self::assertSame('yolka-chay-1',ProductSlug::fromName('Ёлка & Чай №1'));
        self::assertSame('creme-brulee',ProductSlug::fromName('Crème brûlée'));
        self::assertSame('product',ProductSlug::fromName('---'));
        self::assertLessThanOrEqual(120,strlen(ProductSlug::fromName(str_repeat('Щ',100))));
        self::assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/',ProductSlug::fromName(str_repeat('Щ',100)));
    }
}
