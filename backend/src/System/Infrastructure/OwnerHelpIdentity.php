<?php

declare(strict_types=1);

namespace App\System\Infrastructure;

use App\Tenant\Application\Dto\StoreSettingsView;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final readonly class OwnerHelpIdentity
{
    public function __construct(private Connection $connection)
    {
    }

    public function resolve(string $email, StoreSettingsView $settings): ?array
    {
        $userId = $this->connection->fetchOne(<<<'SQL'
            SELECT u.id FROM users u
            JOIN user_roles a ON a.user_id = u.id AND a.tenant_id = u.tenant_id
            JOIN roles r ON r.id = a.role_id
            JOIN stores s ON s.id = a.store_id AND s.tenant_id = a.tenant_id
            WHERE u.email = :email AND u.status = 'active'
              AND r.code = 'store_owner' AND r.scope = 'store'
              AND s.id = :store AND s.tenant_id = :tenant
            LIMIT 1
            SQL, ['email' => strtolower(trim($email)), 'store' => $settings->storeId, 'tenant' => $settings->tenantId]);
        if (!is_string($userId) || !Uuid::isValid($userId) || !Uuid::isValid($settings->storeId)) return null;
        return ['userId' => Uuid::fromString($userId)->toRfc4122(), 'storeId' => Uuid::fromString($settings->storeId)->toRfc4122()];
    }
}
