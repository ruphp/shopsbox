<?php

declare(strict_types=1);

namespace App\Sales\Application\Dto;

final readonly class ChangeOrderStatusInput
{
    public function __construct(
        public string $ownerEmail,
        public string $storeId,
        public string $orderId,
        public string $expectedStatus,
        public string $targetStatus,
        public string $note,
    ) {
    }
}
