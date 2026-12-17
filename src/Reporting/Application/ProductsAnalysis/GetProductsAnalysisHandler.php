<?php

declare(strict_types=1);

namespace App\Reporting\Application\ProductsAnalysis;

use App\Reporting\Application\ReportPeriod;

final readonly class GetProductsAnalysisHandler
{
    public function __construct(
        private ProductsAnalysis $analysis,
        private ReportPeriod $periods,
    ) {
    }

    public function __invoke(string $choice): ProductsAnalysisView
    {
        return ProductsAnalysisView::of($choice, $this->analysis->of($this->periods->resolve($choice)));
    }
}
