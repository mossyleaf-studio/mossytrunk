<?php

declare(strict_types=1);

namespace App\Accounting\Application;

final readonly class CommissionReceipt
{
    public function __construct(
        public string $id,
        public string $title,
        public string $customerName,
        public string $date,
        public ?string $paidOn,
        public int $total,
    ) {
    }

    public function firstYear(): int
    {
        return (int) min($this->date, $this->paidOn ?? $this->date);
    }

    public function isPaidIn(int $year): bool
    {
        return null !== $this->paidOn && (int) $this->paidOn === $year;
    }
}
