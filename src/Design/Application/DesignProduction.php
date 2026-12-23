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
        $renditions = $design->validate($this->clock->now());
        $variants = $design->variants()->activeLabels();
        foreach ($renditions as $rendition) {
            $product = $this->newProducts->create($rendition->productName(), $rendition->sellingPrice(), $rendition->format()->category(), $variants);
            $design->produced($rendition->id(), $product->id());
        }

        return \count($renditions);
    }
}
