<?php

declare(strict_types=1);

namespace App\Sales\Application\Dto;

final readonly class OrderStatusChangeView
{
    public function __construct(
        public string $fromLabel,
        public string $toLabel,
        public string $actorName,
        public ?string $note,
        public string $createdAt,
    ) {
    }
}
