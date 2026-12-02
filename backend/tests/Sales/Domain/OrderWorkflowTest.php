<?php

declare(strict_types=1);

namespace App\Tests\Sales\Domain;

use App\Sales\Domain\InvalidOrderTransition;
use App\Sales\Domain\OrderStatus;
use App\Sales\Domain\OrderStatusConflict;
use App\Sales\Infrastructure\Persistence\Doctrine\Entity\CustomerOrder;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderWorkflowTest extends TestCase
{
    #[DataProvider('transitions')]
    public function testTransitionMatrix(OrderStatus $from, OrderStatus $to, bool $allowed): void
    {
        [$order, $actor] = $this->orderAt($from);
        $before = count($order->statusChanges());
        if ($from === $to) {
            self::assertFalse($order->changeStatus('no-op', $from, $to, $actor, 'QA'));
            self::assertCount($before, $order->statusChanges());

            return;
        }
        if (!$allowed) {
            try {
                $order->changeStatus('invalid', $from, $to, $actor, 'QA');
                self::fail('Illegal transition was accepted.');
            } catch (InvalidOrderTransition) {
                self::assertSame($from->value, $order->status());
                self::assertCount($before, $order->statusChanges());
            }

            return;
        }

        self::assertTrue($order->changeStatus('valid', $from, $to, $actor, '  QA  '));
        self::assertSame($to->value, $order->status());
        $history = $order->statusChanges();
        self::assertCount($before + 1, $history);
        $last = $history[array_key_last($history)];
        self::assertSame($from->value, $last->fromStatus());
        self::assertSame($to->value, $last->toStatus());
        self::assertSame('Test owner', $last->actorName());
        self::assertSame('QA', $last->note());
    }

    public static function transitions(): iterable
    {
        $allowed = [
            'new' => ['confirmed', 'cancelled'],
            'confirmed' => ['processing', 'cancelled'],
            'processing' => ['ready_for_pickup', 'shipped', 'cancelled'],
            'ready_for_pickup' => ['completed', 'cancelled'],
            'shipped' => ['completed'],
            'completed' => [],
            'cancelled' => [],
        ];
        foreach (OrderStatus::cases() as $from) {
            foreach (OrderStatus::cases() as $to) {
                yield $from->value . ' to ' . $to->value => [$from, $to, in_array($to->value, $allowed[$from->value], true)];
            }
        }
    }

    public function testReplayDoesNotCreateAnotherAuditEntry(): void
    {
        [$order, $actor] = $this->orderAt(OrderStatus::New);
        self::assertTrue($order->changeStatus('first', OrderStatus::New, OrderStatus::Confirmed, $actor, null));
        self::assertFalse($order->changeStatus('repeated', OrderStatus::New, OrderStatus::Confirmed, $actor, null));
        self::assertCount(1, $order->statusChanges());
    }

    public function testStaleFormCannotOverwriteAnotherUpdate(): void
    {
        [$order, $actor] = $this->orderAt(OrderStatus::Confirmed);
        $this->expectException(OrderStatusConflict::class);
        $order->changeStatus('stale', OrderStatus::New, OrderStatus::Cancelled, $actor, 'QA');
    }

    public function testCancellationNeedsReason(): void
    {
        [$order, $actor] = $this->orderAt(OrderStatus::New);
        $this->expectException(InvalidOrderTransition::class);
        $order->changeStatus('cancel', OrderStatus::New, OrderStatus::Cancelled, $actor, '  ');
    }

    /** @return array{CustomerOrder, User} */
    private function orderAt(OrderStatus $status): array
    {
        $tenant = new Tenant('tenant-id', 'Test tenant', 'active', 'owner@example.test');
        $store = new Store('store-id', $tenant, 'Test store', 'test-store', 'test.shopsbox.local', 'active', 'RUB', 'Asia/Yekaterinburg');
        $actor = new User('actor-id', $tenant, 'owner@example.test', 'Test owner', 'active', false);
        $order = new CustomerOrder('order-id', $tenant, $store, 'QA-ORDER', 'Buyer', 'buyer@example.test', '+79990000000', null, 150000, 'RUB');
        $path = match ($status) {
            OrderStatus::New => [],
            OrderStatus::Confirmed => [OrderStatus::Confirmed],
            OrderStatus::Processing => [OrderStatus::Confirmed, OrderStatus::Processing],
            OrderStatus::ReadyForPickup => [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyForPickup],
            OrderStatus::Shipped => [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped],
            OrderStatus::Completed => [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Completed],
            OrderStatus::Cancelled => [OrderStatus::Cancelled],
        };
        foreach ($path as $index => $target) {
            $order->changeStatus('seed-' . $index, OrderStatus::from($order->status()), $target, $actor, 'Setup');
        }

        return [$order, $actor];
    }
}
