<?php

declare(strict_types=1);

namespace App\Tenant\Application\Contracts;

use App\Tenant\Domain\MerchantPageDraft;

interface MerchantPagesRepository
{
    public function listForOwner(string $email, string $storeId): array;
    public function findForOwner(string $email, string $storeId, string $slug): ?array;
    public function write(string $email, string $storeId, MerchantPageDraft $draft, string $revision, string $action): void;
    public function published(string $storeId, string $slug): ?array;
    public function publicLinks(string $storeId): array;
    public function storeSlugForHost(string $subdomain): ?string;
}
