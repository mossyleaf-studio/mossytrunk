<?php

declare(strict_types=1);

namespace App\Application\Product\Variants;

use App\Domain\Design\DesignRepository;
use App\Domain\Design\Gabarit;
use App\Domain\Design\GabaritRepository;
use App\Domain\Discount\DiscountRuleRepository;
use App\Domain\Product\Exception\VariantInUse;
use App\Domain\Product\Product;
use App\Domain\Product\ProductRepository;
use App\Domain\Product\ProductType;
use Symfony\Component\Uid\Ulid;

final readonly class VariantUsage
{
    public function __construct(
        private ProductRepository $products,
        private GabaritRepository $gabarits,
        private DesignRepository $designs,
        private DiscountRuleRepository $discountRules,
    ) {
    }

    public function assertUnused(ProductType $type, string $variant): void
    {
        $products = $this->products->ofType($type);
        $productIds = array_map(static fn (Product $product): Ulid => $product->id(), $products);
        $used = array_any($products, static fn (Product $product): bool => $product->hasVariant($variant))
            || array_any($this->gabarits->ofType($type), static fn (Gabarit $gabarit): bool => $gabarit->usesVariant($variant))
            || array_any($this->designs->all(), static fn ($design): bool => $design->usesVariant($type, $variant))
            || array_any($this->discountRules->all(), static fn ($rule): bool => $rule->usesVariant($type->id(), $productIds, $variant));

        if ($used) {
            throw new VariantInUse($variant);
        }
    }
}
