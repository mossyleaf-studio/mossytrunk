<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Shared\Money;

final readonly class ReportedStock
{
    public function __construct(
        public bool $offered,
        public int $onHand,
        public Money $remainingValue,
        public ?\DateTimeImmutable $firstReceivedAt,
    ) {
    }
}
