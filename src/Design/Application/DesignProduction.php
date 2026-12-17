<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Design;
use App\Product\Application\NewProducts;
use Psr\Clock\ClockInterface;

final readonly class DesignProduction
{
    public function __construct(
        private NewProducts $newProducts,
        private ClockInterface $clock,
    ) {
    }

    public function produce(Design $design): int
    {
        $declinations = $design->validate($this->clock->now());
        foreach ($declinations as $declination) {
            $product = $this->newProducts->create($declination->productName(), $declination->sellingPrice(), $declination->gabarit()->type(), $declination->variants());
            $design->produced($declination->id(), $product->id());
        }

        return \count($declinations);
    }
}
