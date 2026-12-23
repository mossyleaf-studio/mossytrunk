<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\Category;
use App\Product\Domain\Exception\VariantInUse;
use App\Product\Domain\Exception\VariantSoldOrStocked;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\ProductVariants;
use App\Stock\Application\VariantStock;
use Symfony\Component\Uid\Ulid;

final readonly class WithdrawProductsVariant
{
    public function __construct(
        private ProductRepository $products,
        private VariantHistory $history,
        private DiscountTargetUpkeep $discountTargets,
        private VariantStock $variantStock,
    ) {
    }

    /**
     * @param list<Ulid> $productIds
     */
    public function __invoke(array $productIds, string $variant): void
    {
        $products = array_values($this->products->findByIds($productIds));
        if ($this->history->holds(array_map(static fn (Product $product): Ulid => $product->id(), $products), $variant)) {
            throw new VariantSoldOrStocked($variant);
        }
        if ($this->discountTargets->usesVariant(null, $productIds, $variant)) {
            throw new VariantInUse($variant);
        }

        $categories = [];
        foreach ($products as $product) {
            $product->removeVariant($variant);
            $categories[(string) $product->category()->id()] = $product->category();
        }
        $this->variantStock->followVariantsOf($products);
        foreach ($categories as $category) {
            $this->forgetUnused($category, $variant);
        }
    }

    private function forgetUnused(Category $category, string $variant): void
    {
        $used = array_any($this->products->ofCategory($category), static fn (Product $product): bool => null !== $product->variantNamed($variant))
            || $this->discountTargets->usesVariant($category, [], $variant);
        if (!$used) {
            $category->defineVariants(ProductVariants::of($category->variants())->without($variant)->labels());
        }
    }
}
