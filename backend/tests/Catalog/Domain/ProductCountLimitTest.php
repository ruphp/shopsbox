<?php

declare(strict_types=1);

namespace App\Tests\Catalog\Domain;

use App\Catalog\Domain\ProductCountLimit;
use PHPUnit\Framework\TestCase;

final class ProductCountLimitTest extends TestCase
{
    public function testFreeTrialAndUnknownPlansHaveFiftyProducts(): void
    {
        foreach (['free', 'trial', '', 'unknown'] as $plan) {
            self::assertSame(50, ProductCountLimit::forPlan($plan, null));
        }
    }

    public function testActivePaidPlansKeepTheirExistingUnlimitedProductCount(): void
    {
        $now = new \DateTimeImmutable('2026-12-09T12:00:00Z');
        foreach (['start', 'business'] as $plan) {
            self::assertNull(ProductCountLimit::forPlan($plan, null, $now));
            self::assertNull(ProductCountLimit::forPlan($plan, $now->modify('+1 second'), $now));
            self::assertSame(50, ProductCountLimit::forPlan($plan, $now, $now));
            self::assertSame(50, ProductCountLimit::forPlan($plan, $now->modify('-1 second'), $now));
        }
    }
}
