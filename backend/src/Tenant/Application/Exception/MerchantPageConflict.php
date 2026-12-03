<?php

declare(strict_types=1);

namespace App\Tenant\Application\Exception;

final class MerchantPageConflict extends \InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct('Страница уже изменена в другом окне. Обновите ее перед сохранением.');
    }
}
