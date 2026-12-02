<?php

declare(strict_types=1);

namespace App\Tests\Sales\Application\UseCase;

use App\Sales\Application\Contracts\EntityFlusher;
use App\Sales\Application\Contracts\SalesRepository;
use App\Sales\Application\Contracts\UuidGenerator;
use App\Sales\Application\Dto\CartItemView;
use App\Sales\Application\Dto\CartLineInput;
use App\Sales\Application\Dto\CartView;
use App\Sales\Application\Dto\CheckoutInput;
use App\Sales\Application\Dto\CompletedCheckout;
use App\Sales\Application\Dto\OrderView;
use App\Sales\Application\Exception\InvalidCheckout;
use App\Sales\Application\UseCase\CheckoutUseCase;
use App\Storefront\Application\Dto\StorefrontStoreView;
use PHPUnit\Framework\TestCase;

final class CheckoutUseCaseTest extends TestCase
{
    public function testCreatesOrderWithNormalizedCustomerData(): void
    {
        $repository = new CheckoutSalesRepository($this->cart());
        $flusher = new CheckoutFlusher();
        $useCase = new CheckoutUseCase($repository, $flusher, new CheckoutUuidGenerator());

        $order = $useCase->execute(new CheckoutInput(
            'demo-store',
            [new CartLineInput('product-id', null, 2)],
            '  Иван  ',
            ' IVAN@EXAMPLE.RU ',
            '8 (912) 345-67-89',
            ' Позвонить вечером ',
            str_repeat('a', 64),
            $this->cart()->signature(),
        ));

        self::assertSame('Иван', $order->customerName);
        self::assertSame('ivan@example.ru', $order->customerEmail);
        self::assertSame('+79123456789', $order->customerPhone);
        self::assertSame('Позвонить вечером', $order->comment);
        self::assertSame(1, $flusher->calls);
        self::assertNotNull($repository->receivedInput);
    }

    public function testRejectsInvalidEmailBeforeCreatingOrder(): void
    {
        $repository = new CheckoutSalesRepository($this->cart());
        $useCase = new CheckoutUseCase($repository, new CheckoutFlusher(), new CheckoutUuidGenerator());

        $this->expectException(InvalidCheckout::class);
        $this->expectExceptionMessage('Укажите корректный email.');
        $useCase->execute(new CheckoutInput('demo-store', [], 'Иван', 'not-email', '+79123456789', null, str_repeat('a', 64), $this->cart()->signature()));
    }

    public function testRejectsEmptyCart(): void
    {
        $repository = new CheckoutSalesRepository(new CartView($this->store(), [], 0, 'RUB'));
        $useCase = new CheckoutUseCase($repository, new CheckoutFlusher(), new CheckoutUuidGenerator());

        $this->expectException(InvalidCheckout::class);
        $this->expectExceptionMessage('Корзина пуста');
        $useCase->execute(new CheckoutInput('demo-store', [], 'Иван', 'ivan@example.ru', '+79123456789', null, str_repeat('a', 64), $this->cart()->signature()));
    }

    public function testRetryRestoresSnapshotWithoutBuildingCartOrFlushingAgain(): void
    {
        $repository = new CheckoutSalesRepository($this->cart());
        $flusher = new CheckoutFlusher();
        $useCase = new CheckoutUseCase($repository, $flusher, new CheckoutUuidGenerator());
        $input = $this->input($this->cart()->signature());
        $first = $useCase->execute($input);
        $repository->cart = null;

        self::assertSame($first, $useCase->execute($input));
        self::assertSame(1, $repository->createCalls);
        self::assertSame(1, $repository->buildCalls);
        self::assertSame(1, $flusher->calls);
    }

    public function testChangedCustomerCannotReuseCompletedForm(): void
    {
        $repository = new CheckoutSalesRepository($this->cart());
        $useCase = new CheckoutUseCase($repository, new CheckoutFlusher(), new CheckoutUuidGenerator());
        $useCase->execute($this->input($this->cart()->signature()));

        $this->expectException(InvalidCheckout::class);
        $this->expectExceptionMessage('Эта форма уже использована');
        $useCase->execute(new CheckoutInput('demo-store', [], 'Другой', 'buyer@example.test', '+79123456789', null, str_repeat('a', 64), $this->cart()->signature()));
    }

    public function testChangedPriceRequiresConfirmationBeforeAnyCreate(): void
    {
        $repository = new CheckoutSalesRepository($this->cart());
        $useCase = new CheckoutUseCase($repository, new CheckoutFlusher(), new CheckoutUuidGenerator());
        try {
            $useCase->execute($this->input(str_repeat('b', 64)));
            self::fail('Changed prices must not be accepted silently.');
        } catch (InvalidCheckout $exception) {
            self::assertSame('cart', $exception->field);
            self::assertSame(0, $repository->createCalls);
        }
    }

    public function testMissingServerCheckoutKeyIsRejected(): void
    {
        $repository = new CheckoutSalesRepository($this->cart());
        $useCase = new CheckoutUseCase($repository, new CheckoutFlusher(), new CheckoutUuidGenerator());
        $this->expectException(InvalidCheckout::class);
        $useCase->execute(new CheckoutInput('demo-store', [], 'Иван', 'buyer@example.test', '+79123456789', null));
    }

    public function testEmailCannotExceedStoredLength(): void
    {
        $email = str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.test';
        $repository = new CheckoutSalesRepository($this->cart());
        $useCase = new CheckoutUseCase($repository, new CheckoutFlusher(), new CheckoutUuidGenerator());
        $this->expectException(InvalidCheckout::class);
        $this->expectExceptionMessage('Укажите корректный email.');
        $useCase->execute(new CheckoutInput('demo-store', [], 'Иван', $email, '+79123456789', null, str_repeat('a', 64), $this->cart()->signature()));
    }

    public function testOrderNumberUsesEntireUuidRatherThanSharedTimestampPrefix(): void
    {
        $numbers = [];
        foreach (['019aa000-0000-7000-8000-000000000001', '019aa000-0000-7000-8000-000000000002'] as $id) {
            $generator = $this->createStub(UuidGenerator::class);
            $generator->method('generate')->willReturn($id);
            $useCase = new CheckoutUseCase(new CheckoutSalesRepository($this->cart()), new CheckoutFlusher(), $generator);
            $numbers[] = $useCase->execute($this->input($this->cart()->signature()))->number;
        }
        self::assertNotSame($numbers[0], $numbers[1]);
        self::assertLessThanOrEqual(32, strlen($numbers[0]));
    }

    public function testManualCheckoutFingerprintRemainsCompatibleWithEarlierOrders(): void
    {
        $input = $this->input($this->cart()->signature());
        self::assertSame(hash('sha256', json_encode([$input->customerName, $input->customerEmail, $input->customerPhone, $input->comment, $input->cartSignature, $input->deliveryMethod, $input->deliveryAddress], JSON_THROW_ON_ERROR)), $input->fingerprint());
    }

    public function testDeliveryCannotOverflowStoredOrderTotal(): void
    {
        $cart = new CartView($this->store(), $this->cart()->items, 2147483600, 'RUB', new \App\Sales\Domain\DeliverySettings(courierEnabled: true, courierZone: 'Пермь', courierPriceMinor: 10000));
        $repository = new CheckoutSalesRepository($cart);
        $useCase = new CheckoutUseCase($repository, new CheckoutFlusher(), new CheckoutUuidGenerator());
        $this->expectException(InvalidCheckout::class);
        $this->expectExceptionMessage('Сумма заказа превышает');
        $useCase->execute(new CheckoutInput('demo-store', [], 'Иван', 'buyer@example.test', '+79123456789', null, str_repeat('a', 64), $cart->signature(), 'courier', 'Пермь, адрес 1'));
    }

    private function input(string $signature): CheckoutInput
    {
        return new CheckoutInput('demo-store', [new CartLineInput('product-id', null, 2)], 'Иван', 'buyer@example.test', '+79123456789', null, str_repeat('a', 64), $signature);
    }

    private function cart(): CartView
    {
        return new CartView($this->store(), [
            new CartItemView('product-id:base', 'product-id', null, 'Товар', 'product', null, null, 12500, 2, 25000),
        ], 25000, 'RUB');
    }

    private function store(): StorefrontStoreView
    {
        return new StorefrontStoreView('store-id', 'tenant-id', 'Магазин', 'demo-store', 'demo-store.shopsbox.ru', [], 'RUB');
    }
}

final class CheckoutSalesRepository implements SalesRepository
{
    public ?CheckoutInput $receivedInput = null;
    public ?CompletedCheckout $completed = null;
    public int $buildCalls = 0;
    public int $createCalls = 0;

    public function __construct(public ?CartView $cart)
    {
    }

    public function buildCart(string $storeSlug, array $lines): ?CartView
    {
        ++$this->buildCalls;
        return $this->cart;
    }

    public function create(string $id, string $number, CheckoutInput $input, CartView $cart): OrderView
    {
        $this->receivedInput = $input;
        ++$this->createCalls;

        $order = new OrderView($id, $number, 'new', $input->customerName, $input->customerEmail, $input->customerPhone, $input->comment, $cart->totalMinor, $cart->currency, '2026-10-12T12:00:00+00:00', []);
        $this->completed = new CompletedCheckout($order, $input->fingerprint());

        return $order;
    }

    public function findCheckout(string $storeSlug, string $checkoutKey): ?CompletedCheckout
    {
        return $this->receivedInput?->storeSlug === $storeSlug && $this->receivedInput?->checkoutKey === $checkoutKey ? $this->completed : null;
    }

    public function listByOwnerEmail(string $ownerEmail): array
    {
        return [];
    }
}

final class CheckoutFlusher implements EntityFlusher
{
    public int $calls = 0;

    public function flush(): void
    {
        ++$this->calls;
    }
}

final class CheckoutUuidGenerator implements UuidGenerator
{
    public function generate(): string
    {
        return '11111111-1111-4111-8111-111111111111';
    }
}
