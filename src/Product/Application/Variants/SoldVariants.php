<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Product\Domain\VariantLengths;
use App\Stock\Application\VariantStock;

final readonly class SoldVariants
{
    public function __construct(
        private FirstVariantMove $firstVariant,
        private VariantRelabelling $relabelling,
        private VariantStock $stock,
    ) {
    }

    /**
     * @param list<string> $variants
     */
    public function replace(Product $product, Category $category, array $variants): void
    {
        $held = $product->variants();
        $spelled = $category->spellSold($variants);
        VariantLengths::assertFit($spelled, [...$category->variants(), ...$held]);
        $product->replaceVariants($spelled);
        $this->respell($product, $held);
        ($this->firstVariant)($product, $held, $product->category(), $category);
        $this->stock->followVariants($product);
    }

    /**
     * @param list<Product>                                $products
     * @param array<string, array{Category, list<string>}> $former
     */
    public function follow(array $products, array $former): void
    {
        foreach ($products as $product) {
            [$category, $held] = $former[(string) $product->id()];
            $this->respell($product, $held);
            ($this->firstVariant)($product, $held, $category, $product->category());
        }
        $this->stock->followVariantsOf($products);
    }

    /**
     * @param list<string> $held
     */
    private function respell(Product $product, array $held): void
    {
        foreach ($held as $label) {
            $spelled = $product->variantNamed($label);
            if (null !== $spelled && $spelled !== $label) {
                $this->relabelling->move($product->id(), $label, $spelled);
            }
        }
    }
}
