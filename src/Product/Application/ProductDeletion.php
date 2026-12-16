<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;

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
