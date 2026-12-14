<?php

declare(strict_types=1);

namespace App\Application\Accounting\GetStockPotential;

use App\Application\Reporting\ReportedProducts;
use App\Domain\Reporting\StockPotential;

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
