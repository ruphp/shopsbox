<?php

declare(strict_types=1);

namespace App\Sales\Application\Contracts;

use App\Sales\Application\Dto\StoredShippingConnection;

interface CheckoutShippingRepository
{
    public function settings(string $storeId): array;
    public function settingsForOwner(string $email, string $storeId): array;
    public function catalogForOwner(string $email, string $storeId, int $page): array;
    public function saveForOwner(string $email, string $storeId, string $revision, array $configuration): void;
    public function connection(string $storeId): ?StoredShippingConnection;
    public function claimRequest(string $storeId, string $connectionRevision): void;
    public function saveOffers(string $storeId, string $sessionHash, string $cartSignature, string $settingsRevision, string $connectionRevision, array $snapshots): void;
    public function offers(string $storeId, string $sessionHash, string $cartSignature): array;
}
