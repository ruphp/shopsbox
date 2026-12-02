<?php

declare(strict_types=1);

namespace App\Tests\Sales\Application\UseCase;

use App\Sales\Application\Contracts\CheckoutShippingRepository;
use App\Sales\Application\UseCase\ConfigureCheckoutShippingUseCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigureCheckoutShippingUseCaseTest extends TestCase
{
    private function repository(): CheckoutShippingRepository
    {
        $repo = $this->createMock(CheckoutShippingRepository::class);
        $repo->method('settingsForOwner')->willReturn(['enabled' => false, 'fromAddress' => '', 'revision' => 'current', 'profiles' => []]);
        $repo->method('catalogForOwner')->willReturn([['product_id' => 'own', 'variant_id' => 'size']]);

        return $repo;
    }

    public function testUpdatesOneOwnedVariantAndPreservesOtherSettings(): void
    {
        $repo = $this->repository();
        $repo->expects(self::once())->method('saveForOwner')->with('owner', 'store', 'current', ['enabled' => false, 'fromAddress' => '', 'profiles' => ['own:size' => ['kind' => 'physical', 'weightGrams' => 500, 'lengthCm' => 20, 'widthCm' => 10, 'heightCm' => 5]]]);
        (new ConfigureCheckoutShippingUseCase($repo))->save('owner', 'store', 'RUB', 1,
            ['revision' => 'current', 'action' => 'profile', 'item_key' => 'own:size', 'kind' => 'physical', 'weightGrams' => '500', 'lengthCm' => '20', 'widthCm' => '10', 'heightCm' => '5']);
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidOrStaleSettingsAreNeverWritten(array $input, string $currency): void
    {
        $repo = $this->repository();
        $repo->expects(self::never())->method('saveForOwner');
        $this->expectException(InvalidArgumentException::class);
        (new ConfigureCheckoutShippingUseCase($repo))->save('owner', 'store', $currency, 1, $input + ['revision' => 'current']);
    }

    public static function invalidSettings(): iterable
    {
        yield 'stale' => [['revision' => 'old', 'action' => 'settings', 'enabled' => true, 'fromAddress' => 'Москва, адрес 1'], 'RUB'];
        yield 'address' => [['action' => 'settings', 'enabled' => true, 'fromAddress' => ''], 'RUB'];
        yield 'currency' => [['action' => 'settings', 'enabled' => true, 'fromAddress' => 'Москва, адрес 1'], 'USD'];
        yield 'foreign-item' => [['action' => 'profile', 'item_key' => 'foreign:size', 'kind' => 'digital'], 'RUB'];
        yield 'variant-required' => [['action' => 'profile', 'item_key' => 'own:base', 'kind' => 'digital'], 'RUB'];
        yield 'unknown-action' => [['action' => 'invalid'], 'RUB'];
    }
}
