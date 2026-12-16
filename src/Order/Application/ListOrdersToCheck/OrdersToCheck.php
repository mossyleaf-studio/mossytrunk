<?php

declare(strict_types=1);

namespace App\Order\Application\ListOrdersToCheck;

use Symfony\Component\Uid\Ulid;

interface OrdersToCheck
{
    /**
     * @return list<OrderToCheckView>
     */
    public function ofEvent(Ulid $eventId): array;
}
