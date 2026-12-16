<?php

declare(strict_types=1);

namespace App\Order\Application\SplitOrderLine;

use App\Order\Application\RequestedLine;

final readonly class SplitOrderLine
{
    /**
     * @param list<RequestedLine> $lines
     * @param list<string>        $alongWith
     */
    public function __construct(
        public string $orderId,
        public string $lineId,
        public array $lines,
        public array $alongWith = [],
    ) {
    }
}
