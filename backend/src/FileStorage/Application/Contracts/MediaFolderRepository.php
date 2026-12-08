<?php

declare(strict_types=1);

namespace App\FileStorage\Application\Contracts;

interface MediaFolderRepository
{
    public function listing(string $store, string $tenant, string $type): array;
    public function find(string $store, string $tenant, string $id): ?array;
    public function create(string $store, string $tenant, string $type, string $name): array;
    public function forProduct(string $store, string $tenant, string $product): array;
    public function rename(string $store, string $tenant, string $id, string $revision, string $name): void;
    public function delete(string $store, string $tenant, string $id, string $revision): void;
    public function move(string $store, string $tenant, string $fileId, string $folderId, string $type): void;
}
