<?php

declare(strict_types=1);

namespace App\FileStorage\Infrastructure\Persistence\Doctrine\Repository;

use App\FileStorage\Application\Contracts\MediaFolderRepository;
use App\FileStorage\Application\MediaFolderRules;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineMediaFolderRepository implements MediaFolderRepository
{
    public function __construct(private Connection $db) {}
    public function listing(string $store, string $tenant, string $type): array
    {
        return $this->db->fetchAllAssociative('SELECT f.id,f.name,f.media_type,f.revision,f.product_id,count(m.id)::int AS file_count FROM store_media_folders f LEFT JOIN media_files m ON m.store_id=f.store_id AND m.folder_id=f.id AND m.deleted_at IS NULL WHERE f.store_id=:store AND f.tenant_id=:tenant AND f.media_type=:type GROUP BY f.id ORDER BY f.name,f.id', ['store' => $store, 'tenant' => $tenant, 'type' => MediaFolderRules::type($type)]);
    }
    public function find(string $store, string $tenant, string $id): ?array
    {
        if (!Uuid::isValid($id)) return null;
        return $this->db->fetchAssociative('SELECT id,name,media_type,revision,product_id FROM store_media_folders WHERE id=:id AND store_id=:store AND tenant_id=:tenant', compact('id', 'store', 'tenant')) ?: null;
    }
    public function create(string $store, string $tenant, string $type, string $name): array
    {
        $type = MediaFolderRules::type($type); $name = MediaFolderRules::name($name);
        try { return $this->db->transactional(function () use ($store, $tenant, $type, $name): array {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(:lock,0))', ['lock' => 'media-folders:'.$store.':'.$type]);
            if ((int) $this->db->fetchOne('SELECT count(*) FROM store_media_folders WHERE store_id=:store AND media_type=:type AND product_id IS NULL', compact('store', 'type')) >= 50) throw new \InvalidArgumentException('Можно создать не больше 50 папок для каждого типа файлов.');
            $id = Uuid::v7()->toRfc4122();
            $this->db->executeStatement('INSERT INTO store_media_folders (id,store_id,tenant_id,media_type,name,revision) VALUES (:id,:store,:tenant,:type,:name,:revision)', compact('id', 'store', 'tenant', 'type', 'name') + ['revision' => Uuid::v7()->toRfc4122()]);
            return $this->find($store, $tenant, $id) ?? throw new \LogicException('Folder insert failed.');
        }); } catch (UniqueConstraintViolationException) { throw new \InvalidArgumentException('Папка с таким именем уже существует в этом разделе.'); }
    }
    public function forProduct(string $store, string $tenant, string $product): array
    {
        return $this->db->transactional(function () use ($store, $tenant, $product): array {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(:lock,0))', ['lock' => 'media-folders:'.$store.':image']);
            $name = $this->db->fetchOne('SELECT p.slug FROM products p JOIN stores s ON s.id=p.store_id AND s.tenant_id=p.tenant_id WHERE p.id=:product AND p.store_id=:store AND p.tenant_id=:tenant FOR UPDATE OF p', compact('product','store','tenant'));
            if (!is_string($name) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$name) || strlen($name)>140) throw new \InvalidArgumentException('Товар недоступен.');
            $existing = $this->db->fetchAssociative('SELECT * FROM store_media_folders WHERE store_id=:store AND tenant_id=:tenant AND product_id=:product FOR UPDATE', compact('store','tenant','product'));
            $named = $this->db->fetchAssociative("SELECT * FROM store_media_folders WHERE store_id=:store AND tenant_id=:tenant AND media_type='image' AND name=:name FOR UPDATE", compact('store','tenant','name'));
            if ($existing) {
                if ($named && $named['id']!==$existing['id']) throw new \InvalidArgumentException('Папка с алиасом товара уже занята. Переименуйте эту папку в медиатеке.');
                if ($existing['name']!==$name) $this->db->executeStatement('UPDATE store_media_folders SET name=:name,revision=:revision WHERE id=:id', ['name'=>$name,'revision'=>Uuid::v7()->toRfc4122(),'id'=>$existing['id']]);
                return $this->find($store,$tenant,$existing['id']);
            }
            if ($named) {
                if ($named['product_id']!==null) throw new \InvalidArgumentException('Папка с алиасом товара принадлежит другому товару.');
                $this->db->executeStatement('UPDATE store_media_folders SET product_id=:product,revision=:revision WHERE id=:id', ['product'=>$product,'revision'=>Uuid::v7()->toRfc4122(),'id'=>$named['id']]);
                return $this->find($store,$tenant,$named['id']);
            }
            $id=Uuid::v7()->toRfc4122();
            $this->db->executeStatement("INSERT INTO store_media_folders(id,store_id,tenant_id,media_type,name,revision,product_id) VALUES(:id,:store,:tenant,'image',:name,:revision,:product)", compact('id','store','tenant','name','product')+['revision'=>Uuid::v7()->toRfc4122()]);
            return $this->find($store,$tenant,$id);
        });
    }

    public function rename(string $store, string $tenant, string $id, string $revision, string $name): void
    {
        $name = MediaFolderRules::name($name); $this->revision($id, $revision);
        try { $changed = $this->db->executeStatement('UPDATE store_media_folders SET name=:name,revision=:next WHERE id=:id AND store_id=:store AND tenant_id=:tenant AND revision=:revision', compact('id', 'store', 'tenant', 'revision', 'name') + ['next' => Uuid::v7()->toRfc4122()]); }
        catch (UniqueConstraintViolationException) { throw new \InvalidArgumentException('Папка с таким именем уже существует в этом разделе.'); }
        if ($changed !== 1) $this->stale();
    }
    public function delete(string $store, string $tenant, string $id, string $revision): void
    {
        $this->revision($id, $revision);
        $this->db->transactional(function () use ($store, $tenant, $id, $revision): void {
            if (!$this->db->fetchOne('SELECT id FROM store_media_folders WHERE id=:id AND store_id=:store AND tenant_id=:tenant AND revision=:revision FOR UPDATE', compact('id', 'store', 'tenant', 'revision'))) $this->stale();
            $this->db->executeStatement('UPDATE media_files SET folder_id=NULL WHERE store_id=:store AND folder_id=:id', compact('store', 'id'));
            $this->db->executeStatement('DELETE FROM store_media_folders WHERE id=:id AND store_id=:store AND tenant_id=:tenant', compact('id', 'store', 'tenant'));
        });
    }
    public function move(string $store, string $tenant, string $fileId, string $folderId, string $type): void
    {
        MediaFolderRules::type($type);
        if (!Uuid::isValid($fileId) || ($folderId !== '' && !Uuid::isValid($folderId))) throw new \InvalidArgumentException('Файл или папка не найдены.');
        $this->db->transactional(function () use ($store, $tenant, $fileId, $folderId, $type): void {
            if ($folderId !== '' && !$this->db->fetchOne('SELECT id FROM store_media_folders WHERE id=:id AND store_id=:store AND tenant_id=:tenant AND media_type=:type FOR KEY SHARE', ['id' => $folderId] + compact('store', 'tenant', 'type'))) throw new \InvalidArgumentException('Папка этого типа файлов недоступна.');
            $mime = $this->db->fetchOne('SELECT m.mime_type FROM media_files m JOIN stores s ON s.id=m.store_id AND s.tenant_id=:tenant WHERE m.id=:file AND m.store_id=:store AND m.deleted_at IS NULL FOR UPDATE OF m', ['file' => $fileId] + compact('store', 'tenant'));
            if (!is_string($mime) || (str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'video/') ? 'video' : 'document')) !== $type) throw new \InvalidArgumentException('Файл этого типа недоступен.');
            $this->db->executeStatement('UPDATE media_files SET folder_id=:folder WHERE id=:file AND store_id=:store', ['folder' => $folderId ?: null, 'file' => $fileId, 'store' => $store]);
        });
    }
    private function revision(string $id, string $revision): void { if (!Uuid::isValid($id) || !Uuid::isValid($revision)) $this->stale(); }
    private function stale(): never { throw new \InvalidArgumentException('Папка изменена или удалена. Обновите страницу.'); }
}
