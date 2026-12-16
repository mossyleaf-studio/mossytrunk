<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\AppliedDiscount;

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
