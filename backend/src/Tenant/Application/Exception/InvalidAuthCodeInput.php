<?php

declare(strict_types=1);

namespace App\Tenant\Application\Exception;

use DateTimeImmutable;
use RuntimeException;

final class InvalidAuthCodeInput extends RuntimeException
{
    public function __construct(
        public readonly string $field,
        string $message,
        public readonly ?DateTimeImmutable $activeCodeExpiresAt = null,
    ) {
        parent::__construct($message);
    }

    public static function forField(string $field, string $message): self
    {
        return new self($field, $message);
    }

    public static function alreadySent(string $field, DateTimeImmutable $expiresAt): self
    {
        return new self($field, 'Код уже отправлен. Введите его или дождитесь окончания срока действия.', $expiresAt);
    }
}
