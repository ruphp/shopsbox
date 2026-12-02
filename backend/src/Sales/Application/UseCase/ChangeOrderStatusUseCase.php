<?php

declare(strict_types=1);

namespace App\Sales\Application\UseCase;

use App\Sales\Application\Contracts\OrderWorkflowRepository;
use App\Sales\Application\Dto\ChangeOrderStatusInput;
use App\Sales\Domain\InvalidOrderTransition;
use App\Sales\Domain\OrderStatus;

final readonly class ChangeOrderStatusUseCase
{
    public function __construct(private OrderWorkflowRepository $orders)
    {
    }

    public function execute(ChangeOrderStatusInput $input): bool
    {
        $expected = OrderStatus::tryFrom($input->expectedStatus);
        $target = OrderStatus::tryFrom($input->targetStatus);
        $note = trim($input->note);
        if ($expected === null || $target === null) {
            throw new InvalidOrderTransition('Выберите допустимый статус заказа.');
        }
        if (mb_strlen($note) > 1000) {
            throw new InvalidOrderTransition('Комментарий должен содержать не более 1000 символов.');
        }
        if ($target === OrderStatus::Cancelled && $note === '') {
            throw new InvalidOrderTransition('Укажите причину отмены заказа.');
        }

        return $this->orders->changeStatusForOwner(
            strtolower(trim($input->ownerEmail)),
            $input->storeId,
            $input->orderId,
            $expected,
            $target,
            $note === '' ? null : $note,
        );
    }
}
