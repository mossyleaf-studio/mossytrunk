<?php

declare(strict_types=1);

namespace App\Reporting\Domain;

use App\Shared\Domain\Money;
use App\Shared\Domain\UrssafContribution;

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
                $potential = $potential->add(new self($stock->onHand, $product->sellingPrice->multiply($stock->onHand), $stock->remainingValue));
            }
        }

        return $potential;
    }

    public function add(self $other): self
    {
        return new self($this->units + $other->units, $this->turnover->add($other->turnover), $this->stockCost->add($other->stockCost));
    }

    public function urssaf(): Money
    {
        return UrssafContribution::on($this->turnover);
    }

    public function revenue(): Money
    {
        return $this->turnover->subtract($this->urssaf())->subtract($this->stockCost);
    }

    /**
     * @return array{units: int, turnover: int, stockCost: int, urssaf: int, revenue: int}
     */
    public function toArray(): array
    {
        return [
            'units' => $this->units,
            'turnover' => $this->turnover->amount(),
            'stockCost' => $this->stockCost->amount(),
            'urssaf' => $this->urssaf()->amount(),
            'revenue' => $this->revenue()->amount(),
        ];
    }
}
