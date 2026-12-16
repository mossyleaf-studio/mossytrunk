<?php

declare(strict_types=1);

namespace App\Application\Product;

use App\Application\Discount\DiscountTargetUpkeep;
use App\Domain\Product\Product;
use App\Domain\Product\ProductRepository;

final readonly class ProductDeletion
{
    public function __construct(
        private ProductRepository $products,
        private DiscountTargetUpkeep $discountTargets,
    ) {
    }

    public function delete(Product ...$products): void
    {
        $this->discountTargets->productsRemoved(...$products);
        foreach ($products as $product) {
            $this->products->remove($product);
        }
    }
}
