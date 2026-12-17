<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Design\Application\TypeDesigns;
use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\Exception\VariantInUse;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\ProductType;
use Symfony\Component\Uid\Ulid;

final readonly class VariantUsage
{
    public function __construct(
        private ProductRepository $products,
        private TypeDesigns $designs,
        private DiscountTargetUpkeep $discountTargets,
    ) {
    }

    public function assertUnused(ProductType $type, string $variant): void
    {
        $products = $this->products->ofType($type);
        $productIds = array_map(static fn (Product $product): Ulid => $product->id(), $products);
        $used = array_any($products, static fn (Product $product): bool => null !== $product->variantNamed($variant))
            || $this->designs->usesVariant($type, $variant)
            || $this->discountTargets->usesVariant($type, $productIds, $variant);

        if ($used) {
            throw new VariantInUse($variant);
        }
    }
}
