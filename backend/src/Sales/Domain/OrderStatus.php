<?php

declare(strict_types=1);

namespace App\Sales\Domain;

enum OrderStatus: string
{
    case New = 'new';
    case Confirmed = 'confirmed';
    case Processing = 'processing';
    case ReadyForPickup = 'ready_for_pickup';
    case Shipped = 'shipped';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Новый',
            self::Confirmed => 'Подтвержден',
            self::Processing => 'Собирается',
            self::ReadyForPickup => 'Готов к выдаче',
            self::Shipped => 'Отправлен',
            self::Completed => 'Завершен',
            self::Cancelled => 'Отменен',
        };
    }

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::New => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Processing, self::Cancelled],
            self::Processing => [self::ReadyForPickup, self::Shipped, self::Cancelled],
            self::ReadyForPickup => [self::Completed, self::Cancelled],
            self::Shipped => [self::Completed],
            self::Completed, self::Cancelled => [],
        };
    }
}
