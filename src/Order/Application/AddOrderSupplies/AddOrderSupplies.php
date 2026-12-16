<?php

declare(strict_types=1);

namespace App\Order\Application\AddOrderSupplies;

use App\Order\Application\RequestedLine;

final readonly class AddOrderSupplies
{
    /**
     * @param list<string>        $orderIds
     * @param list<RequestedLine> $supplies
     */
    public function __construct(
        public array $orderIds,
        public array $supplies,
    ) {
    }
}
