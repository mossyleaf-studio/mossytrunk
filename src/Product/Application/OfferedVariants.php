<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Category;
use App\Product\Domain\Product;

final readonly class OfferedVariants
{
    /**
     * @param list<string> $variants
     *
     * @return list<string>
     */
    public function offer(Category $category, array $variants): array
    {
        return array_map($category->offerVariant(...), $variants);
    }

    public function add(Product $product, string $variant): void
    {
        $product->addVariant($product->category()->offerVariant($variant));
    }

    public function classify(Product $product, Category $category): void
    {
        $this->offer($category, $product->variants());
        $product->classify($category);
    }
}
