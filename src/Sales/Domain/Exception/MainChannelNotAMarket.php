<?php

declare(strict_types=1);

namespace App\Sales\Domain\Exception;

final class MainChannelNotAMarket extends InvalidSalesChannel
{
    public function __construct(string $channel)
    {
        parent::__construct('sales.main_channel_not_a_market', ['channel' => $channel]);
    }
}
