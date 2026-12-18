<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Order\Domain\Order;
use App\Reporting\Domain\SalesTotals;
use App\Shared\Domain\Money;

final class RecordedSales
{
    /**
     * @param list<Order> $orders
     */
    public static function totals(array $orders): SalesTotals
    {
        return new SalesTotals(
            \count($orders),
            Money::sum(array_map(static fn (Order $order): Money => $order->figures()->subtotal(), $orders)),
            Money::sum(array_map(static fn (Order $order): Money => $order->figures()->discountTotal(), $orders)),
            Money::sum(array_map(static fn (Order $order): Money => $order->billing()->shipping(), $orders)),
            Money::sum(array_map(static fn (Order $order): Money => $order->figures()->costOfGoods(), $orders)),
            Money::sum(array_map(static fn (Order $order): Money => $order->figures()->suppliesCost(), $orders)),
            Money::sum(array_map(static fn (Order $order): Money => $order->figures()->channelCosts(), $orders)),
        );
    }
}
