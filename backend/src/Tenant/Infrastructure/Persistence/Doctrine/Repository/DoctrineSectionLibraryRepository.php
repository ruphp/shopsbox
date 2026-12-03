<?php

declare(strict_types=1);

namespace App\Tenant\Infrastructure\Persistence\Doctrine\Repository;

use App\Tenant\Application\Contracts\SectionLibraryRepository;
use App\Tenant\Application\Exception\SectionLibraryConflict;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineSectionLibraryRepository implements SectionLibraryRepository
{
    public function __construct(private Connection $db) {}
    public function listing(string $storeId, string $tenantId): array
    {
        return $this->db->fetchAllAssociative('SELECT id,name,revision,updated_at FROM store_section_library WHERE store_id=:store AND tenant_id=:tenant ORDER BY updated_at DESC,id DESC', ['store' => $storeId, 'tenant' => $tenantId]);
    }
    public function find(string $storeId, string $tenantId, string $id): ?array
    {
        if (!Uuid::isValid($id)) return null;
        $row = $this->db->fetchAssociative('SELECT id,name,revision,section,updated_at FROM store_section_library WHERE id=:id AND store_id=:store AND tenant_id=:tenant', ['id' => $id, 'store' => $storeId, 'tenant' => $tenantId]);
        if ($row === false) return null;
        $row['section'] = json_decode($row['section'], true, 16, JSON_THROW_ON_ERROR);
        return $row;
    }
    public function create(string $storeId, string $tenantId, string $name, array $section): array
    {
        return $this->db->transactional(function () use ($storeId, $tenantId, $name, $section): array {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(:lock,0))', ['lock' => 'section-library:'.$storeId]);
            if ((int) $this->db->fetchOne('SELECT count(*) FROM store_section_library WHERE store_id=:store', ['store' => $storeId]) >= 50) throw new \InvalidArgumentException('В библиотеке магазина может быть не больше 50 секций.');
            $id = Uuid::v7()->toRfc4122();
            $this->db->executeStatement('INSERT INTO store_section_library (id,store_id,tenant_id,name,section,revision,created_at,updated_at) VALUES (:id,:store,:tenant,:name,CAST(:section AS jsonb),:revision,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)', ['id' => $id, 'store' => $storeId, 'tenant' => $tenantId, 'name' => $name, 'section' => json_encode($section, JSON_THROW_ON_ERROR), 'revision' => Uuid::v7()->toRfc4122()]);
            return $this->find($storeId, $tenantId, $id) ?? throw new \LogicException('Section library insert failed.');
        });
    }
    public function rename(string $storeId, string $tenantId, string $id, string $revision, string $name): void
    {
        if (!Uuid::isValid($id) || !Uuid::isValid($revision)) throw new SectionLibraryConflict();
        if ($this->db->executeStatement('UPDATE store_section_library SET name=:name,revision=:next,updated_at=CURRENT_TIMESTAMP WHERE id=:id AND store_id=:store AND tenant_id=:tenant AND revision=:revision', ['name' => $name, 'next' => Uuid::v7()->toRfc4122(), 'id' => $id, 'store' => $storeId, 'tenant' => $tenantId, 'revision' => $revision]) !== 1) throw new SectionLibraryConflict();
    }
    public function delete(string $storeId, string $tenantId, string $id, string $revision): void
    {
        if (!Uuid::isValid($id) || !Uuid::isValid($revision)) throw new SectionLibraryConflict();
        if ($this->db->executeStatement('DELETE FROM store_section_library WHERE id=:id AND store_id=:store AND tenant_id=:tenant AND revision=:revision', ['id' => $id, 'store' => $storeId, 'tenant' => $tenantId, 'revision' => $revision]) !== 1) throw new SectionLibraryConflict();
    }
}
