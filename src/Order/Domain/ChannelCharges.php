<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\ChannelRate;
use App\Shared\Domain\Money;
use App\Shared\Domain\OrderCharge;

final class ChannelCharges
{
    /**
     * @param list<ChannelRate> $rates
     *
     * @return list<OrderCharge>
     */
    public static function on(array $rates, Money $total, ?string $feeLabel, ?Money $fees): array
    {
        $charges = array_map(static fn (ChannelRate $rate): OrderCharge => $rate->on($total), $rates);
        if (null !== $feeLabel && null !== $fees && !$fees->isZero()) {
            $charges[] = new OrderCharge($feeLabel, $fees);
        }

        return $charges;
    }
}
