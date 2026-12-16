<?php

declare(strict_types=1);

namespace App\Order\Application\IdentifyOrderLine;

final readonly class IdentifyOrderLine
{
    public function __construct(
        public string $orderId,
        public string $lineId,
        public string $productId,
        public ?string $variant = null,
    ) {
    }
}
