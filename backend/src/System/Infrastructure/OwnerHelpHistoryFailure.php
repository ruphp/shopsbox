<?php

declare(strict_types=1);

namespace App\System\Infrastructure;

use RuntimeException;

final class OwnerHelpHistoryFailure extends RuntimeException
{
    public function __construct(public readonly int $status = 503)
    {
        parent::__construct('История помощи временно недоступна.');
    }
}
