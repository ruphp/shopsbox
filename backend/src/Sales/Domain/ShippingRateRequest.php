<?php

declare(strict_types=1);

namespace App\Sales\Domain;

use InvalidArgumentException;

final readonly class ShippingRateRequest
{
    public const DEMO_FROM = 'Москва, Ленинградский проспект, 27';
    public const DEMO_TO = 'Москва, Ленинградский проспект, 37';

    public static function fromInput(array $values): self
    {
        $numbers = [];
        foreach (['weightGrams', 'lengthCm', 'widthCm', 'heightCm'] as $field) {
            if (!preg_match('/^\d{1,7}$/D', (string) ($values[$field] ?? ''))) {
                throw new InvalidArgumentException('Вес и размеры должны быть положительными целыми числами.');
            }
            $numbers[$field] = (int) $values[$field];
        }
        $cost = str_replace(',', '.', trim((string) ($values['assessedCost'] ?? '')));
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $cost)) {
            throw new InvalidArgumentException('Укажите объявленную стоимость в рублях, не более двух знаков после запятой.');
        }
        [$major, $minor] = array_pad(explode('.', $cost), 2, '');

        return new self(
            trim((string) ($values['fromAddress'] ?? '')), trim((string) ($values['toAddress'] ?? '')),
            $numbers['weightGrams'], $numbers['lengthCm'], $numbers['widthCm'], $numbers['heightCm'],
            (int) $major * 100 + (int) str_pad($minor, 2, '0'),
        );
    }

    public function __construct(
        public string $fromAddress,
        public string $toAddress,
        public int $weightGrams,
        public int $lengthCm,
        public int $widthCm,
        public int $heightCm,
        public int $assessedCostMinor,
    ) {
        foreach ([$fromAddress, $toAddress] as $address) {
            if (mb_strlen(trim($address)) < 8 || mb_strlen($address) > 500) {
                throw new InvalidArgumentException('Укажите полный адрес отправления и получения, от 8 до 500 символов.');
            }
        }
        if ($weightGrams < 1 || $weightGrams > 2000000 || min($lengthCm, $widthCm, $heightCm) < 1 || max($lengthCm, $widthCm, $heightCm) > 1000) {
            throw new InvalidArgumentException('Укажите фактический вес в граммах и размеры упакованного отправления в сантиметрах.');
        }
        if ($assessedCostMinor < 0 || $assessedCostMinor > 999999999) {
            throw new InvalidArgumentException('Укажите корректную объявленную стоимость.');
        }
    }
}
