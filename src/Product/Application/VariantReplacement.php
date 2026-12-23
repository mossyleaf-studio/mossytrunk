<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Stock\Application\VariantStock;

final readonly class VariantReplacement
{
    public function __construct(
        private OfferedVariants $offered,
        private VariantStock $stock,
    ) {
    }

    /**
     * @param list<string> $variants
     */
    public function __invoke(Product $product, Category $category, array $variants): void
    {
        $this->offered->replace($product, $category, $variants);
        $this->stock->followVariants($product);
    }
}
