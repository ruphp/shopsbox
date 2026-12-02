<?php

declare(strict_types=1);

namespace App\Sales\Application\Exception;

use RuntimeException;

final class ShippingUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
