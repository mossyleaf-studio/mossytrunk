<?php

declare(strict_types=1);

namespace App\Accounting\Application;

use App\Shared\Domain\Money;

final readonly class YearReceipts
{
    /**
     * @param list<CommissionReceipt> $commissions
     */
    private function __construct(
        public int $year,
        public Money $income,
        public array $commissions,
    ) {
    }

    /**
     * @param list<CommissionReceipt> $receipts
     */
    public static function of(int $year, array $receipts): self
    {
        $paid = array_values(array_filter($receipts, static fn (CommissionReceipt $receipt): bool => $receipt->isPaidIn($year)));

        return new self($year, Money::sum(array_map(static fn (CommissionReceipt $receipt): Money => Money::cents($receipt->total), $paid)), $paid);
    }
}
