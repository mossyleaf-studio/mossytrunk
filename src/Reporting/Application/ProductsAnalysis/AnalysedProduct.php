<?php

declare(strict_types=1);

namespace App\Reporting\Application\ProductsAnalysis;

use App\Reporting\Domain\Analysis\Exposure;
use App\Reporting\Domain\ProductSales;
use App\Reporting\Domain\ReportedProduct;
use App\Shared\Domain\Money;

final readonly class AnalysedProduct
{
    public function __construct(
        public ReportedProduct $product,
        public Exposure $exposure,
        public ?ProductSales $sold,
        public int $onHand,
    ) {
    }

    public function typeKey(): string
    {
        return (string) $this->product->typeId;
    }

    public function margin(): Money
    {
        return $this->sold?->margin() ?? Money::zero();
    }
}
