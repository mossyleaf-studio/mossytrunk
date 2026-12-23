<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Product\Domain\Product;
use App\Product\Domain\VariantCombinations;
use Psr\Clock\ClockInterface;

final readonly class RecombinedProducts
{
    public function __construct(
        private SoldVariants $variants,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<Product>                                      $products
     * @param \Closure(VariantCombinations): VariantCombinations $recombine
     */
    public function __invoke(array $products, string $option, \Closure $recombine): void
    {
        $former = [];
        foreach ($products as $product) {
            $former[(string) $product->id()] = [$product->category(), $product->variants()];
            $product->replaceVariants($recombine(VariantCombinations::of($product->variants(), $product->category()->variants()))->labels());
            $product->prices()->byFormat()->align([], $this->clock->now());
            $product->archiveVariant($option, false);
        }
        $this->variants->follow($products, $former);
    }
}
