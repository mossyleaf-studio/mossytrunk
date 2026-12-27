<?php

declare(strict_types=1);

namespace App\Reporting\Domain;

use App\Shared\Domain\Money;

final readonly class ReportedLot
{
    public function __construct(
        public string $id,
        public \DateTimeImmutable $receivedAt,
        public int $quantity,
        public int $remaining,
        public Money $totalCost,
    ) {
    }

    public function compareTo(self $other): int
    {
        return [$this->receivedAt, $this->id] <=> [$other->receivedAt, $other->id];
    }

    public function costOfLast(int $units): Money
    {
        return $this->totalCost->subtract($this->totalCost->prorate($this->quantity - $units, $this->quantity));
    }
}
