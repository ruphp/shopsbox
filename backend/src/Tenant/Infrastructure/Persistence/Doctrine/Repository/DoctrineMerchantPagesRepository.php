<?php

declare(strict_types=1);

namespace App\Tenant\Infrastructure\Persistence\Doctrine\Repository;

use App\Tenant\Application\Contracts\MerchantPagesRepository;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Domain\MerchantPageDraft;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineMerchantPagesRepository implements MerchantPagesRepository
{
    public function __construct(private Connection $db)
    {
    }

    public function listForOwner(string $email, string $storeId): array
    {
        $this->authorize($email, $storeId);

        return array_map($this->hydrate(...), $this->db->fetchAllAssociative('SELECT * FROM store_merchant_pages WHERE store_id=:store ORDER BY slug', ['store' => $storeId]));
    }

    public function findForOwner(string $email, string $storeId, string $slug): ?array
    {
        $this->authorize($email, $storeId);
        $row = $this->db->fetchAssociative('SELECT * FROM store_merchant_pages WHERE store_id=:store AND slug=:slug', ['store' => $storeId, 'slug' => $slug]);

        return $row === false ? null : $this->hydrate($row);
    }

    public function write(string $email, string $storeId, MerchantPageDraft $draft, string $revision, string $action): void
    {
        $this->db->transactional(function () use ($email, $storeId, $draft, $revision, $action): void {
            $this->authorize($email, $storeId);
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(:lock, 0))', ['lock' => 'merchant-pages:' . $storeId]);
            $current = $this->db->fetchAssociative('SELECT * FROM store_merchant_pages WHERE store_id=:store AND slug=:slug FOR UPDATE', ['store' => $storeId, 'slug' => $draft->slug]);
            if ($current !== false) $current = $this->hydrate($current);
            if (($current === false ? '' : $current['revision']) !== $revision) {
                throw new \App\Tenant\Application\Exception\MerchantPageConflict();
            }
            if (in_array($action, ['unpublish', 'delete'], true)) {
                if ($current === false) {
                    throw new InvalidArgumentException('Страница еще не сохранена.');
                }
                if ($action === 'delete') {
                    if ($current['published_title'] !== null) {
                        throw new InvalidArgumentException('Перед удалением снимите страницу с публикации.');
                    }
                    $this->db->executeStatement('DELETE FROM store_merchant_pages WHERE store_id=:store AND slug=:slug', ['store' => $storeId, 'slug' => $draft->slug]);
                } else {
                    $this->db->executeStatement('UPDATE store_merchant_pages SET published_title=NULL,published_body=NULL,published_layout=NULL,published_at=NULL,revision=:revision,updated_at=CURRENT_TIMESTAMP WHERE store_id=:store AND slug=:slug', ['revision' => Uuid::v7()->toRfc4122(), 'store' => $storeId, 'slug' => $draft->slug]);
                }
                return;
            }
            if ($current === false && (int) $this->db->fetchOne('SELECT count(*) FROM store_merchant_pages WHERE store_id=:store', ['store' => $storeId]) >= 30) {
                throw new InvalidArgumentException('В магазине может быть до 30 информационных страниц.');
            }
            $publish = $action === 'publish';
            $layout = $draft->layout ?? ($current === false ? null : $current['draft_layout']) ?? \App\Tenant\Application\Service\MerchantPageLayout::EMPTY;
            $data = ['store' => $storeId, 'slug' => $draft->slug, 'revision' => Uuid::v7()->toRfc4122(), 'title' => $draft->title, 'body' => $draft->body,
                'draftLayout' => json_encode($layout, JSON_THROW_ON_ERROR),
                'publishedLayout' => $publish ? json_encode($layout, JSON_THROW_ON_ERROR) : ($current === false || $current['published_layout'] === null ? null : json_encode($current['published_layout'], JSON_THROW_ON_ERROR)),
                'publishedTitle' => $publish ? $draft->title : ($current === false ? null : $current['published_title']),
                'publishedBody' => $publish ? $draft->body : ($current === false ? null : $current['published_body']),
                'publishedAt' => $publish ? gmdate('Y-m-d H:i:s') : ($current === false ? null : $current['published_at'])];
            $this->db->executeStatement('INSERT INTO store_merchant_pages (store_id,slug,revision,draft_title,draft_body,draft_layout,published_title,published_body,published_layout,published_at,updated_at) VALUES (:store,:slug,:revision,:title,:body,CAST(:draftLayout AS jsonb),:publishedTitle,:publishedBody,CAST(:publishedLayout AS jsonb),:publishedAt,CURRENT_TIMESTAMP) ON CONFLICT (store_id,slug) DO UPDATE SET revision=EXCLUDED.revision,draft_title=EXCLUDED.draft_title,draft_body=EXCLUDED.draft_body,draft_layout=EXCLUDED.draft_layout,published_title=EXCLUDED.published_title,published_body=EXCLUDED.published_body,published_layout=EXCLUDED.published_layout,published_at=EXCLUDED.published_at,updated_at=EXCLUDED.updated_at', $data);
        });
    }

    public function published(string $storeId, string $slug): ?array
    {
        $row = $this->db->fetchAssociative("SELECT p.slug,p.published_title AS title,p.published_body AS body,p.published_layout AS layout,p.published_at FROM store_merchant_pages p JOIN stores s ON s.id=p.store_id WHERE p.store_id=:store AND p.slug=:slug AND p.published_title IS NOT NULL AND s.status='active' AND s.publication_status='published'", ['store' => $storeId, 'slug' => $slug]);

        return $row === false ? null : $this->hydrate($row);
    }

    public function publishedForModeration(string $storeId, string $slug): ?array
    {
        $row = $this->db->fetchAssociative('SELECT slug,published_title AS title,published_body AS body,published_layout AS layout,published_at FROM store_merchant_pages WHERE store_id=? AND slug=? AND published_title IS NOT NULL', [$storeId, $slug]);
        return $row === false ? null : $this->hydrate($row);
    }

    public function linksForModeration(string $storeId): array
    {
        return $this->db->fetchAllAssociative('SELECT slug,published_title AS title FROM store_merchant_pages WHERE store_id=? AND published_title IS NOT NULL ORDER BY slug', [$storeId]);
    }

    private function hydrate(array $page): array
    {
        foreach (['draft_layout', 'published_layout', 'layout'] as $key) if (isset($page[$key]) && is_string($page[$key])) $page[$key] = json_decode($page[$key], true, 16, JSON_THROW_ON_ERROR);
        return $page;
    }

    public function publicLinks(string $storeId): array
    {
        return $this->db->fetchAllAssociative("SELECT p.slug,p.published_title AS title FROM store_merchant_pages p JOIN stores s ON s.id=p.store_id WHERE p.store_id=:store AND p.published_title IS NOT NULL AND s.status='active' AND s.publication_status='published' ORDER BY p.slug", ['store' => $storeId]);
    }

    private function authorize(string $email, string $storeId): void
    {
        $allowed = $this->db->fetchOne("SELECT u.id FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.email=:email AND u.status='active' AND s.id=:store AND r.code='store_owner' AND r.scope='store' LIMIT 1", ['email' => strtolower(trim($email)), 'store' => $storeId]);
        if ($allowed === false) {
            throw new StoreSettingsAccessDenied('Страницы магазина недоступны.');
        }
    }

    public function storeSlugForHost(string $subdomain): ?string
    {
        $slug = $this->db->fetchOne("SELECT slug FROM stores WHERE status='active' AND publication_status='published' AND (public_subdomain=:subdomain OR (public_subdomain IS NULL AND (domain=:domain OR slug=:subdomain))) ORDER BY CASE WHEN public_subdomain=:subdomain THEN 0 WHEN domain=:domain THEN 1 ELSE 2 END,id LIMIT 1", ['subdomain' => $subdomain, 'domain' => $subdomain . '.shopsbox.ru']);

        return is_string($slug) ? $slug : null;
    }
}
