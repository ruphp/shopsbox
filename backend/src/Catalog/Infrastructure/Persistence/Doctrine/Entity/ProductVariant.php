<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Catalog\Domain\ProductPricingMode;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'product_variants')]
#[ORM\UniqueConstraint(name: 'uniq_product_variants_product_sku', columns: ['product_id', 'sku'])]
#[ORM\Index(name: 'idx_product_variants_tenant', columns: ['tenant_id'])]
#[ORM\Index(name: 'idx_product_variants_store', columns: ['store_id'])]
#[ORM\Index(name: 'idx_product_variants_product', columns: ['product_id'])]
class ProductVariant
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

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(name: 'product_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Product $product;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(length: 120)]
    private string $sku;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $priceAdjustment;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $price;

    #[ORM\Column]
    private bool $active;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column(type: 'json', options: ['jsonb' => true])]
    private array $gallerySettings = [];

    public function __construct(
        string $id,
        Tenant $tenant,
        Store $store,
        Product $product,
        string $name,
        string $sku,
        ?string $priceAdjustment,
        bool $active,
    ) {
        $now = new DateTimeImmutable();

        $this->id = $id;
        $this->tenant = $tenant;
        $this->store = $store;
        $this->product = $product;
        if (!$product->usesVariants()) $product->changePricingMode(ProductPricingMode::INDIVIDUAL);
        $this->name = $name;
        $this->sku = $sku;
        $this->priceAdjustment = $priceAdjustment;
        $this->active = $active;
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->setPrice(self::fromMinor(max(0, self::toMinor($product->price()) + self::toMinor($priceAdjustment ?? '0.00'))));
    }

    public function id(): string
    {
        return $this->id;
    }

    public function product(): Product
    {
        return $this->product;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function sku(): string
    {
        return $this->sku;
    }

    public function priceAdjustment(): ?string
    {
        return $this->priceAdjustment;
    }

    public function price(): string
    {
        if ($this->price !== null) return $this->price;
        if ($this->product->pricingMode() !== ProductPricingMode::SHARED) throw new \LogicException('A variant can inherit a price only in shared pricing mode.');
        return $this->product->price();
    }

    public function ownPrice(): ?string { return $this->price; }

    public function useCommonPrice(): void
    {
        if ($this->product->pricingMode() !== ProductPricingMode::SHARED) throw new \InvalidArgumentException('Общая цена для этого товара не включена.');
        $this->price = null;
        $this->priceAdjustment = null;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function setPrice(string $price): void
    {
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $price)) {
            throw new \InvalidArgumentException('Цена варианта должна быть неотрицательным числом, не более двух знаков после запятой.');
        }
        $minor = self::toMinor($price);
        $this->price = self::fromMinor($minor);
        // Keep the legacy column readable during the transition; price is authoritative.
        $this->priceAdjustment = self::fromMinor($minor - self::toMinor($this->product->price()));
        $this->updatedAt = new DateTimeImmutable();
    }

    public function active(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        if ($this->active === $active) return;
        $this->active = $active;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function gallerySettings(): array { return $this->gallerySettings; }

    public function updateGallery(array $settings): void
    {
        $this->gallerySettings = $settings;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function update(string $name, string $sku, ?string $priceAdjustment, bool $active): void
    {
        $this->name = $name;
        $this->sku = $sku;
        $this->priceAdjustment = $priceAdjustment;
        $this->setPrice(self::fromMinor(max(0, self::toMinor($this->product->price()) + self::toMinor($priceAdjustment ?? '0.00'))));
        $this->active = $active;
        $this->updatedAt = new DateTimeImmutable();
    }

    private static function toMinor(string $amount): int
    {
        $negative = str_starts_with($amount, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($amount, '-'), 2), 2, '');
        $minor = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        return $negative ? -$minor : $minor;
    }

    private static function fromMinor(int $amount): string
    {
        return ($amount < 0 ? '-' : '').intdiv(abs($amount), 100).'.'.str_pad((string) (abs($amount) % 100), 2, '0', STR_PAD_LEFT);
    }
}
