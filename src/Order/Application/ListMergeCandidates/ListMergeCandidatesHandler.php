<?php

declare(strict_types=1);

namespace App\Order\Application\ListMergeCandidates;

use App\Order\Application\ListOrders\OrderSummaries;
use App\Order\Application\ListOrders\OrderSummaryView;
use App\Order\Domain\OrderRepository;
use Symfony\Component\Uid\Ulid;

final readonly class ListMergeCandidatesHandler
{
    public function __construct(
        private OrderRepository $orders,
        private OrderSummaries $summaries,
    ) {
    }

    /**
     * @return list<OrderSummaryView>
     */
    public function __invoke(string $orderId): array
    {
        return $this->summaries->mergeCandidatesOf($this->orders->get(Ulid::fromString($orderId))->id());
    }
}
