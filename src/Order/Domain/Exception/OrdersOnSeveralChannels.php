<?php

declare(strict_types=1);

namespace App\Order\Domain\Exception;

final class OrdersOnSeveralChannels extends InvalidOrder
{
    public function __construct()
    {
        parent::__construct('order.several_channels');
    }
}
