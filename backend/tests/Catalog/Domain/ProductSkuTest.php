<?php
declare(strict_types=1);
namespace App\Tests\Catalog\Domain;
use App\Catalog\Domain\ProductSku;
use PHPUnit\Framework\TestCase;
final class ProductSkuTest extends TestCase
{
    public function testBlankRequiresStoreScopedAllocation(): void
    {
        self::assertNull(ProductSku::fromInput(null));
        self::assertNull(ProductSku::fromInput(''));
    }
    public function testManualArticleIsPreserved(): void { self::assertSame('CHAY-250',ProductSku::fromInput(' CHAY-250 ')); }
    public function testControlCharactersAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);ProductSku::fromInput("ABC\n123");
    }
    public function testLongArticleIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);ProductSku::fromInput(str_repeat('A',121));
    }
}
