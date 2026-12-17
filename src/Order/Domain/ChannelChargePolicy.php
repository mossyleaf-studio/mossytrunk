<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\ChannelRate;

interface ChannelChargePolicy
{
    /**
     * @return list<ChannelRate>
     */
    public function chargesOn(Order $order): array;
}
