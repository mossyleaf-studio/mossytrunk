<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\Exception\VariantInUse;
use App\Product\Domain\Exception\VariantSoldOrStocked;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\VariantCombinations;
use App\Shared\Domain\VariantLabel;
use App\Shared\Domain\VariantSide;
use Symfony\Component\Uid\Ulid;

final readonly class WithdrawProductsVariant
{
    public function __construct(
        private ProductRepository $products,
        private VariantHistory $history,
        private DiscountTargetUpkeep $discountTargets,
        private RecombinedProducts $recombined,
    ) {
    }

    /**
     * @param list<Ulid> $productIds
     */
    public function __invoke(array $productIds, string $option): void
    {
        $products = $this->products->getMany($productIds);
        $this->assertNeverHeld($products, $option);
        $this->assertUntargeted($products, $option);

        ($this->recombined)($products, $option, static fn (VariantCombinations $combinations): VariantCombinations => $combinations->removingOption($option));
    }

    /**
     * @param list<Product> $products
     */
    private function assertNeverHeld(array $products, string $option): void
    {
        foreach ($products as $product) {
            if ($this->history->holds([$product->id()], $option, null !== VariantLabel::find($product->category()->variants(), $option))) {
                throw new VariantSoldOrStocked($option);
            }
        }
    }

    /**
     * @param list<Product> $products
     */
    private function assertUntargeted(array $products, string $option): void
    {
        foreach ($products as $product) {
            if ($this->discountTargets->usesVariant($product->category(), [$product->id()], $option, VariantSide::Option, $product->category()->variants())) {
                throw new VariantInUse($option);
            }
        }
    }
}
