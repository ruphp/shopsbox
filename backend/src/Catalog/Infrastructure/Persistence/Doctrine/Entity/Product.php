<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Entity;

use App\Catalog\Domain\ProductStatus;
use App\Catalog\Domain\ProductWeight;
use App\Catalog\Domain\ProductPublicationStatus;
use App\Catalog\Domain\ProductPricingMode;
use App\Catalog\Infrastructure\Persistence\Doctrine\Repository\DoctrineProductRepository;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DoctrineProductRepository::class)]
#[ORM\Table(name: 'products')]
#[ORM\UniqueConstraint(name: 'uniq_products_store_slug', columns: ['store_id', 'slug'])]
#[ORM\UniqueConstraint(name: 'uniq_products_store_sku', columns: ['store_id', 'sku'])]
#[ORM\Index(name: 'idx_products_tenant', columns: ['tenant_id'])]
#[ORM\Index(name: 'idx_products_store', columns: ['store_id'])]
#[ORM\Index(name: 'idx_products_category', columns: ['category_id'])]
#[ORM\Index(name: 'idx_products_status', columns: ['status'])]
#[ORM\Index(name: 'idx_products_store_views', columns: ['store_id', 'view_count'])]
class Product
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: Store::class)]
    #[ORM\JoinColumn(name: 'store_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Store $store;

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(name: 'category_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Category $category;

    #[ORM\Column(length: 180)]
    private string $name;

    #[ORM\Column(length: 140)]
    private string $slug;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $sku = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
    private string $price;

    #[ORM\Column(length: 16, enumType: ProductPricingMode::class, options: ['default' => 'simple'])]
    private ProductPricingMode $pricingMode = ProductPricingMode::SIMPLE;

    #[ORM\Column(name: 'weight_value', type: 'decimal', precision: 12, scale: 3, nullable: true)]
    private ?string $weight = null;

    #[ORM\Column(name: 'weight_unit', length: 2, options: ['default' => 'g'])]
    private string $weightUnit = 'g';

    #[ORM\Column(length: 32, enumType: ProductStatus::class)]
    private ProductStatus $status;

    #[ORM\Column(length: 32, enumType: ProductPublicationStatus::class)]
    private ProductPublicationStatus $publicationStatus = ProductPublicationStatus::DRAFT;

    #[ORM\Column(length: 36, nullable: true)]
    private ?string $publicationSubmittedBy = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $publicationSubmittedAt = null;

    #[ORM\Column(length: 36, nullable: true)]
    private ?string $publicationReviewedBy = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $publicationReviewedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $publicationReviewReason = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column(options: ['default' => 0])]
    private int $viewCount = 0;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $merchandising = null;

    public function merchandising(): array { return $this->merchandising ?? []; }

    public function changeMerchandising(array $settings): void
    {
        $this->merchandising = \App\Catalog\Domain\ProductMerchandising::normalize($settings);
        $this->updatedAt = new DateTimeImmutable();
    }

    public function __construct(
        string $id,
        Tenant $tenant,
        Store $store,
        ?Category $category,
        string $name,
        string $slug,
        ?string $description,
        ProductStatus $status,
        string $price = '0.00',
        ProductPricingMode $pricingMode = ProductPricingMode::SIMPLE,
    ) {
        $now = new DateTimeImmutable();

        $this->id = $id;
        $this->tenant = $tenant;
        $this->store = $store;
        $this->category = $category;
        $this->name = $name;
        $this->slug = $slug;
        $this->description = $description;
        $this->price = $price;
        $this->pricingMode = $pricingMode;
        $this->status = $status;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function store(): Store
    {
        return $this->store;
    }

    public function category(): ?Category
    {
        return $this->category;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function sku(): ?string { return $this->sku; }

    public function changeSku(string $sku): void
    {
        $this->sku = $sku;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function price(): string
    {
        return $this->price;
    }

    public function pricingMode(): ProductPricingMode { return $this->pricingMode; }

    public function usesVariants(): bool { return $this->pricingMode->usesVariants(); }

    public function changePricingMode(ProductPricingMode $mode): void
    {
        $this->pricingMode = $mode;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function weight(): ?string { return $this->weight; }

    public function weightUnit(): string { return $this->weightUnit; }

    public function changeWeight(ProductWeight $weight): void
    {
        $this->weight = $weight->value;
        $this->weightUnit = $weight->unit;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function status(): ProductStatus
    {
        return $this->status;
    }

    public function publicationStatus(): ProductPublicationStatus
    {
        return $this->publicationStatus;
    }

    public function publicationSubmittedAt(): ?DateTimeImmutable
    {
        return $this->publicationSubmittedAt;
    }

    public function publicationReviewReason(): ?string
    {
        return $this->publicationReviewReason;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function viewCount(): int
    {
        return $this->viewCount;
    }

    public function updateDetails(?Category $category, string $name, string $slug, ?string $description, string $price): void
    {
        $this->category = $category;
        $this->name = $name;
        $this->slug = $slug;
        $this->description = $description;
        $this->price = $price;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function changeStatus(ProductStatus $status): void
    {
        $this->status = $status;
        if ($status === ProductStatus::ACTIVE && $this->publicationStatus === ProductPublicationStatus::DRAFT) {
            $this->approvePublication(null);
        }
        $this->updatedAt = new DateTimeImmutable();
    }

    public function submitForPublicationReview(?string $submittedBy): void
    {
        $this->publicationStatus = ProductPublicationStatus::PENDING_REVIEW;
        $this->publicationSubmittedBy = $submittedBy;
        $this->publicationSubmittedAt = new DateTimeImmutable();
        $this->publicationReviewedBy = null;
        $this->publicationReviewedAt = null;
        $this->publicationReviewReason = null;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function approvePublication(?string $reviewedBy): void
    {
        $this->publicationStatus = ProductPublicationStatus::PUBLISHED;
        $this->publicationReviewedBy = $reviewedBy;
        $this->publicationReviewedAt = new DateTimeImmutable();
        $this->publicationReviewReason = null;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function rejectPublication(?string $reviewedBy, string $reason): void
    {
        $this->publicationStatus = ProductPublicationStatus::REJECTED;
        $this->publicationReviewedBy = $reviewedBy;
        $this->publicationReviewedAt = new DateTimeImmutable();
        $this->publicationReviewReason = $reason;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function blockPublication(?string $reviewedBy, string $reason): void
    {
        $this->publicationStatus = ProductPublicationStatus::BLOCKED;
        $this->publicationReviewedBy = $reviewedBy;
        $this->publicationReviewedAt = new DateTimeImmutable();
        $this->publicationReviewReason = $reason;
        $this->updatedAt = new DateTimeImmutable();
    }
}
