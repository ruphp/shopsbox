<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

final class ProductCountLimit
{
    public const FREE = 50;

    public static function forPlan(string $plan, ?\DateTimeImmutable $expiresAt, ?\DateTimeImmutable $now = null): ?int
    {
        $now ??= new \DateTimeImmutable();
        if ($expiresAt !== null && $expiresAt <= $now) return self::FREE;
        return in_array($plan, ['start', 'business'], true) ? null : self::FREE;
    }
}
