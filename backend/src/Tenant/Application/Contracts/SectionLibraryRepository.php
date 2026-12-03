<?php

declare(strict_types=1);

namespace App\Tenant\Application\Contracts;

interface SectionLibraryRepository
{
    public function listing(string $storeId, string $tenantId): array;
    public function find(string $storeId, string $tenantId, string $id): ?array;
    public function create(string $storeId, string $tenantId, string $name, array $section): array;
    public function rename(string $storeId, string $tenantId, string $id, string $revision, string $name): void;
    public function delete(string $storeId, string $tenantId, string $id, string $revision): void;
}
