<?php

declare(strict_types=1);

namespace App\Product\Application\Variants;

use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\ProductVariants;
use App\Shared\Domain\VariantLabel;
use Symfony\Component\Uid\Ulid;

final readonly class RenameProductsVariant
{
    public function __construct(
        private ProductRepository $products,
        private DiscountTargetUpkeep $discountTargets,
        private VariantRelabelling $relabelling,
    ) {
    }

    /**
     * @param list<Ulid> $productIds
     */
    public function __invoke(array $productIds, string $from, string $to): void
    {
        $products = $this->products->findByIds($productIds);
        $categories = [];
        foreach ($products as $product) {
            $product->renameVariant($from, $to);
            $categories[(string) $product->category()->id()] = $product->category();
        }
        foreach ($categories as $category) {
            $this->follow($category, array_keys($products), $from, $to);
        }
        $this->discountTargets->variantRenamed(null, $productIds, $from, $to);
        $this->relabelling->relabel($productIds, $from, $to);
    }

    /**
     * @param list<string> $renamedIds
     */
    private function follow(Category $category, array $renamedIds, string $from, string $to): void
    {
        if (!VariantLabel::same($from, $to) && null !== VariantLabel::find($category->variants(), $from)) {
            $category->unarchiveVariants([$to]);
        }
        $keptElsewhere = array_any($this->products->ofCategory($category), static fn (Product $product): bool => !\in_array((string) $product->id(), $renamedIds, true) && null !== $product->variantNamed($from));
        if ($keptElsewhere || null === VariantLabel::find($category->variants(), $from)) {
            $category->offerVariant($to);

            return;
        }

        if (!VariantLabel::same($from, $to) && null !== VariantLabel::find($category->variants(), $to)) {
            $category->defineVariants(ProductVariants::of($category->variants())->without($from)->labels());
        } else {
            $category->renameVariant($from, $to);
        }
        $this->discountTargets->variantRenamed($category, [], $from, $to);
    }
}
