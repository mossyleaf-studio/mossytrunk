<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\Exception\VariantInUse;
use App\Product\Domain\Exception\VariantSoldOrStocked;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\VariantCombinations;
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
        if ($this->history->holds($productIds, $option)) {
            throw new VariantSoldOrStocked($option);
        }
        $products = $this->products->getMany($productIds);
        $this->assertUntargeted($products, $option);

        ($this->recombined)($products, $option, static fn (VariantCombinations $combinations): VariantCombinations => $combinations->removingOption($option));
    }

    /**
     * @param list<Product> $products
     */
    private function assertUntargeted(array $products, string $option): void
    {
        foreach ($products as $product) {
            if ($this->discountTargets->usesVariant($product->category(), [$product->id()], $option)) {
                throw new VariantInUse($option);
            }
        }
    }
}
