<?php

declare(strict_types=1);

namespace App\Accounting\Application\GetStockPotential;

use App\Reporting\Application\ReportedProducts;
use App\Reporting\Domain\StockPotential;

final readonly class GetStockPotentialHandler
{
    public function __construct(
        private ReportedProducts $products,
    ) {
    }

    public function __invoke(): StockPotential
    {
        $potential = StockPotential::none();
        foreach ($this->products->articles() as $product) {
            $potential = $potential->add(StockPotential::of($product));
        }

        return $potential;
    }
}
