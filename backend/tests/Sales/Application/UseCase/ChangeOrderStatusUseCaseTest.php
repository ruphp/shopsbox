<?php

declare(strict_types=1);

namespace App\Tests\Sales\Application\UseCase;

use App\Sales\Application\Contracts\OrderWorkflowRepository;
use App\Sales\Application\Dto\ChangeOrderStatusInput;
use App\Sales\Application\UseCase\ChangeOrderStatusUseCase;
use App\Sales\Domain\InvalidOrderTransition;
use App\Sales\Domain\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChangeOrderStatusUseCaseTest extends TestCase
{
    public function testNormalizationAndServerStoreScopeArePassedToRepository(): void
    {
        $repository = $this->createMock(OrderWorkflowRepository::class);
        $repository->expects(self::once())->method('changeStatusForOwner')->with(
            'owner@example.test', 'store-id', 'order-id', OrderStatus::New, OrderStatus::Confirmed, 'Checked',
        )->willReturn(true);
        $useCase = new ChangeOrderStatusUseCase($repository);

        self::assertTrue($useCase->execute(new ChangeOrderStatusInput(
            ' OWNER@EXAMPLE.TEST ', 'store-id', 'order-id', 'new', 'confirmed', ' Checked ',
        )));
    }

    #[DataProvider('invalidInputs')]
    public function testInvalidInputDoesNotReachPersistence(string $expected, string $target, string $note): void
    {
        $repository = $this->createMock(OrderWorkflowRepository::class);
        $repository->expects(self::never())->method('changeStatusForOwner');
        $useCase = new ChangeOrderStatusUseCase($repository);
        $this->expectException(InvalidOrderTransition::class);

        $useCase->execute(new ChangeOrderStatusInput('owner@example.test', 'store-id', 'order-id', $expected, $target, $note));
    }

    public static function invalidInputs(): iterable
    {
        yield 'unknown target' => ['new', 'paid', ''];
        yield 'unknown expected' => ['paid', 'confirmed', ''];
        yield 'missing cancellation reason' => ['new', 'cancelled', '  '];
        yield 'too long note' => ['new', 'confirmed', str_repeat('x', 1001)];
    }
}
