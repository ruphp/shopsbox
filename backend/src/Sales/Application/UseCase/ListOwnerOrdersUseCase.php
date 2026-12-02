<?php

declare(strict_types=1);

namespace App\Sales\Application\UseCase;

use App\Sales\Application\Contracts\SalesRepository;
use App\Sales\Application\Dto\OrderView;
use App\Sales\Domain\OrderStatus;

final readonly class ListOwnerOrdersUseCase
{
    public function __construct(private SalesRepository $salesRepository)
    {
    }

    /** @return list<OrderView> */
    public function execute(string $ownerEmail, ?OrderStatus $status = null, string $search = ''): array
    {
        $orders = $this->salesRepository->listByOwnerEmail(strtolower(trim($ownerEmail)));
        $search = mb_strtolower(trim($search));

        return array_values(array_filter(
            $orders,
            static fn (OrderView $order): bool => ($status === null || $order->status === $status->value)
                && ($search === '' || str_contains(mb_strtolower($order->number), $search)),
        ));
    }
}
