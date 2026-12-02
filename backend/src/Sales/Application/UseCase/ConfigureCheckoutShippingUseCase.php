<?php

declare(strict_types=1);

namespace App\Sales\Application\UseCase;

use App\Sales\Application\Contracts\CheckoutShippingRepository;
use App\Sales\Domain\ShippingItemProfile;
use InvalidArgumentException;

final readonly class ConfigureCheckoutShippingUseCase
{
    public function __construct(private CheckoutShippingRepository $repository)
    {
    }

    public function show(string $email, string $storeId, int $page): array
    {
        return ['values' => $this->repository->settingsForOwner($email, $storeId), 'rows' => $this->repository->catalogForOwner($email, $storeId, $page)];
    }

    public function save(string $email, string $storeId, string $currency, int $page, array $input): void
    {
        $current = $this->show($email, $storeId, $page);
        $configuration = $current['values'];
        $revision = $configuration['revision'];
        if (($input['revision'] ?? '') !== $revision) {
            throw new InvalidArgumentException('Настройки уже изменены. Обновите страницу.');
        }
        unset($configuration['revision']);
        if (($input['action'] ?? '') === 'settings') {
            $configuration['fromAddress'] = trim((string) ($input['fromAddress'] ?? ''));
            $configuration['enabled'] = ($input['enabled'] ?? false) === true;
            if (mb_strlen($configuration['fromAddress']) > 500 || ($configuration['enabled'] && mb_strlen($configuration['fromAddress']) < 8)) {
                throw new InvalidArgumentException('Укажите полный адрес отправления, от 8 до 500 символов.');
            }
            if ($configuration['enabled'] && $currency !== 'RUB') {
                throw new InvalidArgumentException('Расчет ApiShip доступен только для рублевого магазина.');
            }
        } elseif (($input['action'] ?? '') === 'profile') {
            $key = (string) ($input['item_key'] ?? '');
            $keys = array_map(static fn (array $row): string => $row['product_id'] . ':' . ($row['variant_id'] ?? 'base'), array_slice($current['rows'], 0, 20));
            if (!in_array($key, $keys, true)) {
                throw new InvalidArgumentException('Товар или вариант недоступен на этой странице.');
            }
            $configuration['profiles'][$key] = ShippingItemProfile::fromArray($input)->toArray();
        } else {
            throw new InvalidArgumentException('Неизвестное действие.');
        }
        $this->repository->saveForOwner($email, $storeId, $revision, $configuration);
    }
}
