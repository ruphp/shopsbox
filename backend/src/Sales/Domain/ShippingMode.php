<?php

declare(strict_types=1);

namespace App\Sales\Domain;

enum ShippingMode: string
{
    case Test = 'test';
    case Live = 'live';
}
