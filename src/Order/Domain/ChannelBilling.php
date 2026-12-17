<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\ChannelRate;
use App\Shared\Domain\Money;

final readonly class ChannelBilling
{
    /**
     * @param list<ChannelRate> $rates
     */
    public function __construct(
        public Money $postage,
        public array $rates,
        public ?string $feeLabel,
        public ?Money $fees,
    ) {
    }
}
