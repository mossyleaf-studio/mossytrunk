<?php

declare(strict_types=1);

namespace App\Order\Application\ListOrders;

use Symfony\Component\Uid\Ulid;

interface OrderSummaries
{
    /**
     * @return list<OrderSummaryView>
     */
    public function list(?Ulid $eventId = null): array;

    /**
     * @return list<OrderSummaryView>
     */
    public function mergeCandidatesOf(Ulid $orderId): array;
}
