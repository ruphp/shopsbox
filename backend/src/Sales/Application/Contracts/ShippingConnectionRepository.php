<?php

declare(strict_types=1);

namespace App\Sales\Application\Contracts;

use App\Sales\Application\Dto\StoredShippingConnection;
use App\Sales\Domain\ShippingMode;

interface ShippingConnectionRepository
{
    public function findForOwner(string $email, string $storeId, ShippingMode $mode): ?StoredShippingConnection;

    public function saveVerified(string $email, string $storeId, ShippingMode $mode, string $encryptedToken, array $providers, string $expectedRevision): void;

    public function markFailed(string $email, string $storeId, ShippingMode $mode, string $expectedRevision, string $code): void;

    public function disconnect(string $email, string $storeId, ShippingMode $mode, string $expectedRevision): void;

    public function claimRequest(string $email, string $storeId, ShippingMode $mode, string $expectedRevision): void;
}
