<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Entity;

use App\Sales\Domain\InvalidOrderTransition;
use App\Sales\Domain\OrderStatus;
use App\Sales\Domain\OrderStatusConflict;
use App\Sales\Domain\DeliveryQuote;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'customer_orders')]
#[ORM\UniqueConstraint(name: 'uniq_customer_orders_store_number', columns: ['store_id', 'number'])]
#[ORM\UniqueConstraint(name: 'uniq_customer_orders_store_checkout', columns: ['store_id', 'checkout_key'])]
#[ORM\Index(name: 'idx_customer_orders_tenant_created', columns: ['tenant_id', 'created_at'])]
#[ORM\Index(name: 'idx_customer_orders_store_created', columns: ['store_id', 'created_at'])]
class CustomerOrder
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

    #[ORM\Column(length: 32)]
    private string $number;

    #[ORM\Column(length: 32)]
    private string $status = 'new';

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $checkoutKey = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $checkoutFingerprint = null;

    #[ORM\Column(nullable: true)]
    private ?int $itemsTotalMinor = null;

    #[ORM\Column]
    private int $discountMinor = 0;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $discountSnapshot = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $deliveryMethod = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $deliveryLabel = null;

    #[ORM\Column(nullable: true)]
    private ?int $deliveryPriceMinor = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $deliveryAddress = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $deliveryInstructions = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $shippingSnapshot = null;

    #[ORM\Column(length: 120)]
    private string $customerName;

    #[ORM\Column(length: 180)]
    private string $customerEmail;

    #[ORM\Column(length: 40)]
    private string $customerPhone;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $comment;

    #[ORM\Column]
    private int $totalMinor;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    /** @var Collection<int, CustomerOrderItem> */
    #[ORM\OneToMany(mappedBy: 'order', targetEntity: CustomerOrderItem::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $items;

    /** @var Collection<int, OrderStatusChange> */
    #[ORM\OneToMany(mappedBy: 'order', targetEntity: OrderStatusChange::class, cascade: ['persist'])]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $statusChanges;

    public function __construct(
        string $id,
        Tenant $tenant,
        Store $store,
        string $number,
        string $customerName,
        string $customerEmail,
        string $customerPhone,
        ?string $comment,
        int $totalMinor,
        string $currency,
        ?string $checkoutKey = null,
        ?string $checkoutFingerprint = null,
        ?DeliveryQuote $delivery = null,
        ?int $itemsTotalMinor = null,
        int $discountMinor = 0,
        ?array $discountSnapshot = null,
    ) {
        $this->id = $id;
        $this->tenant = $tenant;
        $this->store = $store;
        $this->number = $number;
        $this->customerName = $customerName;
        $this->customerEmail = $customerEmail;
        $this->customerPhone = $customerPhone;
        $this->comment = $comment;
        $this->totalMinor = $totalMinor;
        $this->currency = $currency;
        $this->checkoutKey = $checkoutKey;
        $this->checkoutFingerprint = $checkoutFingerprint;
        $this->itemsTotalMinor = $itemsTotalMinor;
        $this->discountMinor = $discountMinor;
        $this->discountSnapshot = $discountSnapshot;
        $this->deliveryMethod = $delivery?->method;
        $this->deliveryLabel = $delivery?->label;
        $this->deliveryPriceMinor = $delivery?->priceMinor;
        $this->deliveryAddress = $delivery?->address;
        $this->deliveryInstructions = $delivery?->instructions;
        $this->shippingSnapshot = $delivery?->shippingSnapshot;
        $this->createdAt = new DateTimeImmutable();
        $this->items = new ArrayCollection();
        $this->statusChanges = new ArrayCollection();
    }

    public function id(): string { return $this->id; }
    public function number(): string { return $this->number; }
    public function status(): string { return $this->status; }
    public function checkoutFingerprint(): ?string { return $this->checkoutFingerprint; }
    public function itemsTotalMinor(): ?int { return $this->itemsTotalMinor; }
    public function discountMinor(): int { return $this->discountMinor; }
    public function discountSnapshot(): ?array { return $this->discountSnapshot; }

    public function delivery(): ?DeliveryQuote
    {
        return $this->deliveryMethod === null ? null : new DeliveryQuote(
            $this->deliveryMethod, $this->deliveryLabel ?? $this->deliveryMethod,
            $this->deliveryPriceMinor, $this->deliveryAddress ?? '', $this->deliveryInstructions ?? '', $this->shippingSnapshot,
        );
    }
    public function customerName(): string { return $this->customerName; }
    public function customerEmail(): string { return $this->customerEmail; }
    public function customerPhone(): string { return $this->customerPhone; }
    public function comment(): ?string { return $this->comment; }
    public function totalMinor(): int { return $this->totalMinor; }
    public function currency(): string { return $this->currency; }
    public function createdAt(): DateTimeImmutable { return $this->createdAt; }

    /** @return list<CustomerOrderItem> */
    public function items(): array { return $this->items->toArray(); }

    public function addItem(CustomerOrderItem $item): void
    {
        $this->items->add($item);
    }

    /** @return list<OrderStatusChange> */
    public function statusChanges(): array { return $this->statusChanges->toArray(); }

    public function changeStatus(string $changeId, OrderStatus $expected, OrderStatus $target, User $actor, ?string $note): bool
    {
        $note = trim((string) $note);
        if (mb_strlen($note) > 1000 || ($target === OrderStatus::Cancelled && $note === '')) {
            throw new InvalidOrderTransition('Укажите причину отмены или комментарий не длиннее 1000 символов.');
        }
        if ($this->status === $target->value) {
            return false;
        }
        if ($this->status !== $expected->value) {
            throw new OrderStatusConflict('Заказ уже изменен. Обновите страницу и проверьте его статус.');
        }
        if (!in_array($target, $expected->next(), true)) {
            throw new InvalidOrderTransition('Этот переход статуса недоступен.');
        }

        $this->statusChanges->add(new OrderStatusChange(
            $changeId, $this, $actor, $this->status, $target->value, $note === '' ? null : $note,
        ));
        $this->status = $target->value;

        return true;
    }
}
