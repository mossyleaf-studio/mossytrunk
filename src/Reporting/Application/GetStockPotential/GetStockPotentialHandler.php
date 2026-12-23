<?php

declare(strict_types=1);

namespace App\Reporting\Application\GetStockPotential;

use App\Reporting\Application\ReportedProducts;
use App\Reporting\Domain\StockPotential;
use App\Shared\Application\BusinessYear;

final readonly class GetStockPotentialHandler
{
    public function __construct(
        private ReportedProducts $products,
        private BusinessYear $year,
    ) {
    }

    /**
     * @return array{units: int, turnover: int, stockCost: int, urssaf: int, revenue: int}
     */
    public function __invoke(): array
    {
        $potential = StockPotential::none();
        foreach ($this->products->articles() as $product) {
            $potential = $potential->add(StockPotential::of($product));
        }

        return $potential->toArray($this->year->contributionRates());
    }
}
