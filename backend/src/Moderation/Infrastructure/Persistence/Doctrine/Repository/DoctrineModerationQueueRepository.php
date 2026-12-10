<?php

declare(strict_types=1);

namespace App\Moderation\Infrastructure\Persistence\Doctrine\Repository;

use App\Catalog\Domain\ProductPublicationStatus;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Moderation\Application\Contracts\ModerationQueueRepository;
use App\Moderation\Application\Dto\ModerationProductView;
use App\Moderation\Application\Dto\ModerationStoreView;
use App\Moderation\Infrastructure\Persistence\Doctrine\Entity\ModeratorActionLog;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineModerationQueueRepository implements ModerationQueueRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function pendingProducts(): array
    {
        $products = $this->entityManager->createQueryBuilder()
            ->select('product', 'store')
            ->from(Product::class, 'product')
            ->join('product.store', 'store')
            ->where('product.publicationStatus = :status')
            ->setParameter('status', ProductPublicationStatus::PENDING_REVIEW)
            ->orderBy('product.updatedAt', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(fn (Product $product): ModerationProductView => new ModerationProductView(
            $product->id(),
            $product->store()->id(),
            $product->store()->name(),
            $product->name(),
            $product->slug(),
            $product->publicationStatus()->value,
            'Первая публикация или изменение карточки товара.',
            $product->publicationReviewReason(),
            $product->publicationSubmittedAt()?->format('Y-m-d H:i'),
        ), $products);
    }

    public function pendingStores(): array
    {
        $launched = $this->entityManager->getConnection()->fetchFirstColumn("SELECT id FROM stores WHERE (theme_settings->'launch_setup'->>'review_pending'='true' OR theme_settings->'indexing'->>'status'='pending') AND publication_status='published'");
        $stores = $this->entityManager->createQueryBuilder()
            ->select('store')
            ->from(Store::class, 'store')
            ->where('store.publicationStatus = :status OR store.id IN (:launched)')
            ->setParameter('launched', $launched ?: ['00000000-0000-0000-0000-000000000000'])
            ->setParameter('status', 'pending_review')
            ->orderBy('store.updatedAt', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(fn (Store $store): ModerationStoreView => new ModerationStoreView(
            $store->id(),
            $store->name(),
            $store->publicSubdomain(),
            $store->publicationStatus(),
            ($store->themeSettings()['indexing']['status'] ?? '') === 'pending' ? 'Заявка на разрешение индексации. Сайт уже работает по ссылке.' : 'Публикация магазина на поддомене ShopsBox.',
            $store->publicationReviewReason(),
            $store->publicationTermsAcceptedAt()?->format('Y-m-d H:i'),
        ), $stores);
    }

    public function storeForReview(string $storeId, int $page = 1): ?ModerationStoreView
    {
        $store = $this->entityManager->find(Store::class, $storeId);
        if (!$store instanceof Store || $page < 1 || $page > 100000) return null;
        $query = $this->entityManager->createQueryBuilder()->select('product')->from(Product::class, 'product')
            ->where('product.store = :store')->andWhere('product.tenant = :tenant')
            ->setParameter('store', $store)->setParameter('tenant', $store->tenant());
        $count = clone $query;
        $total = (int) $count->select('COUNT(product.id)')->getQuery()->getSingleScalarResult();
        $published = clone $query;
        $publishedCount = (int) $published->select('COUNT(product.id)')->andWhere('product.status = :active')->andWhere('product.publicationStatus = :published')
            ->setParameter('active', \App\Catalog\Domain\ProductStatus::ACTIVE)->setParameter('published', ProductPublicationStatus::PUBLISHED)->getQuery()->getSingleScalarResult();
        if ($page > max(1, (int) ceil($total / 50))) return null;
        $products = $query->orderBy('product.createdAt', 'DESC')->addOrderBy('product.id', 'DESC')
            ->setFirstResult(($page - 1) * 50)->setMaxResults(50)->getQuery()->getResult();
        return new ModerationStoreView(
            $store->id(), $store->name(), $store->publicSubdomain(), $store->publicationStatus(),
            'Публикация магазина на поддомене ShopsBox.', $store->publicationReviewReason(),
            $store->publicationTermsAcceptedAt()?->format('d.m.Y H:i'),
            [
                'owner_name' => $store->publicationOwnerName(), 'email' => $store->publicationEmail(), 'phone' => $store->publicationPhone(),
                'description' => $store->publicDescription(), 'contact_email' => $store->contactEmail(), 'contact_phone' => $store->contactPhone(),
                'city' => $store->contactCity(), 'address' => $store->contactAddress(), 'legal_name' => $store->sellerLegalName(),
                'inn' => $store->sellerInn(), 'legal_text' => $store->sellerLegalText(), 'delivery' => $store->deliveryText(), 'payment' => $store->paymentText(),
                'published_count' => $publishedCount,
            ],
            array_map(static fn (Product $product): array => [
                'id' => $product->id(), 'name' => $product->name(), 'slug' => $product->slug(), 'price' => $product->price(),
                'status' => $product->status()->value, 'publicationStatus' => $product->publicationStatus()->value, 'sku' => $product->sku(),
            ], $products),
            $total, $page,
            new \App\Storefront\Application\Dto\StorefrontStoreView(
                $store->id(), $store->tenant()->id(), $store->name(), $store->slug(), $store->publicSubdomain() !== null ? $store->publicSubdomain().'.shopsbox.ru' : $store->domain(),
                $store->themeSettings(), $store->defaultCurrency(), $store->contactEmail(), $store->contactPhone(), $store->contactCity(), $store->contactAddress(),
            ),
        );
    }

    public function reviewProduct(string $productId, string $decision, string $reason, ?string $reviewedBy): bool
    {
        $product = $this->entityManager->find(Product::class, $productId);
        if (!$product instanceof Product) {
            return false;
        }

        match ($decision) {
            'approve' => $product->approvePublication($reviewedBy),
            'reject' => $product->rejectPublication($reviewedBy, $reason),
            'block' => $product->blockPublication($reviewedBy, $reason),
            default => null,
        };

        return true;
    }

    public function reviewStore(string $storeId, string $decision, string $reason, ?string $reviewedBy): bool
    {
        $store = $this->entityManager->find(Store::class, $storeId);
        if (!$store instanceof Store) {
            return false;
        }
        $theme = $store->themeSettings();
        if (($theme['indexing']['status'] ?? '') === 'pending' && in_array($decision, ['approve','reject'], true)) {
            $theme['indexing'] = ['status'=>$decision === 'approve' ? 'approved' : 'rejected', 'reviewed_at'=>gmdate(DATE_ATOM), 'reviewed_by'=>$reviewedBy, 'reason'=>$reason];
            unset($theme['launch_setup']['review_pending']);
            $store->updateThemeSettings($theme);
            return true;
        }
        if (isset($theme['launch_setup']['review_pending'])) {
            unset($theme['launch_setup']['review_pending']);
            $store->updateThemeSettings($theme);
        }
        if ($decision === 'approve') {
            $published = (int) $this->entityManager->createQueryBuilder()->select('COUNT(product.id)')->from(Product::class, 'product')
                ->where('product.store = :store')->andWhere('product.status = :active')->andWhere('product.publicationStatus = :published')
                ->setParameter('store', $store)->setParameter('active', \App\Catalog\Domain\ProductStatus::ACTIVE)->setParameter('published', ProductPublicationStatus::PUBLISHED)->getQuery()->getSingleScalarResult();
            if ($published < 1) throw new \RuntimeException('В магазине нет опубликованных товаров. Попросите владельца опубликовать хотя бы один товар.');
        }

        match ($decision) {
            'approve' => $store->approvePublication($reviewedBy),
            'reject' => $store->rejectPublication($reviewedBy, $reason),
            'block' => $store->blockPublication($reviewedBy, $reason),
            default => null,
        };

        return true;
    }

    public function logAction(string $itemType, string $itemId, string $decision, string $reason, ?string $moderatorId): void
    {
        $this->entityManager->persist(new ModeratorActionLog(
            Uuid::v7()->toRfc4122(),
            $moderatorId ?? 'dev-moderator',
            $itemType,
            $itemId,
            $decision,
            $reason !== '' ? $reason : null,
        ));
    }
}
