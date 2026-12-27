<?php

declare(strict_types=1);

namespace App\Reporting\Domain;

use App\Shared\Domain\Money;

final readonly class ReportedStock
{
    /**
     * @param list<ReportedLot> $lots
     */
    public function __construct(
        public bool $offered,
        public int $onHand,
        public Money $remainingValue,
        public ?\DateTimeImmutable $firstReceivedAt,
        public Money $sellingPrice,
        public array $lots = [],
    ) {
    }
}
