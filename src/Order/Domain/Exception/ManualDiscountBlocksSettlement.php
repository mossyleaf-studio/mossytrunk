<?php

declare(strict_types=1);

namespace App\Order\Domain\Exception;

final class ManualDiscountBlocksSettlement extends InvalidOrder
{
    public function __construct()
    {
        parent::__construct('order.manual_discount_blocks_settlement');
    }
}
