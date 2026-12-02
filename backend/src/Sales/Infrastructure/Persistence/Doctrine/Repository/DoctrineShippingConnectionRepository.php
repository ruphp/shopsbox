<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Repository;

use App\Sales\Application\Contracts\ShippingConnectionRepository;
use App\Sales\Application\Dto\StoredShippingConnection;
use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Domain\ShippingMode;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineShippingConnectionRepository implements ShippingConnectionRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function findForOwner(string $email, string $storeId, ShippingMode $mode): ?StoredShippingConnection
    {
        $this->authorize($email, $storeId);
        $row = $this->connection->fetchAssociative(
            "SELECT * FROM store_shipping_connections WHERE store_id=:store AND provider='apiship' AND mode=:mode",
            ['store' => $storeId, 'mode' => $mode->value],
        );

        return $row === false ? null : new StoredShippingConnection(
            $mode, $row['revision'], $row['encrypted_token'],
            json_decode($row['providers'], true, flags: JSON_THROW_ON_ERROR),
            $row['status'], $row['checked_at'], $row['error_code'],
        );
    }

    public function saveVerified(string $email, string $storeId, ShippingMode $mode, string $encryptedToken, array $providers, string $expectedRevision): void
    {
        $this->connection->transactional(function () use ($email, $storeId, $mode, $encryptedToken, $providers, $expectedRevision): void {
            $this->authorize($email, $storeId);
            $parameters = [
                'store' => $storeId, 'mode' => $mode->value, 'revision' => Uuid::v7()->toRfc4122(),
                'token' => $encryptedToken, 'providers' => json_encode($providers, JSON_THROW_ON_ERROR),
            ];
            if ($expectedRevision === '') {
                $changed = $this->connection->executeStatement(
                    "INSERT INTO store_shipping_connections (store_id,provider,mode,revision,encrypted_token,providers,status,checked_at,error_code,updated_at,last_requested_at) VALUES (:store,'apiship',:mode,:revision,:token,:providers,'verified',CURRENT_TIMESTAMP,NULL,CURRENT_TIMESTAMP,NULL) ON CONFLICT DO NOTHING",
                    $parameters,
                );
            } else {
                $changed = $this->connection->executeStatement(
                    "UPDATE store_shipping_connections SET revision=:revision, encrypted_token=:token, providers=:providers, status='verified', checked_at=CURRENT_TIMESTAMP, error_code=NULL, updated_at=CURRENT_TIMESTAMP WHERE store_id=:store AND provider='apiship' AND mode=:mode AND revision=:expected",
                    $parameters + ['expected' => $expectedRevision],
                );
            }
            if ($changed !== 1) {
                throw $this->changed();
            }
        });
    }

    public function markFailed(string $email, string $storeId, ShippingMode $mode, string $expectedRevision, string $code): void
    {
        $this->authorize($email, $storeId);
        $this->connection->executeStatement(
            "UPDATE store_shipping_connections SET revision=:revision,status='error',error_code=:code,updated_at=CURRENT_TIMESTAMP WHERE store_id=:store AND provider='apiship' AND mode=:mode AND revision=:expected",
            ['revision' => Uuid::v7()->toRfc4122(), 'code' => $code, 'store' => $storeId, 'mode' => $mode->value, 'expected' => $expectedRevision],
        );
    }

    public function disconnect(string $email, string $storeId, ShippingMode $mode, string $expectedRevision): void
    {
        $this->authorize($email, $storeId);
        $changed = $this->connection->executeStatement(
            "DELETE FROM store_shipping_connections WHERE store_id=:store AND provider='apiship' AND mode=:mode AND revision=:expected",
            ['store' => $storeId, 'mode' => $mode->value, 'expected' => $expectedRevision],
        );
        if ($changed !== 1) {
            throw $this->changed();
        }
    }

    public function claimRequest(string $email, string $storeId, ShippingMode $mode, string $expectedRevision): void
    {
        $this->authorize($email, $storeId);
        $changed = $this->connection->executeStatement(
            "UPDATE store_shipping_connections SET last_requested_at=CURRENT_TIMESTAMP WHERE store_id=:store AND provider='apiship' AND mode=:mode AND revision=:expected AND (last_requested_at IS NULL OR last_requested_at < CURRENT_TIMESTAMP - INTERVAL '3 seconds')",
            ['store' => $storeId, 'mode' => $mode->value, 'expected' => $expectedRevision],
        );
        if ($changed !== 1) {
            throw new ShippingUnavailable('request_busy', 'Подождите несколько секунд или обновите страницу: подключение могло измениться.');
        }
    }

    private function authorize(string $email, string $storeId): void
    {
        $actor = $this->connection->fetchOne(
            <<<'SQL'
                SELECT u.id FROM users u
                JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id
                JOIN roles r ON r.id=a.role_id
                JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id
                WHERE u.email=:email AND u.status='active' AND s.id=:store
                  AND r.code='store_owner' AND r.scope='store'
                LIMIT 1
                SQL,
            ['email' => strtolower(trim($email)), 'store' => $storeId],
        );
        if ($actor === false) {
            throw new StoreSettingsAccessDenied('Подключения доставки недоступны.');
        }
    }

    private function changed(): ShippingUnavailable
    {
        return new ShippingUnavailable('connection_changed', 'Подключение уже изменено в другом окне. Обновите страницу.');
    }
}
