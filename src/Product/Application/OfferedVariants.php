<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Product;
use App\Product\Domain\ProductType;

final readonly class OfferedVariants
{
    /**
     * @param list<string> $variants
     *
     * @return list<string>
     */
    public function offer(ProductType $type, array $variants): array
    {
        return array_map($type->offerVariant(...), $variants);
    }

    public function add(Product $product, string $variant): void
    {
        $product->addVariant($product->type()->offerVariant($variant));
    }

    public function classify(Product $product, ProductType $type): void
    {
        $this->offer($type, $product->variants());
        $product->classify($type);
    }
}
