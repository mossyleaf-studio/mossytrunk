<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Design;
use App\Product\Application\NewProducts;
use App\Shared\Domain\Money;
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
        $renditions = $design->validate($this->clock->now());
        $variants = $design->variants()->activeLabels();
        foreach ($renditions as $rendition) {
            $prices = $rendition->prices();
            $product = $this->newProducts->create($rendition->productName(), Money::cents(min($prices ?: [0])), $rendition->category(), $rendition->soldAs($variants), $prices);
            $design->produced($rendition->id(), $product->id());
        }

        return \count($renditions);
    }
}
