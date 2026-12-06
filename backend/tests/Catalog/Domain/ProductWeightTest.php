<?php
declare(strict_types=1);
namespace App\Tests\Catalog\Domain;
use App\Catalog\Domain\ProductWeight;
use PHPUnit\Framework\TestCase;
final class ProductWeightTest extends TestCase
{
    public function testEmptyIsNotZero(): void
    {
        $weight = ProductWeight::fromInput('', 'kg');
        self::assertNull($weight->value);
        self::assertSame('g', $weight->unit);
        self::assertNull($weight->label());
    }
    public function testDecimalCommaAndChosenUnit(): void
    {
        $weight = ProductWeight::fromInput(' 0,25 ', 'kg');
        self::assertSame('0.250', $weight->value);
        self::assertSame('0.25 кг', $weight->label());
        self::assertSame('250 г', ProductWeight::fromInput('250')->label());
        self::assertSame('0.001 г', ProductWeight::fromInput('0.001')->label());
    }
    public function testInvalidWeightsAreRejected(): void
    {
        foreach (['0', '-1', 'NaN', '1e3', '0.0001', '1000000000', '1 кг', '<script>'] as $value) {
            try { ProductWeight::fromInput($value); self::fail('Invalid weight accepted: '.$value); }
            catch (\InvalidArgumentException) { self::assertTrue(true); }
        }
    }
    public function testUnknownUnitsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductWeight::fromInput('250', 'lb');
    }
}
