<?php

declare(strict_types=1);

namespace App\System\Infrastructure;

use Doctrine\DBAL\Connection;

final readonly class PlatformAccess
{
    public function __construct(private Connection $connection)
    {
    }

    public function findActorId(string $email, bool $allowModerator): ?string
    {
        $id = $this->connection->fetchOne(
            <<<'SQL'
                SELECT u.id
                FROM users u
                JOIN user_roles a ON a.user_id = u.id
                JOIN roles r ON r.id = a.role_id
                WHERE u.email = :email AND u.status = 'active'
                  AND a.tenant_id IS NULL AND a.store_id IS NULL AND r.scope = 'platform'
                  AND (r.code = 'platform_admin' OR (:moderation = 1 AND r.code = 'platform_moderator'))
                LIMIT 1
                SQL,
            ['email' => $email, 'moderation' => $allowModerator ? 1 : 0],
        );

        return is_string($id) && $id !== '' ? $id : null;
    }
}
