<?php

declare(strict_types=1);

namespace App\Tests\Sales\Application\UseCase;

use App\Sales\Application\Contracts\CheckoutShippingRepository;
use App\Sales\Application\Contracts\CredentialCipher;
use App\Sales\Application\Contracts\ShippingGateway;
use App\Sales\Application\Dto\CartItemView;
use App\Sales\Application\Dto\CartView;
use App\Sales\Application\Dto\StoredShippingConnection;
use App\Sales\Application\Exception\InvalidCheckout;
use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Application\Service\ShippingParcels;
use App\Sales\Application\UseCase\CheckoutShippingUseCase;
use App\Sales\Domain\ShippingMode;
use App\Sales\Domain\ShippingRateRequest;
use App\Storefront\Application\Dto\StorefrontStoreView;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CheckoutShippingUseCaseTest extends TestCase
{
    private function cart(string $currency = 'RUB', int $quantity = 2): CartView
    {
        return new CartView(new StorefrontStoreView('store-a', 'tenant-a', 'Store', 'store', 'store.shopsbox.local', [], $currency),
            [new CartItemView('product:variant', 'product', 'variant', 'Item', 'item', 'Size', null, 10000, $quantity, 10000 * $quantity)], 10000 * $quantity, $currency);
    }

    private function settings(): array
    {
        return ['enabled' => true, 'revision' => 'config-revision', 'fromAddress' => 'Москва, адрес отправителя 1', 'profiles' => [
            'product:variant' => ['kind' => 'physical', 'weightGrams' => 1000, 'lengthCm' => 20, 'widthCm' => 15, 'heightCm' => 10],
        ]];
    }

    private function connection(): StoredShippingConnection
    {
        return new StoredShippingConnection(ShippingMode::Live, 'connection-revision', 'encrypted-token', [['provider' => 'cdek', 'id' => '1']], 'verified', null, null);
    }

    private function rate(array $changes = []): array
    {
        return $changes + ['provider' => 'cdek', 'tariffId' => '123', 'name' => 'Parcel', 'priceMinor' => 35050, 'feesIncluded' => true, 'daysMin' => 2, 'daysMax' => 4, 'deliveryType' => 1, 'pickupTypes' => [1], 'pointIds' => []];
    }

    private function fixture(?array $settings = null, bool $connected = true, array $offers = [], bool $mockRepository = false): array
    {
        $repository = $mockRepository ? $this->createMock(CheckoutShippingRepository::class) : $this->createStub(CheckoutShippingRepository::class);
        $repository->method('settings')->willReturn($settings ?? $this->settings());
        $repository->method('connection')->willReturn($connected ? $this->connection() : null);
        $repository->method('offers')->willReturn($offers);
        $cipher = $this->createStub(CredentialCipher::class);
        $cipher->method('configured')->willReturn(true);
        $cipher->method('decrypt')->willReturn('live-only-test-token');
        $gateway = $this->createMock(ShippingGateway::class);
        $gateway->expects(self::never())->method('demoCredentials');

        return [new CheckoutShippingUseCase($repository, $gateway, $cipher, new ShippingParcels()), $repository, $gateway];
    }

    public function testCalculateUsesServerParcelAndStoresOnlyCompleteQuotes(): void
    {
        [$useCase, $repository, $gateway] = $this->fixture(mockRepository: true);
        $gateway->expects(self::once())->method('calculate')->willReturnCallback(function ($credentials, ShippingRateRequest $request): array {
            self::assertSame(ShippingMode::Live, $credentials->mode);
            self::assertCount(2, $request->places);
            self::assertSame(1000, $request->places[1]['weight']);
            self::assertSame(20000, $request->assessedCostMinor);
            self::assertSame(1, $request->deliveryType);
            return ['partial' => true, 'rates' => [$this->rate(), $this->rate(['feesIncluded' => false]), $this->rate(['deliveryType' => 2]), $this->rate(['pickupTypes' => [2]]), $this->rate(['provider' => 'foreign'])]];
        });
        $repository->expects(self::once())->method('claimRequest')->with('store-a', 'connection-revision');
        $repository->expects(self::once())->method('saveOffers')->willReturnCallback(static function ($store, $session, $cart, $settings, $connection, array $snapshots): void {
            self::assertSame(str_repeat('a', 64), $session);
            self::assertCount(1, $snapshots);
            self::assertSame(35050, $snapshots[0]['priceMinor']);
            self::assertSame(64, strlen($snapshots[0]['id']));
            self::assertStringNotContainsString('live-only-test-token', json_encode($snapshots));
        });
        $result = $useCase->calculate($this->cart(), str_repeat('a', 64), 'Пермь, адрес получателя 2', '', '', '');
        self::assertTrue($result['partial']);
        self::assertCount(1, $result['offers']);
    }

    public function testPointComesFromProviderAndIsSentToCalculator(): void
    {
        [$useCase, $repository, $gateway] = $this->fixture();
        $gateway->expects(self::once())->method('points')->with(self::anything(), 'Пермь', 'cdek')->willReturn([['id' => '42', 'name' => 'Point', 'address' => 'Пермь, адрес пункта 42', 'timetable' => '10-20']]);
        $gateway->expects(self::once())->method('calculate')->willReturnCallback(function ($credentials, ShippingRateRequest $request): array {
            self::assertSame('42', $request->pointOutId);
            self::assertSame('cdek', $request->providerKey);
            self::assertSame('Пермь, адрес пункта 42', $request->toAddress);
            return ['partial' => false, 'rates' => [$this->rate(['deliveryType' => 2, 'pointIds' => ['42']]), $this->rate(['deliveryType' => 2, 'pointIds' => ['43']])]];
        });
        $result = $useCase->calculate($this->cart(), str_repeat('a', 64), 'Forged address is ignored', 'Пермь', 'cdek', '42');
        self::assertCount(1, $result['offers']);
        self::assertSame('42', $result['offers'][0]['point']['id']);
    }

    public function testForeignPointCannotBecomeAnOrderDestination(): void
    {
        [$useCase, , $gateway] = $this->fixture();
        $gateway->method('points')->willReturn([['id' => '42', 'address' => 'Пермь, пункт 42']]);
        $gateway->expects(self::never())->method('calculate');
        $this->expectException(InvalidArgumentException::class);
        $useCase->calculate($this->cart(), str_repeat('a', 64), '', 'Пермь', 'cdek', '999');
    }

    #[DataProvider('unavailableConfigurations')]
    public function testUnavailableSetupCannotCallCarrier(string $scenario): void
    {
        $settings = $this->settings();
        if ($scenario === 'disabled') $settings['enabled'] = false;
        if ($scenario === 'missing-profile') $settings['profiles'] = [];
        [$useCase, , $gateway] = $this->fixture($settings, $scenario !== 'disconnected');
        $gateway->expects(self::never())->method('calculate');
        $this->expectException($scenario === 'missing-profile' ? InvalidArgumentException::class : ShippingUnavailable::class);
        $useCase->calculate($this->cart($scenario === 'currency' ? 'USD' : 'RUB'), str_repeat('a', 64), 'Пермь, адрес 1', '', '', '');
    }

    public static function unavailableConfigurations(): iterable
    {
        foreach (['disabled', 'missing-profile', 'disconnected', 'currency'] as $scenario) yield [$scenario];
    }

    public function testResolveUsesPersistedOfferAndChecksSessionAndCart(): void
    {
        $offer = ['id' => str_repeat('b', 64), 'settingsRevision' => 'config-revision', 'connectionRevision' => 'connection-revision', 'priceMinor' => 35050, 'address' => 'Пермь, пункт 42', 'carrier' => 'cdek', 'tariffName' => 'Parcel'];
        [$useCase, $repository, $gateway] = $this->fixture(offers: [$offer], mockRepository: true);
        $repository->expects(self::once())->method('offers')->with('store-a', str_repeat('a', 64), $this->cart()->signature());
        $gateway->expects(self::never())->method('calculate');
        $resolved = $useCase->resolve($this->cart(), str_repeat('a', 64), str_repeat('b', 64));
        self::assertSame(35050, $resolved->priceMinor);
        self::assertSame($offer, $resolved->shippingSnapshot);
    }

    #[DataProvider('invalidOffers')]
    public function testStaleOrUnknownOfferCannotBeAccepted(string $scenario): void
    {
        $offer = ['id' => str_repeat('b', 64), 'settingsRevision' => 'config-revision', 'connectionRevision' => 'connection-revision'];
        if ($scenario === 'settings') $offer['settingsRevision'] = 'changed';
        if ($scenario === 'connection') $offer['connectionRevision'] = 'changed';
        [$useCase] = $this->fixture(offers: $scenario === 'missing' ? [] : [$offer]);
        $this->expectException(InvalidCheckout::class);
        $useCase->resolve($this->cart(), str_repeat('a', 64), $scenario === 'forged' ? str_repeat('c', 64) : str_repeat('b', 64));
    }

    public static function invalidOffers(): iterable
    {
        foreach (['settings', 'connection', 'missing', 'forged'] as $scenario) yield [$scenario];
    }

    public function testDigitalItemsDoNotAddParcelOrAssessedCost(): void
    {
        $physical = $this->cart();
        $digital = new CartItemView('digital:base', 'digital', null, 'Guide', 'guide', null, null, 20000, 1, 20000);
        $cart = new CartView($physical->store, [...$physical->items, $digital], 40000, 'RUB');
        $profiles = $this->settings()['profiles'] + ['digital:base' => ['kind' => 'digital']];
        $result = (new ShippingParcels())->build($cart, $profiles);
        self::assertCount(2, $result['places']);
        self::assertSame(20000, $result['assessedCostMinor']);
    }

    public function testOversizedQuantityFallsBackToManualDelivery(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ShippingParcels())->build($this->cart(quantity: 51), $this->settings()['profiles']);
    }
}
