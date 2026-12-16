<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\OrderCharge;

interface ChannelChargePolicy
{
    /**
     * @return list<OrderCharge>
     */
    public function chargesOn(Order $order): array;
}
