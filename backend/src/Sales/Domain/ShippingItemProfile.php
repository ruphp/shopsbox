<?php

declare(strict_types=1);

namespace App\Sales\Domain;

use InvalidArgumentException;

final readonly class ShippingItemProfile
{
    public function __construct(
        public string $kind,
        public int $weightGrams = 0,
        public int $lengthCm = 0,
        public int $widthCm = 0,
        public int $heightCm = 0,
    ) {
        if (!in_array($kind, ['physical', 'digital', 'unset'], true)) {
            throw new InvalidArgumentException('Выберите тип товара.');
        }
        if ($kind === 'physical' && ($weightGrams < 1 || $weightGrams > 2000000 || min($lengthCm, $widthCm, $heightCm) < 1 || max($lengthCm, $widthCm, $heightCm) > 1000)) {
            throw new InvalidArgumentException('Укажите вес с упаковкой от 1 до 2000000 г и размеры от 1 до 1000 см.');
        }
    }

    public static function fromArray(array $data): self
    {
        $kind = (string) ($data['kind'] ?? 'unset');
        $numbers = [];
        foreach (['weightGrams', 'lengthCm', 'widthCm', 'heightCm'] as $key) {
            $value = $data[$key] ?? 0;
            if ($kind === 'physical' && (!is_scalar($value) || !preg_match('/^\d{1,7}$/D', (string) $value))) {
                throw new InvalidArgumentException('Вес и размеры должны быть целыми положительными числами.');
            }
            $numbers[] = $kind === 'physical' ? (int) $value : 0;
        }

        return new self($kind, ...$numbers);
    }

    public function place(): array
    {
        return ['weight' => $this->weightGrams, 'length' => $this->lengthCm, 'width' => $this->widthCm, 'height' => $this->heightCm];
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
