<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Repository;

use App\Sales\Application\Contracts\DeliverySettingsRepository;
use App\Sales\Domain\DeliverySettings;
use Doctrine\DBAL\Connection;

final readonly class DoctrineDeliverySettingsRepository implements DeliverySettingsRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function findForStore(string $storeId): DeliverySettings
    {
        $json = $this->connection->fetchOne('SELECT configuration FROM store_delivery_settings WHERE store_id = :store', ['store' => $storeId]);

        return is_string($json) ? DeliverySettings::fromArray(json_decode($json, true, flags: JSON_THROW_ON_ERROR)) : new DeliverySettings();
    }

    public function findForOwner(string $email, string $storeId): ?DeliverySettings
    {
        return $this->owns($email, $storeId) ? $this->findForStore($storeId) : null;
    }

    public function saveForOwner(string $email, string $storeId, DeliverySettings $settings): bool
    {
        return $this->connection->transactional(function () use ($email, $storeId, $settings): bool {
            if (!$this->owns($email, $storeId)) {
                return false;
            }
            $this->connection->executeStatement(
                'INSERT INTO store_delivery_settings (store_id, configuration) VALUES (:store, :configuration) ON CONFLICT (store_id) DO UPDATE SET configuration = EXCLUDED.configuration',
                ['store' => $storeId, 'configuration' => json_encode($settings->toArray(), JSON_THROW_ON_ERROR)],
            );

            return true;
        });
    }

    private function owns(string $email, string $storeId): bool
    {
        return $this->connection->fetchOne(
            <<<'SQL'
                SELECT u.id FROM users u
                JOIN user_roles a ON a.user_id = u.id AND a.tenant_id = u.tenant_id
                JOIN roles r ON r.id = a.role_id
                JOIN stores s ON s.id = a.store_id AND s.tenant_id = a.tenant_id
                WHERE u.email = :email AND u.status = 'active'
                  AND r.code = 'store_owner' AND r.scope = 'store' AND s.id = :store
                LIMIT 1
                SQL,
            ['email' => strtolower(trim($email)), 'store' => $storeId],
        ) !== false;
    }
}
