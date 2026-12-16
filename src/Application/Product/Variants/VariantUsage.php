<?php

declare(strict_types=1);

namespace App\Application\Product\Variants;

use App\Application\Design\TypeDesigns;
use App\Application\Discount\DiscountTargetUpkeep;
use App\Domain\Product\Exception\VariantInUse;
use App\Domain\Product\Product;
use App\Domain\Product\ProductRepository;
use App\Domain\Product\ProductType;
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
        $used = array_any($products, static fn (Product $product): bool => $product->hasVariant($variant))
            || $this->designs->usesVariant($type, $variant)
            || $this->discountTargets->usesVariant($type, $productIds, $variant);

        if ($used) {
            throw new VariantInUse($variant);
        }
    }
}
