<?php

declare(strict_types=1);

namespace App\Tenant\Application\Contracts;

interface AppearanceRevisionRepository
{
    public function save(string $storeId, string $tenantId, string $expectedVersion, array $theme, string $action): void;
    public function list(string $storeId, string $tenantId): array;
    public function find(string $storeId, string $tenantId, string $revisionId): ?array;
}
