<?php

declare(strict_types=1);

namespace App\Order\Application\MarkOrderLineOutsideCatalogue;

final readonly class MarkOrderLineOutsideCatalogue
{
    public function __construct(
        public string $orderId,
        public string $lineId,
    ) {
    }
}
