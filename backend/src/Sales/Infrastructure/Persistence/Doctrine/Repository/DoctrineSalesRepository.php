<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Repository;

use App\Catalog\Domain\ProductPublicationStatus;
use App\Catalog\Domain\ProductStatus;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductImage;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant;
use App\Sales\Application\Contracts\SalesRepository;
use App\Sales\Application\Contracts\OrderWorkflowRepository;
use App\Sales\Application\Contracts\DeliverySettingsRepository;
use App\Sales\Application\Dto\CartItemView;
use App\Sales\Application\Dto\CartLineInput;
use App\Sales\Application\Dto\CartView;
use App\Sales\Application\Dto\CheckoutInput;
use App\Sales\Application\Dto\CompletedCheckout;
use App\Sales\Application\Dto\OrderItemView;
use App\Sales\Application\Dto\OrderView;
use App\Sales\Application\Dto\OrderStatusChangeView;
use App\Sales\Application\Exception\OwnerOrderNotFound;
use App\Sales\Application\Exception\InvalidCheckout;
use App\Sales\Domain\OrderStatus;
use App\Sales\Application\UseCase\CheckoutShippingUseCase;
use App\Sales\Infrastructure\Persistence\Doctrine\Entity\CustomerOrder;
use App\Sales\Infrastructure\Persistence\Doctrine\Entity\CustomerOrderItem;
use App\Sales\Infrastructure\Persistence\Doctrine\Entity\OrderStatusChange;
use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\UserRoleAssignment;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineSalesRepository implements SalesRepository, OrderWorkflowRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private DeliverySettingsRepository $deliverySettings,
        private ?CheckoutShippingUseCase $shipping = null,
        private ?\App\Commerce\Inventory\InventoryService $inventory = null,
        private ?\App\Commerce\Notifications\NotificationEvents $notifications = null,
        private ?\App\Commerce\Promotions\CouponService $coupons = null,
    )
    {
    }

    public function buildCart(string $storeSlug, array $lines): ?CartView
    {
        $store = $this->entityManager->getRepository(Store::class)->findOneBy([
            'slug' => $storeSlug,
            'status' => 'active',
            'publicationStatus' => 'published',
        ]);
        if (!$store instanceof Store) {
            return null;
        }

        $items = [];
        $total = 0;
        foreach ($lines as $line) {
            if (!$line instanceof CartLineInput || $line->quantity < 1 || $line->quantity > 99) {
                continue;
            }

            $product = $this->entityManager->createQueryBuilder()
                ->select('product')
                ->from(Product::class, 'product')
                ->where('product.id = :productId')
                ->andWhere('IDENTITY(product.store) = :storeId')
                ->andWhere('product.status = :status')
                ->andWhere('product.publicationStatus = :publicationStatus')
                ->setParameter('productId', $line->productId)
                ->setParameter('storeId', $store->id())
                ->setParameter('status', ProductStatus::ACTIVE)
                ->setParameter('publicationStatus', ProductPublicationStatus::PUBLISHED)
                ->getQuery()
                ->getOneOrNullResult();
            if (!$product instanceof Product) {
                continue;
            }

            $variant = null;
            if ($line->variantId !== null) {
                if (!$product->usesVariants()) continue;
                $variant = $this->entityManager->getRepository(ProductVariant::class)->findOneBy([
                    'id' => $line->variantId,
                    'product' => $product,
                    'active' => true,
                ]);
                if (!$variant instanceof ProductVariant) {
                    continue;
                }
            } elseif ($product->usesVariants()) {
                continue;
            }

            $unitPrice = $this->toMinor($variant instanceof ProductVariant ? $variant->price() : $product->price());
            $unitPrice = max(0, $unitPrice);
            $lineTotal = $unitPrice * $line->quantity;
            $key = $product->id() . ':' . ($variant instanceof ProductVariant ? $variant->id() : 'base');
            $items[] = new CartItemView(
                $key,
                $product->id(),
                $variant?->id(),
                $product->name(),
                $product->slug(),
                $variant?->name(),
                $this->firstImageUrl($product),
                $unitPrice,
                $line->quantity,
                $lineTotal,
                $this->inventory?->available($store->id(),$product->id(),$variant?->id()),
            );
            $total += $lineTotal;
        }

        return new CartView(
            new StorefrontStoreView(
                $store->id(),
                $store->tenant()->id(),
                $store->name(),
                $store->slug(),
                $store->publicDomain(),
                $store->themeSettings(),
                $store->defaultCurrency(),
                $store->contactEmail(),
                $store->contactPhone(),
                $store->contactCity(),
                $store->contactAddress(),
            ),
            $items,
            $total,
            $store->defaultCurrency(),
            $this->deliverySettings->findForStore($store->id()),
        );
    }

    public function create(string $id, string $number, CheckoutInput $input, CartView $cart): OrderView
    {
        return $this->entityManager->getConnection()->transactional(function () use ($id, $number, $input, $cart): OrderView {
            $this->entityManager->getConnection()->executeQuery(
                'SELECT pg_advisory_xact_lock(hashtextextended(:checkoutLock, 0))',
                ['checkoutLock' => $cart->store->id . ':' . $input->checkoutKey],
            );
            $existing = $this->findCheckout($input->storeSlug, $input->checkoutKey);
            if ($existing !== null) {
                if (!hash_equals($existing->fingerprint, $input->fingerprint())) {
                    throw new InvalidCheckout('checkout', 'Эта форма уже использована для другого заказа. Обновите корзину.');
                }

                return $existing->order;
            }

            if(($cart->discount?->code ?? '')!==$input->couponCode) throw new InvalidCheckout('coupon','Обновите условия промокода в корзине.');
            if($cart->discount!==null && $this->coupons===null) throw new InvalidCheckout('coupon','Промокоды временно недоступны.');
            $this->coupons?->claim($cart);
            $order = $this->createSnapshot($id, $number, $input, $cart);
            $this->entityManager->flush();
            $this->coupons?->record($cart,$id);
            $this->inventory?->reserve($id, $cart);
            $this->notifications?->record($cart->store->id,'order_created','order:'.$id,$id);

            return $order;
        });
    }

    public function findCheckout(string $storeSlug, string $checkoutKey): ?CompletedCheckout
    {
        $order = $this->entityManager->createQueryBuilder()
            ->select('customerOrder', 'items')
            ->from(CustomerOrder::class, 'customerOrder')
            ->innerJoin('customerOrder.store', 'store')
            ->leftJoin('customerOrder.items', 'items')
            ->where('store.slug = :storeSlug AND customerOrder.checkoutKey = :checkoutKey')
            ->setParameter('storeSlug', $storeSlug)
            ->setParameter('checkoutKey', $checkoutKey)
            ->getQuery()
            ->getOneOrNullResult();

        return $order instanceof CustomerOrder
            ? new CompletedCheckout($this->mapOrder($order), $order->checkoutFingerprint() ?? '')
            : null;
    }

    private function createSnapshot(string $id, string $number, CheckoutInput $input, CartView $cart): OrderView
    {
        $delivery = $input->deliveryMethod === 'apiship'
            ? ($this->shipping?->resolve($cart, $input->shippingSessionHash, $input->shippingOfferId) ?? throw new InvalidCheckout('delivery', 'Расчет доставки недоступен.'))
            : $cart->deliverySettings->quote($input->deliveryMethod, $input->deliveryAddress, $cart->totalMinor);
        $tenant = $this->entityManager->getReference(Tenant::class, $cart->store->tenantId);
        $store = $this->entityManager->getReference(Store::class, $cart->store->id);
        $order = new CustomerOrder(
            $id,
            $tenant,
            $store,
            $number,
            $input->customerName,
            $input->customerEmail,
            $input->customerPhone,
            $input->comment,
            $cart->payableItemsMinor() + ($delivery->priceMinor ?? 0),
            $cart->currency,
            $input->checkoutKey,
            $input->fingerprint(),
            $delivery,
            $cart->totalMinor,
            $cart->discount?->amountMinor ?? 0,
            $cart->discount?->snapshot(),
        );
        foreach ($cart->items as $position => $item) {
            $order->addItem(new CustomerOrderItem(
                Uuid::v7()->toRfc4122(),
                $order,
                $item->productId,
                $item->variantId,
                $item->productName,
                $item->variantName,
                $item->unitPriceMinor,
                $item->quantity,
                $position,
            ));
        }
        $this->entityManager->persist($order);

        return $this->mapOrder($order);
    }

    public function listByOwnerEmail(string $ownerEmail): array
    {
        $orders = $this->ownerOrdersQuery($ownerEmail)
            ->addSelect('items', 'changes')
            ->leftJoin('customerOrder.items', 'items')
            ->leftJoin('customerOrder.statusChanges', 'changes')
            ->orderBy('customerOrder.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(fn (CustomerOrder $order): OrderView => $this->mapOrder($order), $orders);
    }

    public function changeStatusForOwner(
        string $ownerEmail,
        string $storeId,
        string $orderId,
        OrderStatus $expectedStatus,
        OrderStatus $targetStatus,
        ?string $note,
    ): bool {
        return $this->entityManager->wrapInTransaction(function () use ($ownerEmail, $storeId, $orderId, $expectedStatus, $targetStatus, $note): bool {
            $order = $this->ownerOrdersQuery($ownerEmail)
                ->andWhere('customerOrder.id = :orderId')
                ->andWhere('IDENTITY(customerOrder.store) = :storeId')
                ->setParameter('orderId', $orderId)
                ->setParameter('storeId', $storeId)
                ->getQuery()
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->getOneOrNullResult();
            $actor = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $ownerEmail, 'status' => 'active']);
            if (!$order instanceof CustomerOrder || !$actor instanceof User) {
                throw new OwnerOrderNotFound('Заказ не найден.');
            }

            $changed = $order->changeStatus(Uuid::v7()->toRfc4122(), $expectedStatus, $targetStatus, $actor, $note);
            if ($changed) $this->inventory?->settle($storeId, $orderId, $targetStatus->value);
            if ($changed) $this->notifications?->record($storeId,'order_status','status:'.$orderId.':'.$targetStatus->value,$orderId);
            return $changed;
        });
    }

    private function ownerOrdersQuery(string $email): QueryBuilder
    {
        $permission = $this->entityManager->createQueryBuilder()
            ->select('assignment.id')
            ->from(UserRoleAssignment::class, 'assignment')
            ->innerJoin('assignment.user', 'actor')
            ->innerJoin('assignment.role', 'role')
            ->where('assignment.store = customerOrder.store AND assignment.tenant = customerOrder.tenant')
            ->andWhere('actor.email = :ownerEmail')
            ->andWhere('actor.status = :actorStatus')
            ->andWhere('IDENTITY(actor.tenant) = IDENTITY(customerOrder.tenant)')
            ->andWhere('role.code = :ownerRole AND role.scope = :roleScope');

        // Keep permission joins inside EXISTS so a write lock covers only this order.
        return $this->entityManager->createQueryBuilder()
            ->select('customerOrder')
            ->from(CustomerOrder::class, 'customerOrder')
            ->where('EXISTS (' . $permission->getDQL() . ')')
            ->setParameter('ownerEmail', $email)
            ->setParameter('actorStatus', 'active')
            ->setParameter('ownerRole', 'store_owner')
            ->setParameter('roleScope', 'store');
    }

    private function mapOrder(CustomerOrder $order): OrderView
    {
        return new OrderView(
            $order->id(),
            $order->number(),
            $order->status(),
            $order->customerName(),
            $order->customerEmail(),
            $order->customerPhone(),
            $order->comment(),
            $order->totalMinor(),
            $order->currency(),
            $order->createdAt()->format(DATE_ATOM),
            array_map(static fn (CustomerOrderItem $item): OrderItemView => new OrderItemView(
                $item->productName(),
                $item->variantName(),
                $item->unitPriceMinor(),
                $item->quantity(),
                $item->lineTotalMinor(),
            ), $order->items()),
            array_map(static fn (OrderStatusChange $change): OrderStatusChangeView => new OrderStatusChangeView(
                OrderStatus::tryFrom($change->fromStatus())?->label() ?? $change->fromStatus(),
                OrderStatus::tryFrom($change->toStatus())?->label() ?? $change->toStatus(),
                $change->actorName(),
                $change->note(),
                $change->createdAt()->format(DATE_ATOM),
            ), $order->statusChanges()),
            $order->delivery(),
            $order->itemsTotalMinor(),
            $order->discountMinor(),
            $order->discountSnapshot(),
        );
    }

    private function firstImageUrl(Product $product): ?string
    {
        $image = $this->entityManager->createQueryBuilder()
            ->select('image')
            ->from(ProductImage::class, 'image')
            ->where('image.product = :product')
            ->andWhere('image.deletedAt IS NULL')
            ->setParameter('product', $product)
            ->orderBy('image.primaryImage', 'DESC')
            ->addOrderBy('image.position', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $image instanceof ProductImage ? $image->publicUrl() : null;
    }

    private function toMinor(string $amount): int
    {
        $negative = str_starts_with($amount, '-');
        $amount = ltrim($amount, '+-');
        [$major, $minor] = array_pad(explode('.', $amount, 2), 2, '0');
        $value = ((int) $major * 100) + (int) str_pad(substr($minor, 0, 2), 2, '0');

        return $negative ? -$value : $value;
    }
}
