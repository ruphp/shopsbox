<?php

declare(strict_types=1);

namespace App\Tests\Sales\Domain;

use App\Sales\Application\Dto\ShippingCredentials;
use App\Sales\Domain\ShippingMode;
use App\Sales\Domain\ShippingRateRequest;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShippingRateRequestTest extends TestCase
{
    public function testFormParserPreservesMinorUnits(): void
    {
        $request = ShippingRateRequest::fromInput([
            'fromAddress' => ShippingRateRequest::DEMO_FROM, 'toAddress' => ShippingRateRequest::DEMO_TO,
            'weightGrams' => '1000', 'lengthCm' => '20', 'widthCm' => '15', 'heightCm' => '10', 'assessedCost' => '123,45',
        ]);
        self::assertSame(12345, $request->assessedCostMinor);
        self::assertSame(1000, $request->weightGrams);
    }

    #[DataProvider('invalidParcels')]
    public function testInvalidMeasuredParcelsAreRejected(int $weight, int $length, int $cost): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ShippingRateRequest(ShippingRateRequest::DEMO_FROM, ShippingRateRequest::DEMO_TO, $weight, $length, 15, 10, $cost);
    }

    public static function invalidParcels(): iterable
    {
        yield [0, 20, 0];
        yield [2000001, 20, 0];
        yield [1000, 0, 0];
        yield [1000, 1001, 0];
        yield [1000, 20, -1];
    }

    public function testCredentialHeaderCannotContainNewlines(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ShippingCredentials(ShippingMode::Live, "secret-token\r\nInjected: value");
    }
}
