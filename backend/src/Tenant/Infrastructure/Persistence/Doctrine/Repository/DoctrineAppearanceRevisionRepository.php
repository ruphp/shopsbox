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
        if (!in_array($action, ['draft', 'publish'], true)) throw new \InvalidArgumentException('Invalid revision action');
        if ($action === 'publish') {
            $db=$this->entityManager->getConnection();
            $db->transactional(function () use($db,$storeId,$tenantId,$expectedVersion,$theme):void {
                $raw=$db->fetchOne('SELECT theme_settings FROM stores WHERE id=:id AND tenant_id=:tenant FOR UPDATE',['id'=>$storeId,'tenant'=>$tenantId]);
                if(!is_string($raw) || !hash_equals(AppearanceVersion::token(json_decode($raw,true,64,JSON_THROW_ON_ERROR)),$expectedVersion))throw new AppearanceConflict();
                unset($theme['appearance_draft']);
                $db->executeStatement('UPDATE stores SET theme_settings=CAST(:theme AS jsonb),updated_at=CURRENT_TIMESTAMP WHERE id=:store AND tenant_id=:tenant',['theme'=>json_encode($theme,JSON_THROW_ON_ERROR),'store'=>$storeId,'tenant'=>$tenantId]);
            });
            $this->refresh($storeId);return;
        }
        $this->write($storeId, $tenantId, $expectedVersion, $theme, $action);
    }

    public function autosave(string $storeId, string $tenantId, string $expectedVersion, array $theme): ?string
    {
        return $this->write($storeId, $tenantId, $expectedVersion, $theme, 'autosave');
    }

    private function write(string $storeId, string $tenantId, string $expectedVersion, array $theme, string $action): ?string
    {
        $db = $this->entityManager->getConnection();
        $id = $db->transactional(function () use ($db, $storeId, $tenantId, $expectedVersion, $theme, $action): ?string {
            $raw = $db->fetchOne('SELECT theme_settings FROM stores WHERE id=:id AND tenant_id=:tenant FOR UPDATE', ['id' => $storeId, 'tenant' => $tenantId]);
            if (!is_string($raw)) throw new AppearanceConflict();
            $current = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            if (!hash_equals(AppearanceVersion::token($current), $expectedVersion)) throw new AppearanceConflict();
            $published = $current;
            unset($published['appearance_draft']);
            $next = $action === 'publish' ? $theme : [...$published, 'appearance_draft' => $theme];
            if (AppearanceVersion::token($next) === AppearanceVersion::token($current)) {
                $previousAction = $db->fetchOne('SELECT action FROM store_appearance_revisions WHERE store_id=:store AND tenant_id=:tenant ORDER BY created_at DESC,id DESC LIMIT 1', ['store' => $storeId, 'tenant' => $tenantId]);
                if ($action === 'autosave' || $previousAction !== 'autosave') return null;
            }
            $count = (int) $db->fetchOne('SELECT count(*) FROM store_appearance_revisions WHERE store_id=:store', ['store' => $storeId]);
            if ($count === 0) {
                $this->insert($storeId, $tenantId, $published, 'baseline');
                if (is_array($current['appearance_draft'] ?? null)) $this->insert($storeId, $tenantId, $current['appearance_draft'], 'draft');
            }
            // A manual replacement must not hide the previous draft in autosave-only recovery records.
            elseif ($action !== 'autosave' && is_array($current['appearance_draft'] ?? null)
                && AppearanceVersion::token($current['appearance_draft']) !== AppearanceVersion::token($theme)) {
                $last = $db->fetchOne("SELECT theme FROM store_appearance_revisions WHERE store_id=:store AND tenant_id=:tenant AND action<>'autosave' ORDER BY created_at DESC,id DESC LIMIT 1", ['store'=>$storeId,'tenant'=>$tenantId]);
                if (!is_string($last) || AppearanceVersion::token(json_decode($last, true, 64, JSON_THROW_ON_ERROR)) !== AppearanceVersion::token($current['appearance_draft'])) {
                    $this->insert($storeId, $tenantId, $current['appearance_draft'], 'draft');
                }
            }
            $db->executeStatement('UPDATE stores SET theme_settings=CAST(:theme AS jsonb),updated_at=CURRENT_TIMESTAMP WHERE id=:store AND tenant_id=:tenant', ['theme' => json_encode($next, JSON_THROW_ON_ERROR), 'store' => $storeId, 'tenant' => $tenantId]);
            $id = $this->insert($storeId, $tenantId, $theme, $action);
            // Recovery snapshots must not evict explicitly saved versions.
            foreach ([true, false] as $autosaves) {
                $predicate = $autosaves ? "action='autosave'" : "action<>'autosave'";
                $db->executeStatement('DELETE FROM store_appearance_revisions WHERE store_id=:store AND '.$predicate.' AND id NOT IN (SELECT id FROM store_appearance_revisions WHERE store_id=:store AND '.$predicate.' ORDER BY created_at DESC,id DESC LIMIT 30)', ['store' => $storeId]);
            }
            return $id;
        });
        $this->refresh($storeId);
        return $id;
    }

    public function discardDraft(string $storeId, string $tenantId, string $expectedVersion, ?array $baselineDraft, array $revisionIds): void
    {
        $db = $this->entityManager->getConnection();
        $db->transactional(function () use ($db, $storeId, $tenantId, $expectedVersion, $baselineDraft, $revisionIds): void {
            $raw = $db->fetchOne('SELECT theme_settings FROM stores WHERE id=:id AND tenant_id=:tenant FOR UPDATE', ['id' => $storeId, 'tenant' => $tenantId]);
            if (!is_string($raw)) throw new AppearanceConflict();
            $current = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            if (!hash_equals(AppearanceVersion::token($current), $expectedVersion)) throw new AppearanceConflict();
            unset($current['appearance_draft']);
            if ($baselineDraft !== null) $current['appearance_draft'] = $baselineDraft;
            $db->executeStatement('UPDATE stores SET theme_settings=CAST(:theme AS jsonb),updated_at=CURRENT_TIMESTAMP WHERE id=:store AND tenant_id=:tenant', ['theme' => json_encode($current, JSON_THROW_ON_ERROR), 'store' => $storeId, 'tenant' => $tenantId]);
            foreach ($revisionIds as $id) {
                if (is_string($id) && Uuid::isValid($id)) $db->executeStatement("DELETE FROM store_appearance_revisions WHERE id=:id AND store_id=:store AND tenant_id=:tenant AND action='autosave'", ['id' => $id, 'store' => $storeId, 'tenant' => $tenantId]);
            }
        });
        $this->refresh($storeId);
    }

    private function refresh(string $storeId): void
    {
        $store = $this->entityManager->find(Store::class, $storeId);
        if ($store !== null) $this->entityManager->refresh($store);
    }

    public function list(string $storeId, string $tenantId): array
    {
        $items = $this->entityManager->getConnection()->fetchAllAssociative("SELECT id,action,created_at FROM store_appearance_revisions WHERE store_id=:store AND tenant_id=:tenant AND action<>'autosave' ORDER BY created_at DESC,id DESC LIMIT 30", ['store' => $storeId, 'tenant' => $tenantId]);
        foreach ($items as &$item) $item['created_at'] = (new \DateTimeImmutable($item['created_at']))->format(DATE_ATOM);
        return $items;
    }

    public function find(string $storeId, string $tenantId, string $revisionId): ?array
    {
        if (!Uuid::isValid($revisionId)) return null;
        $value = $this->entityManager->getConnection()->fetchOne("SELECT theme FROM store_appearance_revisions WHERE store_id=:store AND tenant_id=:tenant AND id=:id AND action<>'autosave'", ['store' => $storeId, 'tenant' => $tenantId, 'id' => $revisionId]);
        return is_string($value) ? json_decode($value, true, 64, JSON_THROW_ON_ERROR) : null;
    }

    private function insert(string $store, string $tenant, array $theme, string $action): string
    {
        $id = Uuid::v7()->toRfc4122();
        $this->entityManager->getConnection()->executeStatement('INSERT INTO store_appearance_revisions (id,store_id,tenant_id,theme,action,created_at) VALUES (:id,:store,:tenant,CAST(:theme AS jsonb),:action,CURRENT_TIMESTAMP)', ['id' => $id, 'store' => $store, 'tenant' => $tenant, 'theme' => json_encode($theme, JSON_THROW_ON_ERROR), 'action' => $action]);
        return $id;
    }
}
