<?php

declare(strict_types=1);

namespace App\Tests\Sales\Application\UseCase;

use App\Sales\Application\Contracts\SalesRepository;
use App\Sales\Application\Dto\CompletedCheckout;
use App\Sales\Application\Dto\OrderView;
use App\Sales\Application\UseCase\ShowCheckoutConfirmationUseCase;
use PHPUnit\Framework\TestCase;

final class ShowCheckoutConfirmationUseCaseTest extends TestCase
{
    public function testOnlyMatchingStoreKeyAndOrderCanBeReturned(): void
    {
        $order = new OrderView('order-id', 'SB-TEST', 'new', 'Buyer', 'buyer@example.test', '+79990000000', null, 100, 'RUB', '2026-12-02T00:00:00Z', []);
        $repository = $this->createMock(SalesRepository::class);
        $repository->expects(self::exactly(2))->method('findCheckout')->with('store', 'key')->willReturn(new CompletedCheckout($order, 'fingerprint'));
        $useCase = new ShowCheckoutConfirmationUseCase($repository);

        self::assertSame($order, $useCase->execute('store', 'key', 'order-id'));
        self::assertNull($useCase->execute('store', 'key', 'foreign-order'));
    }

    public function testUnknownKeyDoesNotExposeOrder(): void
    {
        $repository = $this->createStub(SalesRepository::class);
        $repository->method('findCheckout')->willReturn(null);

        self::assertNull((new ShowCheckoutConfirmationUseCase($repository))->execute('store', 'unknown', 'order-id'));
    }
}
