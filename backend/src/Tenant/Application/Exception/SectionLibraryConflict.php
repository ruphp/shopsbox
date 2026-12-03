<?php

declare(strict_types=1);

namespace App\Tenant\Application\Exception;

final class SectionLibraryConflict extends \InvalidArgumentException
{
    public function __construct() { parent::__construct('Секция в библиотеке уже изменена или удалена. Обновите список.'); }
}
