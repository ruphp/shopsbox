<?php

declare(strict_types=1);

namespace App\Sales\Domain;

use InvalidArgumentException;

final readonly class DeliverySettings
{
    public function __construct(
        public bool $pickupEnabled = false,
        public string $pickupAddress = '',
        public string $pickupHours = '',
        public string $pickupInstructions = '',
        public bool $courierEnabled = false,
        public string $courierZone = '',
        public int $courierPriceMinor = 0,
        public ?int $freeFromMinor = null,
        public bool $quoteEnabled = true,
        public string $quoteInstructions = '',
    ) {
        if (!$pickupEnabled && !$courierEnabled && !$quoteEnabled) {
            throw new InvalidArgumentException('Включите хотя бы один способ получения.');
        }
        if ($pickupEnabled && (trim($pickupAddress) === '' || trim($pickupHours) === '')) {
            throw new InvalidArgumentException('Укажите адрес и часы самовывоза.');
        }
        if ($courierEnabled && trim($courierZone) === '') {
            throw new InvalidArgumentException('Укажите территорию работы собственного курьера.');
        }
        if ($courierPriceMinor < 0 || $courierPriceMinor > 999999999 || ($freeFromMinor !== null && ($freeFromMinor < 0 || $freeFromMinor > 999999999))) {
            throw new InvalidArgumentException('Укажите корректную стоимость и порог бесплатной доставки.');
        }
        foreach ([$pickupAddress, $pickupHours, $pickupInstructions, $courierZone, $quoteInstructions] as $text) {
            if (mb_strlen($text) > 1000) {
                throw new InvalidArgumentException('Каждое условие доставки должно быть не длиннее 1000 символов.');
            }
        }
    }

    /** @return list<DeliveryQuote> */
    public function options(int $itemsTotalMinor): array
    {
        $options = [];
        if ($this->pickupEnabled) {
            $options[] = new DeliveryQuote('pickup', 'Самовывоз', 0, $this->pickupAddress, trim($this->pickupHours . "\n" . $this->pickupInstructions));
        }
        if ($this->courierEnabled) {
            $price = $this->freeFromMinor !== null && $itemsTotalMinor >= $this->freeFromMinor ? 0 : $this->courierPriceMinor;
            $options[] = new DeliveryQuote('courier', 'Курьер магазина', $price, '', $this->courierZone);
        }
        if ($this->quoteEnabled) {
            $options[] = new DeliveryQuote('quote', 'По согласованию с магазином', null, '', $this->quoteInstructions);
        }

        return $options;
    }

    public function quote(string $method, string $address, int $itemsTotalMinor): DeliveryQuote
    {
        $address = trim($address);
        if (mb_strlen($address) > 1000) {
            throw new InvalidArgumentException('Адрес должен быть не длиннее 1000 символов.');
        }
        foreach ($this->options($itemsTotalMinor) as $option) {
            if ($option->method !== $method) {
                continue;
            }
            if ($method === 'courier' && mb_strlen($address) < 8) {
                throw new InvalidArgumentException('Укажите полный адрес доставки. Адрес должен находиться в указанной зоне работы курьера.');
            }

            return new DeliveryQuote($method, $option->label, $option->priceMinor, $method === 'pickup' ? $option->address : $address, $option->instructions);
        }

        throw new InvalidArgumentException('Этот способ получения недоступен. Обновите корзину.');
    }

    public function freeDeliveryProgress(int $itemsTotalMinor): ?array
    {
        if (!$this->courierEnabled || $this->courierPriceMinor === 0 || $this->freeFromMinor === null || $this->freeFromMinor < 1) return null;
        $subtotal = max(0, $itemsTotalMinor);
        return [
            'thresholdMinor' => $this->freeFromMinor,
            'remainingMinor' => max(0, $this->freeFromMinor - $subtotal),
            'percent' => $subtotal >= $this->freeFromMinor ? 100 : intdiv($subtotal * 100, $this->freeFromMinor),
            'zone' => $this->courierZone,
        ];
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public static function fromArray(array $values): self
    {
        return new self(
            pickupEnabled: (bool) ($values['pickupEnabled'] ?? false),
            pickupAddress: (string) ($values['pickupAddress'] ?? ''),
            pickupHours: (string) ($values['pickupHours'] ?? ''),
            pickupInstructions: (string) ($values['pickupInstructions'] ?? ''),
            courierEnabled: (bool) ($values['courierEnabled'] ?? false),
            courierZone: (string) ($values['courierZone'] ?? ''),
            courierPriceMinor: (int) ($values['courierPriceMinor'] ?? 0),
            freeFromMinor: isset($values['freeFromMinor']) ? (int) $values['freeFromMinor'] : null,
            quoteEnabled: (bool) ($values['quoteEnabled'] ?? true),
            quoteInstructions: (string) ($values['quoteInstructions'] ?? ''),
        );
    }
}
