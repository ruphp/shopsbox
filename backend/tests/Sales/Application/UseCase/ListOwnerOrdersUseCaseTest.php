<?php

declare(strict_types=1);

namespace App\Tests\Sales\Application\UseCase;

use App\Sales\Application\Contracts\SalesRepository;
use App\Sales\Application\Dto\OrderView;
use App\Sales\Application\UseCase\ListOwnerOrdersUseCase;
use App\Sales\Domain\OrderStatus;
use PHPUnit\Framework\TestCase;

final class ListOwnerOrdersUseCaseTest extends TestCase
{
    public function testNormalizesOwnerAndReturnsAllOrdersByDefault(): void
    {
        $orders = [$this->order('SB-A123', 'new'), $this->order('SB-B456', 'completed')];
        $repository = $this->createMock(SalesRepository::class);
        $repository->expects(self::once())->method('listByOwnerEmail')
            ->with('owner@example.test')->willReturn($orders);

        self::assertSame($orders, (new ListOwnerOrdersUseCase($repository))->execute(' Owner@Example.Test '));
    }

    public function testCombinesStatusAndCaseInsensitiveNumberFilters(): void
    {
        $match = $this->order('SB-A123', 'completed');
        $repository = $this->createStub(SalesRepository::class);
        $repository->method('listByOwnerEmail')->willReturn([
            $this->order('SB-A123-new', 'new'),
            $this->order('SB-B456', 'completed'),
            $match,
        ]);
        $useCase = new ListOwnerOrdersUseCase($repository);

        self::assertSame([$match], $useCase->execute('owner@example.test', OrderStatus::Completed, ' a123 '));
        self::assertSame([], $useCase->execute('owner@example.test', null, 'missing'));
    }

    private function order(string $number, string $status): OrderView
    {
        return new OrderView($number, $number, $status, 'Buyer', 'buyer@example.test', '+79990000000', null, 100, 'RUB', '2026-11-28T00:00:00+00:00', []);
    }
}
