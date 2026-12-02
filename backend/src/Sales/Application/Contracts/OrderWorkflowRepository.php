<?php

declare(strict_types=1);

namespace App\Sales\Application\Contracts;

use App\Sales\Domain\OrderStatus;

interface OrderWorkflowRepository
{
    public function changeStatusForOwner(
        string $ownerEmail,
        string $storeId,
        string $orderId,
        OrderStatus $expectedStatus,
        OrderStatus $targetStatus,
        ?string $note,
    ): bool;
}
