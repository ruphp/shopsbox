<?php

declare(strict_types=1);

namespace App\System\Infrastructure;

use Doctrine\DBAL\Connection;

final readonly class ServiceInformationAccess
{
    public function __construct(private Connection $connection)
    {
    }

    public function allows(string $email): bool
    {
        $id = $this->connection->fetchOne(
            <<<'SQL'
                SELECT u.id
                FROM users u
                JOIN user_roles a ON a.user_id = u.id AND a.tenant_id = u.tenant_id
                JOIN roles r ON r.id = a.role_id
                JOIN stores s ON s.id = a.store_id AND s.tenant_id = a.tenant_id
                WHERE u.email = :email AND u.status = 'active'
                  AND r.code = 'store_owner' AND r.scope = 'store'
                LIMIT 1
                SQL,
            ['email' => strtolower(trim($email))],
        );

        return is_string($id) && $id !== '';
    }
}
