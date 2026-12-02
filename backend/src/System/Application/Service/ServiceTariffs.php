<?php

declare(strict_types=1);

namespace App\System\Application\Service;

final readonly class ServiceTariffs
{
    /** @return array<string, array{title: string, price: string, period: string}> */
    public function all(): array
    {
        return [
            'free' => ['title' => 'Пробный', 'price' => '0 ₽', 'period' => 'на 10 дней'],
            'start' => ['title' => 'Старт', 'price' => '390 ₽', 'period' => 'в месяц'],
            'business' => ['title' => 'Бизнес', 'price' => '990 ₽', 'period' => 'в месяц'],
        ];
    }
}
