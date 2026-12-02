<?php

declare(strict_types=1);

namespace App\Sales\Application\Contracts;

use App\Sales\Domain\DeliverySettings;

interface DeliverySettingsRepository
{
    public function findForStore(string $storeId): DeliverySettings;

    public function findForOwner(string $email, string $storeId): ?DeliverySettings;

    public function saveForOwner(string $email, string $storeId, DeliverySettings $settings): bool;
}
