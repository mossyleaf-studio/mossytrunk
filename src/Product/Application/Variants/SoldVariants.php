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
        $respelled = new VariantMoves();
        $this->respell($product, $held, $respelled);
        $respelled->applyWith($this->relabelling);
        $first = new VariantMoves();
        ($this->firstVariant)($product, $held, $product->category(), $category, $first);
        $first->applyWith($this->relabelling);
        $this->stock->followVariants($product);
    }

    /**
     * @param list<Product>                                $products
     * @param array<string, array{Category, list<string>}> $former
     */
    public function follow(array $products, array $former): void
    {
        $respelled = new VariantMoves();
        $first = new VariantMoves();
        foreach ($products as $product) {
            [$category, $held] = $former[(string) $product->id()];
            $this->respell($product, $held, $respelled);
            ($this->firstVariant)($product, $held, $category, $product->category(), $first);
        }
        $respelled->applyWith($this->relabelling);
        $first->applyWith($this->relabelling);
        $this->stock->followVariantsOf($products);
    }

    /**
     * @param list<string> $held
     */
    private function respell(Product $product, array $held, VariantMoves $moves): void
    {
        foreach ($held as $label) {
            $spelled = $product->variantNamed($label);
            if (null !== $spelled && $spelled !== $label) {
                $moves->add($product->id(), $label, $spelled);
            }
        }
    }
}
