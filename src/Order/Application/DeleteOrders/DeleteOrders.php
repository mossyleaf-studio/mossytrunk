<?php

declare(strict_types=1);

namespace App\Order\Application\DeleteOrders;

final readonly class DeleteOrders
{
    /**
     * @param list<string> $orderIds
     */
    public function __construct(
        public array $orderIds,
    ) {
    }
}
