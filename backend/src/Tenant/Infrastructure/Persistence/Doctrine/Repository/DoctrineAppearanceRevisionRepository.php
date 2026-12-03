<?php

declare(strict_types=1);

namespace App\Tenant\Infrastructure\Persistence\Doctrine\Repository;

use App\Tenant\Application\Contracts\AppearanceRevisionRepository;
use App\Tenant\Application\Exception\AppearanceConflict;
use App\Tenant\Application\Service\AppearanceVersion;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineAppearanceRevisionRepository implements AppearanceRevisionRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function save(string $storeId, string $tenantId, string $expectedVersion, array $theme, string $action): void
    {
        $db = $this->entityManager->getConnection();
        $db->transactional(function () use ($db, $storeId, $tenantId, $expectedVersion, $theme, $action): void {
            $raw = $db->fetchOne('SELECT theme_settings FROM stores WHERE id=:id AND tenant_id=:tenant FOR UPDATE', ['id' => $storeId, 'tenant' => $tenantId]);
            if (!is_string($raw)) throw new AppearanceConflict();
            $current = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            if (!hash_equals(AppearanceVersion::token($current), $expectedVersion)) throw new AppearanceConflict();
            if (!in_array($action, ['draft', 'publish'], true)) throw new \InvalidArgumentException('Invalid revision action');
            $published = $current;
            unset($published['appearance_draft']);
            $next = $action === 'publish' ? $theme : [...$published, 'appearance_draft' => $theme];
            if (AppearanceVersion::token($next) === AppearanceVersion::token($current)) return;
            $count = (int) $db->fetchOne('SELECT count(*) FROM store_appearance_revisions WHERE store_id=:store', ['store' => $storeId]);
            if ($count === 0) {
                $this->insert($storeId, $tenantId, $published, 'baseline');
                if (is_array($current['appearance_draft'] ?? null)) $this->insert($storeId, $tenantId, $current['appearance_draft'], 'draft');
            }
            $db->executeStatement('UPDATE stores SET theme_settings=CAST(:theme AS jsonb),updated_at=CURRENT_TIMESTAMP WHERE id=:store AND tenant_id=:tenant', ['theme' => json_encode($next, JSON_THROW_ON_ERROR), 'store' => $storeId, 'tenant' => $tenantId]);
            $this->insert($storeId, $tenantId, $theme, $action);
            $db->executeStatement('DELETE FROM store_appearance_revisions WHERE store_id=:store AND id NOT IN (SELECT id FROM store_appearance_revisions WHERE store_id=:store ORDER BY created_at DESC,id DESC LIMIT 30)', ['store' => $storeId]);
        });
        $store = $this->entityManager->find(Store::class, $storeId);
        if ($store !== null) $this->entityManager->refresh($store);
    }

    public function list(string $storeId, string $tenantId): array
    {
        $items = $this->entityManager->getConnection()->fetchAllAssociative('SELECT id,action,created_at FROM store_appearance_revisions WHERE store_id=:store AND tenant_id=:tenant ORDER BY created_at DESC,id DESC LIMIT 30', ['store' => $storeId, 'tenant' => $tenantId]);
        foreach ($items as &$item) $item['created_at'] = (new \DateTimeImmutable($item['created_at']))->format(DATE_ATOM);
        return $items;
    }

    public function find(string $storeId, string $tenantId, string $revisionId): ?array
    {
        if (!Uuid::isValid($revisionId)) return null;
        $value = $this->entityManager->getConnection()->fetchOne('SELECT theme FROM store_appearance_revisions WHERE store_id=:store AND tenant_id=:tenant AND id=:id', ['store' => $storeId, 'tenant' => $tenantId, 'id' => $revisionId]);
        return is_string($value) ? json_decode($value, true, 64, JSON_THROW_ON_ERROR) : null;
    }

    private function insert(string $store, string $tenant, array $theme, string $action): void
    {
        $this->entityManager->getConnection()->executeStatement('INSERT INTO store_appearance_revisions (id,store_id,tenant_id,theme,action,created_at) VALUES (:id,:store,:tenant,CAST(:theme AS jsonb),:action,CURRENT_TIMESTAMP)', ['id' => Uuid::v7()->toRfc4122(), 'store' => $store, 'tenant' => $tenant, 'theme' => json_encode($theme, JSON_THROW_ON_ERROR), 'action' => $action]);
    }
}
