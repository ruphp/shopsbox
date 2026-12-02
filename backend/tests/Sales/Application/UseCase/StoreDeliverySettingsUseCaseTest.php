<?php

declare(strict_types=1);

namespace App\Tests\Sales\Application\UseCase;

use App\Sales\Application\Contracts\DeliverySettingsRepository;
use App\Sales\Application\UseCase\StoreDeliverySettingsUseCase;
use App\Sales\Domain\DeliverySettings;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StoreDeliverySettingsUseCaseTest extends TestCase
{
    public function testParsesMinorUnitsWithoutFloatRounding(): void
    {
        $repository = $this->createMock(DeliverySettingsRepository::class);
        $repository->expects(self::once())->method('saveForOwner')->with(
            'owner@example.test', 'store-id',
            self::callback(static fn (DeliverySettings $settings): bool => $settings->courierPriceMinor === 12345 && $settings->freeFromMinor === 100001),
        )->willReturn(true);

        (new StoreDeliverySettingsUseCase($repository))->save('owner@example.test', 'store-id', ['courierPrice' => '123,45', 'freeFrom' => '1000.01']);
    }

    #[DataProvider('invalidAmounts')]
    public function testRejectsInvalidAmountsBeforeSaving(string $amount): void
    {
        $repository = $this->createMock(DeliverySettingsRepository::class);
        $repository->expects(self::never())->method('saveForOwner');
        $this->expectException(InvalidArgumentException::class);
        (new StoreDeliverySettingsUseCase($repository))->save('owner@example.test', 'store-id', ['courierPrice' => $amount]);
    }

    public static function invalidAmounts(): iterable
    {
        foreach (['-1', '1.234', 'NaN', '1e3', '10000000', ''] as $amount) {
            yield [$amount];
        }
    }

    public function testMissingScopedAccessCannotSave(): void
    {
        $repository = $this->createStub(DeliverySettingsRepository::class);
        $repository->method('saveForOwner')->willReturn(false);
        $this->expectException(StoreSettingsAccessDenied::class);
        (new StoreDeliverySettingsUseCase($repository))->save('owner@example.test', 'foreign-store', []);
    }
}
