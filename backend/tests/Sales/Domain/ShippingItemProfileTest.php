<?php

declare(strict_types=1);

namespace App\Tests\Sales\Domain;

use App\Sales\Domain\ShippingItemProfile;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShippingItemProfileTest extends TestCase
{
    #[DataProvider('invalidProfiles')]
    public function testInvalidPhysicalProfileCannotBeSaved(array $changes): void
    {
        $this->expectException(InvalidArgumentException::class);
        ShippingItemProfile::fromArray($changes + ['kind' => 'physical', 'weightGrams' => '1000', 'lengthCm' => '20', 'widthCm' => '10', 'heightCm' => '5']);
    }

    public static function invalidProfiles(): iterable
    {
        yield [['kind' => 'other']];
        yield [['weightGrams' => '1.5']];
        yield [['weightGrams' => '0']];
        yield [['lengthCm' => '-1']];
        yield [['widthCm' => '1001']];
        yield [['heightCm' => '1e3']];
    }

    public function testDigitalProfileDoesNotKeepObsoleteDimensions(): void
    {
        self::assertSame(['kind' => 'digital', 'weightGrams' => 0, 'lengthCm' => 0, 'widthCm' => 0, 'heightCm' => 0], ShippingItemProfile::fromArray(['kind' => 'digital', 'weightGrams' => '999'])->toArray());
    }
}
