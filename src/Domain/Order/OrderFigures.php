<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Discount\AppliedDiscount;
use App\Domain\Shared\Money;

final readonly class OrderFigures
{
    /**
     * @param list<Money> $shares
     */
    private function __construct(
        public Money $subtotal,
        public Money $discountTotal,
        public Money $total,
        public Money $costOfGoods,
        public Money $suppliesCost,
        public array $shares,
    ) {
    }

    /**
     * @param list<OrderLine>       $lines
     * @param list<OrderSupply>     $supplies
     * @param list<AppliedDiscount> $discounts
     */
    public static function of(array $lines, array $supplies, array $discounts, Money $shipping): self
    {
        $subtotal = Money::sum(array_map(static fn (OrderLine $line): Money => $line->total(), $lines));
        $discountTotal = AppliedDiscount::total($discounts);

        return new self(
            $subtotal,
            $discountTotal,
            $subtotal->subtract($discountTotal)->add($shipping),
            Money::sum(array_map(static fn (OrderLine $line): Money => $line->cost(), $lines)),
            Money::sum(array_map(static fn (OrderSupply $supply): Money => $supply->cost(), $supplies)),
            DiscountShares::of($discounts, $lines),
        );
    }
}
