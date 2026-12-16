<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Shared\AppliedDiscount;

final readonly class Basket
{
    /**
     * @param list<OrderedItem>     $items
     * @param list<AppliedDiscount> $discounts
     */
    public function __construct(
        public array $items,
        public array $discounts = [],
    ) {
    }
}
