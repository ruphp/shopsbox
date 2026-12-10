<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\UseCase;

use App\Tenant\Application\Contracts\EntityFlusher;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Dto\UpdateStoreSettingsInput;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\UseCase\UpdateStoreSettingsUseCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UpdateStoreSettingsUseCaseTest extends TestCase
{
    #[DataProvider('invalidSettings')]
    public function testValidationMessagesAreRussianWithoutWritingInvalidSettings(array $override, string $field, ?string $expected = null): void
    {
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn(new StoreSettingsView('tenant-id', 'store-id', 'Shop', 'shop', 'shop.test', 'active', 'RUB', 'Asia/Yekaterinburg', null, null, null));
        $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::never())->method('flush');
        $input = new UpdateStoreSettingsInput(...array_replace([
            'ownerEmail' => 'owner@example.test', 'name' => 'Shop', 'publicDescription' => null,
            'contactEmail' => null, 'contactPhone' => null, 'contactCity' => null, 'contactAddress' => null,
            'sellerLegalName' => null, 'sellerInn' => null, 'sellerLegalText' => null, 'deliveryText' => null,
            'paymentText' => null, 'defaultCurrency' => 'RUB', 'timezone' => 'Asia/Yekaterinburg',
        ], $override));
        try { (new UpdateStoreSettingsUseCase($repository, $flusher))->execute($input); self::fail('Invalid settings accepted'); }
        catch (InvalidTenantInput $error) {
            self::assertSame($field, $error->field);
            self::assertMatchesRegularExpression('/[А-Яа-яЁё]/u', $error->getMessage());
            if ($expected !== null) self::assertSame($expected, $error->getMessage());
        }
    }

    public static function invalidSettings(): iterable
    {
        yield 'name' => [['name' => ''], 'name'];
        yield 'description' => [['publicDescription' => str_repeat('a', 1001)], 'public_description'];
        yield 'email' => [['contactEmail' => 'invalid'], 'contact_email'];
        yield 'inn' => [['sellerInn' => '123'], 'seller_inn', 'ИНН продавца должен содержать 10 или 12 цифр.'];
        yield 'currency' => [['defaultCurrency' => '123'], 'default_currency'];
        yield 'timezone' => [['timezone' => 'invalid'], 'timezone'];
        yield 'color' => [['themeSettings' => ['primary_color' => 'invalid']], 'primary_color'];
        yield 'hero-title' => [['themeSettings' => ['hero_title' => str_repeat('a', 121)]], 'hero_title'];
        yield 'hero-text' => [['themeSettings' => ['hero_text' => str_repeat('a', 501)]], 'hero_text'];
    }

    public function testRemovedLegacyTextFieldsDoNotEraseStoredData(): void
    {
        $current = new StoreSettingsView('tenant','store','Shop','shop','shop.test','active','RUB','UTC',null,null,null,deliveryText:'Saved delivery',paymentText:'Saved payment');
        $repository = $this->createMock(StoreRepository::class);$repository->method('findSettingsByOwnerEmail')->willReturn($current);
        $repository->expects(self::once())->method('updateSettingsForOwnerEmail')->willReturnCallback(static function (...$args) use ($current): StoreSettingsView {self::assertSame('Saved delivery',$args[10]);self::assertSame('Saved payment',$args[11]);return $current;});
        $input = new UpdateStoreSettingsInput('owner@example.test','Shop',null,null,null,null,null,null,null,null,null,null,'RUB','UTC');
        (new UpdateStoreSettingsUseCase($repository,$this->createStub(EntityFlusher::class)))->execute($input);
    }
}
