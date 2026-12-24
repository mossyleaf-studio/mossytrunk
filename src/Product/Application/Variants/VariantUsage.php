<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Design\Application\CategoryDesigns;
use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\Category;
use App\Product\Domain\Exception\VariantInUse;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\VariantLabel;
use App\Shared\Domain\VariantSide;
use Symfony\Component\Uid\Ulid;

final readonly class VariantUsage
{
    public function __construct(
        private ProductRepository $products,
        private CategoryDesigns $designs,
        private DiscountTargetUpkeep $discountTargets,
    ) {
    }

    public function assertUnused(Category $category, string $variant): void
    {
        $products = $this->products->ofCategory($category);
        $productIds = array_map(static fn (Product $product): Ulid => $product->id(), $products);
        $used = array_any($products, static fn (Product $product): bool => null !== VariantLabel::held($product->variants(), $variant))
            || $this->designs->usesVariant($category, $variant)
            || $this->discountTargets->usesVariant($category, $productIds, $variant, VariantSide::Format);

        if ($used) {
            throw new VariantInUse($variant);
        }
    }
}
