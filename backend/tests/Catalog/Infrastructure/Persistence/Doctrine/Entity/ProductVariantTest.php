<?php

declare(strict_types=1);

namespace App\Tests\Catalog\Infrastructure\Persistence\Doctrine\Entity;

use App\Catalog\Domain\ProductStatus;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductVariantTest extends TestCase
{
    public function testLegacyAdjustmentBecomesIndependentFinalPrice(): void
    {
        $variant = $this->variant('300.10');
        self::assertSame('350.20', $variant->price());
        $variant->product()->updateDetails(null, 'Fish', 'fish', null, '999.00');
        self::assertSame('350.20', $variant->price());
        $variant->setPrice('125.3');
        self::assertSame('125.30', $variant->price());
        self::assertSame('-873.70', $variant->priceAdjustment());
    }

    public function testZeroPriceAndLegacyNegativePriceClampArePreserved(): void
    {
        $variant = $this->variant('-100.00');
        self::assertSame('0.00', $variant->price());
        $variant->setPrice('0');
        self::assertSame('0.00', $variant->price());
        $variant->setPrice('9999999999.99');
        self::assertSame('9999999999.99', $variant->price());
    }

    #[DataProvider('invalidPrices')]
    public function testInvalidFinalPriceIsRejected(string $price): void
    {
        $variant = $this->variant('0.00');
        $this->expectException(\InvalidArgumentException::class);
        $variant->setPrice($price);
    }

    public static function invalidPrices(): iterable
    {
        foreach (['-1.00', '', '1.001', '1e3', '10000000000.00', 'NaN'] as $price) yield [$price];
    }

    public function testSharedPriceIsInheritedUntilAnExplicitOverrideIncludingZero(): void
    {
        $variant=$this->variant('300.00');
        $product=$variant->product();
        $product->changePricingMode(\App\Catalog\Domain\ProductPricingMode::SHARED);
        $variant->useCommonPrice();
        self::assertNull($variant->ownPrice());
        self::assertSame('50.10',$variant->price());
        $product->updateDetails(null,'Fish','fish',null,'200.00');
        self::assertSame('200.00',$variant->price());
        $variant->setPrice('0');
        self::assertSame('0.00',$variant->price());
        $product->updateDetails(null,'Fish','fish',null,'300.00');
        self::assertSame('0.00',$variant->price());
        $variant->useCommonPrice();
        self::assertSame('300.00',$variant->price());
    }

    public function testIndividualModeCannotInheritAnUnspecifiedPrice(): void
    {
        $variant=$this->variant('0');
        $this->expectException(\InvalidArgumentException::class);
        $variant->useCommonPrice();
    }

    public function testCreatingARealVariantEnablesVariantMode(): void
    {
        $variant=$this->variant('0');
        self::assertTrue($variant->product()->usesVariants());
        self::assertSame(\App\Catalog\Domain\ProductPricingMode::INDIVIDUAL,$variant->product()->pricingMode());
    }

    public function testVisibilityChangePreservesVariantDetailsAndInheritedPrice(): void
    {
        foreach ([false, true] as $shared) {
            $variant = $this->variant('300.00');
            $variant->updateGallery(['media_ids' => ['photo']]);
            if ($shared) {
                $variant->product()->changePricingMode(\App\Catalog\Domain\ProductPricingMode::SHARED);
                $variant->useCommonPrice();
            }
            $details = [$variant->name(), $variant->sku(), $variant->ownPrice(), $variant->priceAdjustment(), $variant->gallerySettings()];
            $variant->setActive(false);
            self::assertFalse($variant->active());
            $variant->setActive(false);
            self::assertSame($details, [$variant->name(), $variant->sku(), $variant->ownPrice(), $variant->priceAdjustment(), $variant->gallerySettings()]);
            $variant->setActive(true);
            self::assertTrue($variant->active());
        }
    }

    private function variant(string $adjustment): ProductVariant
    {
        $tenant = new Tenant('11111111-1111-4111-8111-111111111111', 'Test', 'active', 'test@example.test');
        $store = new Store('22222222-2222-4222-8222-222222222222', $tenant, 'Test', 'test', 'test.shopsbox.local', 'active', 'RUB', 'Asia/Yekaterinburg');
        $product = new Product('33333333-3333-4333-8333-333333333333', $tenant, $store, null, 'Fish', 'fish', null, ProductStatus::ACTIVE, '50.10');
        return new ProductVariant('44444444-4444-4444-8444-444444444444', $tenant, $store, $product, '15 cm', '10001', $adjustment, true);
    }
}
