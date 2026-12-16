<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Shared\OrderCharge;

interface ChannelChargePolicy
{
    /**
     * @return list<OrderCharge>
     */
    public function chargesOn(Order $order): array;
}
