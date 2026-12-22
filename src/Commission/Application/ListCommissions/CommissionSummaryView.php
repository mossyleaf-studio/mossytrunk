<?php

declare(strict_types=1);

namespace App\Commission\Application\ListCommissions;

final readonly class CommissionSummaryView
{
    public function __construct(
        public string $id,
        public string $date,
        public string $customerName,
        public string $title,
        public int $total,
        public ?string $paidOn,
    ) {
    }
}
