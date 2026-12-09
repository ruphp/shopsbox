<?php
declare(strict_types=1);
namespace App\Tenant\Application\Service;

final class StoreAnalyticsSettings
{
    public static function normalize(mixed $value): array
    {
        if (!is_array($value)) throw new \DomainException('Проверьте настройки аналитики.');
        $counter = $value['counter'] ?? '';
        $events = $value['events'] ?? false;
        if (!is_string($counter) || ($counter !== '' && !preg_match('/^[1-9][0-9]{0,11}$/D', $counter))) throw new \DomainException('Введите числовой ID счётчика Яндекс Метрики.');
        if (!in_array($events, [true,false,'0','1'], true)) throw new \DomainException('Проверьте настройку событий воронки.');
        return ['counter'=>$counter,'events'=>in_array($events,[true,'1'],true)];
    }
}
