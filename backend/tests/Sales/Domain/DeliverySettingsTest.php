<?php

declare(strict_types=1);

namespace App\Tests\Sales\Domain;

use App\Sales\Domain\DeliverySettings;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeliverySettingsTest extends TestCase
{
    public function testUnknownDeliveryPriceIsNotFree(): void
    {
        $settings = new DeliverySettings();
        $quote = $settings->quote('quote', 'Пермь', 20000);

        self::assertNull($quote->priceMinor);
        self::assertSame('Пермь', $quote->address);
        self::assertSame(['quote'], array_column($settings->options(20000), 'method'));
    }

    public function testPickupUsesConfiguredAddressInsteadOfCustomerInput(): void
    {
        $settings = new DeliverySettings(true, 'Пермь, Ленина 1', '10:00-19:00', 'Вход со двора');
        $quote = $settings->quote('pickup', 'Подмененный адрес', 10000);

        self::assertSame(0, $quote->priceMinor);
        self::assertSame('Пермь, Ленина 1', $quote->address);
        self::assertSame("10:00-19:00\nВход со двора", $quote->instructions);
        self::assertSame($settings->toArray(), DeliverySettings::fromArray($settings->toArray())->toArray());
    }

    #[DataProvider('thresholds')]
    public function testFreeThresholdUsesGoodsOnly(int $goods, int $expected): void
    {
        $settings = new DeliverySettings(courierEnabled: true, courierZone: 'Пермь', courierPriceMinor: 35000, freeFromMinor: 300000);

        self::assertSame($expected, $settings->quote('courier', 'Пермь, Ленина 1', $goods)->priceMinor);
    }

    public static function thresholds(): iterable
    {
        yield [299999, 35000];
        yield [300000, 0];
        yield [300001, 0];
    }

    public function testProgressUsesTheCourierRuleAndCapsAtTheThreshold(): void
    {
        $settings=new DeliverySettings(courierEnabled:true,courierZone:'Пермь',courierPriceMinor:35000,freeFromMinor:300000);
        self::assertSame(['thresholdMinor'=>300000,'remainingMinor'=>60000,'percent'=>80,'zone'=>'Пермь'],$settings->freeDeliveryProgress(240000));
        self::assertSame(1,$settings->freeDeliveryProgress(299999)['remainingMinor']);
        self::assertSame(100,$settings->freeDeliveryProgress(300000)['percent']);
        self::assertSame(0,$settings->freeDeliveryProgress(PHP_INT_MAX)['remainingMinor']);
        self::assertSame(300000,$settings->freeDeliveryProgress(-1)['remainingMinor']);
    }

    public function testProgressDoesNotInventFreeDeliveryForUnconfiguredMethods(): void
    {
        self::assertNull((new DeliverySettings())->freeDeliveryProgress(500000));
        self::assertNull((new DeliverySettings(courierEnabled:true,courierZone:'Пермь',courierPriceMinor:35000))->freeDeliveryProgress(500000));
        self::assertNull((new DeliverySettings(courierEnabled:true,courierZone:'Пермь',freeFromMinor:300000))->freeDeliveryProgress(100000));
        self::assertNull((new DeliverySettings(courierEnabled:true,courierZone:'Пермь',courierPriceMinor:35000,freeFromMinor:0))->freeDeliveryProgress(100000));
    }

    public function testCourierRequiresAddress(): void
    {
        $settings = new DeliverySettings(courierEnabled: true, courierZone: 'Пермь');
        $this->expectException(InvalidArgumentException::class);
        $settings->quote('courier', '', 0);
    }

    public function testDisabledMethodCannotBeChosen(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new DeliverySettings())->quote('courier', 'Пермь, Ленина 1', 0);
    }

    #[DataProvider('invalidConfigurations')]
    public function testRejectsIncompleteOrInvalidConfiguration(array $values): void
    {
        $this->expectException(InvalidArgumentException::class);
        DeliverySettings::fromArray($values);
    }

    public static function invalidConfigurations(): iterable
    {
        yield [['quoteEnabled' => false]];
        yield [['pickupEnabled' => true]];
        yield [['pickupEnabled' => true, 'pickupAddress' => 'Address']];
        yield [['courierEnabled' => true]];
        yield [['courierPriceMinor' => -1]];
        yield [['freeFromMinor' => -1]];
        yield [['courierPriceMinor' => 1000000000]];
        yield [['quoteInstructions' => str_repeat('a', 1001)]];
    }
}
