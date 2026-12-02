<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Repository;

use App\Sales\Application\Contracts\CheckoutShippingRepository;
use App\Sales\Application\Dto\StoredShippingConnection;
use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Domain\ShippingMode;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineCheckoutShippingRepository implements CheckoutShippingRepository
{
    public function __construct(private Connection $db)
    {
    }

    public function settings(string $storeId): array
    {
        $row = $this->db->fetchAssociative('SELECT revision, configuration FROM store_checkout_shipping WHERE store_id=:store' . ($this->db->isTransactionActive() ? ' FOR SHARE' : ''), ['store' => $storeId]);

        return $row === false ? ['revision' => '', 'enabled' => false, 'fromAddress' => '', 'profiles' => []]
            : json_decode($row['configuration'], true, flags: JSON_THROW_ON_ERROR) + ['revision' => $row['revision']];
    }

    public function settingsForOwner(string $email, string $storeId): array
    {
        $this->authorize($email, $storeId);

        return $this->settings($storeId);
    }

    public function catalogForOwner(string $email, string $storeId, int $page): array
    {
        $this->authorize($email, $storeId);

        return $this->db->fetchAllAssociative(
            "SELECT p.id AS product_id, v.id AS variant_id, p.name AS product_name, v.name AS variant_name
             FROM products p LEFT JOIN product_variants v ON v.product_id=p.id AND v.active=true
             WHERE p.store_id=:store ORDER BY p.name,p.id,v.name,v.id LIMIT 21 OFFSET :offset",
            ['store' => $storeId, 'offset' => (max(1, $page) - 1) * 20],
            ['offset' => \Doctrine\DBAL\ParameterType::INTEGER],
        );
    }

    public function saveForOwner(string $email, string $storeId, string $revision, array $configuration): void
    {
        $this->db->transactional(function () use ($email, $storeId, $revision, $configuration): void {
            $this->authorize($email, $storeId);
            $data = ['store' => $storeId, 'revision' => Uuid::v7()->toRfc4122(), 'configuration' => json_encode($configuration, JSON_THROW_ON_ERROR)];
            $changed = $revision === ''
                ? $this->db->executeStatement('INSERT INTO store_checkout_shipping (store_id,revision,configuration) VALUES (:store,:revision,:configuration) ON CONFLICT DO NOTHING', $data)
                : $this->db->executeStatement('UPDATE store_checkout_shipping SET revision=:revision,configuration=:configuration WHERE store_id=:store AND revision=:expected', $data + ['expected' => $revision]);
            if ($changed !== 1) {
                throw new ShippingUnavailable('settings_changed', 'Настройки уже изменены. Обновите страницу.');
            }
        });
    }

    public function connection(string $storeId): ?StoredShippingConnection
    {
        $row = $this->db->fetchAssociative(
            "SELECT c.* FROM store_shipping_connections c JOIN stores s ON s.id=c.store_id
             WHERE c.store_id=:store AND c.provider='apiship' AND c.mode='live' AND c.status='verified'
               AND s.status='active' AND s.publication_status='published'" . ($this->db->isTransactionActive() ? ' FOR SHARE OF c,s' : ''),
            ['store' => $storeId],
        );

        return $row === false ? null : new StoredShippingConnection(ShippingMode::Live, $row['revision'], $row['encrypted_token'],
            json_decode($row['providers'], true, flags: JSON_THROW_ON_ERROR), $row['status'], $row['checked_at'], $row['error_code']);
    }

    public function claimRequest(string $storeId, string $connectionRevision): void
    {
        $changed = $this->db->executeStatement(
            "UPDATE store_shipping_connections SET last_requested_at=CURRENT_TIMESTAMP WHERE store_id=:store AND provider='apiship' AND mode='live' AND status='verified' AND revision=:revision AND (last_requested_at IS NULL OR last_requested_at < CURRENT_TIMESTAMP - INTERVAL '3 seconds')",
            ['store' => $storeId, 'revision' => $connectionRevision],
        );
        if ($changed !== 1) {
            throw new ShippingUnavailable('request_busy', 'Расчет временно занят. Повторите через несколько секунд или выберите другой способ получения.');
        }
    }

    public function saveOffers(string $storeId, string $sessionHash, string $cartSignature, string $settingsRevision, string $connectionRevision, array $snapshots): void
    {
        $this->db->transactional(function () use ($storeId, $sessionHash, $cartSignature, $settingsRevision, $connectionRevision, $snapshots): void {
            // Keep other tabs' unexpired offers; bound storage and remove expired addresses on every calculation.
            $this->db->executeStatement('DELETE FROM store_shipping_offers WHERE expires_at <= CURRENT_TIMESTAMP');
            $this->db->executeStatement('DELETE FROM store_shipping_offers WHERE id IN (SELECT id FROM store_shipping_offers WHERE store_id=:store AND session_hash=:session ORDER BY expires_at DESC,id DESC OFFSET 200)', ['store' => $storeId, 'session' => $sessionHash]);
            foreach (array_slice($snapshots, 0, 100) as $snapshot) {
                $this->db->executeStatement("INSERT INTO store_shipping_offers (id,store_id,session_hash,cart_signature,settings_revision,connection_revision,snapshot,expires_at) VALUES (:id,:store,:session,:cart,:settings,:connection,:snapshot,CURRENT_TIMESTAMP + INTERVAL '15 minutes')", [
                    'id' => $snapshot['id'], 'store' => $storeId, 'session' => $sessionHash, 'cart' => $cartSignature,
                    'settings' => $settingsRevision, 'connection' => $connectionRevision, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                ]);
            }
        });
    }

    public function offers(string $storeId, string $sessionHash, string $cartSignature): array
    {
        $rows = $this->db->fetchAllAssociative('SELECT snapshot,settings_revision,connection_revision,expires_at FROM store_shipping_offers WHERE store_id=:store AND session_hash=:session AND cart_signature=:cart AND expires_at > clock_timestamp() ORDER BY expires_at DESC,id LIMIT 300',
            ['store' => $storeId, 'session' => $sessionHash, 'cart' => $cartSignature]);

        return array_map(static fn (array $row): array => json_decode($row['snapshot'], true, flags: JSON_THROW_ON_ERROR)
            + ['settingsRevision' => $row['settings_revision'], 'connectionRevision' => $row['connection_revision'], 'expiresAt' => $row['expires_at']], $rows);
    }

    private function authorize(string $email, string $storeId): void
    {
        $allowed = $this->db->fetchOne("SELECT u.id FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.email=:email AND u.status='active' AND s.id=:store AND r.code='store_owner' AND r.scope='store' LIMIT 1", ['email' => strtolower(trim($email)), 'store' => $storeId]);
        if ($allowed === false) {
            throw new StoreSettingsAccessDenied('Настройки упаковки недоступны.');
        }
    }
}
