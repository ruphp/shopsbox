<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

use InvalidArgumentException;

final readonly class ProductWeight
{
    private function __construct(public ?string $value, public string $unit) {}

    public static function fromInput(?string $value, string $unit = 'g'): self
    {
        if (!in_array($unit, ['g', 'kg'], true)) {
            throw new InvalidArgumentException('Выберите единицу веса: г или кг.');
        }
        $value = str_replace(',', '.', trim((string) $value));
        if ($value === '') return new self(null, 'g');
        if (!preg_match('/^\d{1,9}(?:\.\d{1,3})?$/D', $value)) {
            throw new InvalidArgumentException('Укажите вес положительным числом, не более трёх знаков после запятой.');
        }
        [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $normalized = (ltrim($integer, '0') ?: '0').'.'.str_pad($fraction, 3, '0');
        if ($normalized === '0.000') throw new InvalidArgumentException('Вес должен быть больше нуля. Если он неизвестен, оставьте поле пустым.');
        return new self($normalized, $unit);
    }

    public function label(): ?string
    {
        return $this->value === null ? null : rtrim(rtrim($this->value, '0'), '.').' '.($this->unit === 'kg' ? 'кг' : 'г');
    }
}
