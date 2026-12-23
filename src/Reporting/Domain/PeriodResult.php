<?php

declare(strict_types=1);

namespace App\Reporting\Domain;

use App\Shared\Domain\ContributionRates;
use App\Shared\Domain\Money;

final readonly class PeriodResult
{
    private function __construct(
        public SalesFigures $sales,
        public CommissionTotals $commissions,
        public Money $commissionContributions,
        public Money $result,
    ) {
    }

    public static function of(SalesFigures $sales, CommissionTotals $commissions, ContributionRates $rates): self
    {
        $contributions = $rates->onCommissions($commissions->cashed);

        return new self($sales, $commissions, $contributions, $sales->result->add($commissions->cashed)->subtract($contributions));
    }

    public static function zero(): self
    {
        return self::of(SalesFigures::zero(), CommissionTotals::zero(), ContributionRates::standard());
    }

    public function add(self $other): self
    {
        return new self(
            $this->sales->add($other->sales),
            $this->commissions->add($other->commissions),
            $this->commissionContributions->add($other->commissionContributions),
            $this->result->add($other->result),
        );
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'commissionCount' => $this->commissions->count,
            'commissions' => $this->commissions->cashed->amount(),
            'commissionContributions' => $this->commissionContributions->amount(),
            'result' => $this->result->amount(),
        ] + $this->sales->toArray();
    }
}
