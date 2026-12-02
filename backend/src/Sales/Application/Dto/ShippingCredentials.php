<?php

declare(strict_types=1);

namespace App\Sales\Application\Dto;

use App\Sales\Domain\ShippingMode;
use InvalidArgumentException;
use SensitiveParameter;

final readonly class ShippingCredentials
{
    private string $token;

    public function __construct(public ShippingMode $mode, #[SensitiveParameter] string $token)
    {
        if (!preg_match('/^[\x21-\x7E]{8,2048}$/D', $token)) {
            throw new InvalidArgumentException('Укажите корректный токен API без пробелов и переносов строк.');
        }
        $this->token = $token;
    }

    public function token(): string
    {
        return $this->token;
    }

    public function __debugInfo(): array
    {
        return ['mode' => $this->mode->value, 'token' => '[redacted]'];
    }
}
