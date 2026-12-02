<?php

declare(strict_types=1);

namespace App\Sales\Application\UseCase;

use App\Sales\Application\Contracts\DeliverySettingsRepository;
use App\Sales\Domain\DeliverySettings;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use InvalidArgumentException;

final readonly class StoreDeliverySettingsUseCase
{
    public function __construct(private DeliverySettingsRepository $settings)
    {
    }

    public function show(string $email, string $storeId): DeliverySettings
    {
        return $this->settings->findForOwner($email, $storeId)
            ?? throw new StoreSettingsAccessDenied('Настройки доставки недоступны.');
    }

    public function save(string $email, string $storeId, array $values): void
    {
        $values['courierPriceMinor'] = $this->amount((string) ($values['courierPrice'] ?? '0'));
        $threshold = trim((string) ($values['freeFrom'] ?? ''));
        $values['freeFromMinor'] = $threshold === '' ? null : $this->amount($threshold);
        $settings = DeliverySettings::fromArray($values);
        if (!$this->settings->saveForOwner($email, $storeId, $settings)) {
            throw new StoreSettingsAccessDenied('Настройки доставки недоступны.');
        }
    }

    private function amount(string $amount): int
    {
        $amount = str_replace(',', '.', trim($amount));
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $amount)) {
            throw new InvalidArgumentException('Укажите сумму от 0 до 9999999,99, не более двух знаков после запятой.');
        }
        [$major, $minor] = array_pad(explode('.', $amount), 2, '');

        return (int) $major * 100 + (int) str_pad($minor, 2, '0');
    }
}
