<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\ContributionRateOutOfRange;

final readonly class ContributionRates
{
    public const int STANDARD_SALES = 1_280;

    public const int STANDARD_COMMISSIONS = 1_217;

    private const int WHOLE = 10_000;

    private function __construct(
        public int $sales,
        public int $commissions,
    ) {
    }

    public static function of(int $sales, int $commissions): self
    {
        if (min($sales, $commissions) < 0 || max($sales, $commissions) > self::WHOLE) {
            throw new ContributionRateOutOfRange();
        }

        return new self($sales, $commissions);
    }

    public static function standard(): self
    {
        return new self(self::STANDARD_SALES, self::STANDARD_COMMISSIONS);
    }

    public function onSales(Money $turnover): Money
    {
        return $turnover->percentage($this->sales);
    }

    public function onCommissions(Money $cashed): Money
    {
        return $cashed->percentage($this->commissions);
    }

    public function salesPercent(): float
    {
        return $this->sales / 100;
    }

    public function commissionsPercent(): float
    {
        return $this->commissions / 100;
    }
}
