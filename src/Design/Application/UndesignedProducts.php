<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\DesignRepository;
use App\Design\Domain\Exception\ProductAlreadyDesigned;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use Symfony\Component\Uid\Ulid;

final readonly class UndesignedProducts
{
    public function __construct(
        private ProductRepository $products,
        private DesignRepository $designs,
    ) {
    }

    public function get(string $productId): Product
    {
        $product = $this->products->get(Ulid::fromString($productId));
        $existing = $this->designs->findByProduct($product->id());
        if (null !== $existing) {
            throw new ProductAlreadyDesigned($product->displayName(), $existing->name());
        }

        return $product;
    }
}
