<?php

declare(strict_types=1);

namespace App\Accounting\Application\ExportOrders;

final readonly class OrdersCsv
{
    public function __construct(
        public string $filename,
        public string $content,
        public int $orderCount,
    ) {
    }
}
