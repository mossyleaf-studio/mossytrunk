<?php

declare(strict_types=1);

namespace App\Reporting\Domain;

use App\Shared\Domain\ContributionRates;
use App\Shared\Domain\Money;

final readonly class StockPotential
{
    private function __construct(
        public int $units,
        public Money $turnover,
        public Money $stockCost,
    ) {
    }

    public static function none(): self
    {
        return new self(0, Money::zero(), Money::zero());
    }

    public static function of(ReportedProduct $product): self
    {
        if ($product->isSupply) {
            return self::none();
        }

        $potential = self::none();
        foreach ($product->stock as $stock) {
            if ($stock->offered && $stock->onHand > 0) {
                $potential = $potential->add(new self($stock->onHand, $stock->sellingPrice->multiply($stock->onHand), $stock->remainingValue));
            }
        }

        return $potential;
    }

    public function add(self $other): self
    {
        return new self($this->units + $other->units, $this->turnover->add($other->turnover), $this->stockCost->add($other->stockCost));
    }

    /**
     * @return array{units: int, turnover: int, stockCost: int, urssaf: int, revenue: int}
     */
    public function toArray(ContributionRates $rates): array
    {
        $urssaf = $rates->onSales($this->turnover);

        return [
            'units' => $this->units,
            'turnover' => $this->turnover->amount(),
            'stockCost' => $this->stockCost->amount(),
            'urssaf' => $urssaf->amount(),
            'revenue' => $this->turnover->subtract($urssaf)->subtract($this->stockCost)->amount(),
        ];
    }
}
