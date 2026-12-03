<?php

declare(strict_types=1);

namespace App\Tenant\Application\Exception;

final class AppearanceConflict extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Оформление изменено в другой вкладке. Сохранение остановлено, чтобы не затереть новую версию.');
    }
}
