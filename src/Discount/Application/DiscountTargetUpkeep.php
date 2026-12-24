<?php

declare(strict_types=1);

namespace App\Discount\Application;

use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountRuleRepository;
use App\Discount\Domain\TargetScope;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Shared\Domain\VariantSide;
use Symfony\Component\Uid\Ulid;

final readonly class DiscountTargetUpkeep
{
    public function __construct(private DiscountRuleRepository $rules)
    {
    }

    public function productReplaced(Product $replaced, ?string $movedVariant, Product $by, ?string $byVariant): void
    {
        foreach ($this->rules->targeting([$replaced->id()]) as $rule) {
            $rule->replaceProduct($replaced->id(), $replaced->displayName(), $movedVariant, $by->id(), $byVariant, $by->variants());
        }
    }

    public function productsRemoved(Product ...$products): void
    {
        $rules = $this->rules->targeting(array_values(array_map(static fn (Product $product): Ulid => $product->id(), $products)));
        foreach ($products as $product) {
            foreach ($rules as $rule) {
                $rule->withdrawProduct($product->id(), $product->displayName());
            }
        }
    }

    public function categoryRemoved(Category $category): void
    {
        foreach ($this->rules->targeting([$category->id()]) as $rule) {
            $rule->withdrawCategory($category->id(), $category->name());
        }
    }

    public function collectionRemoved(Ulid $collectionId, string $collectionName): void
    {
        foreach ($this->rules->targeting([$collectionId]) as $rule) {
            $rule->withdrawCollection($collectionId, $collectionName);
        }
    }

    /**
     * @param list<Ulid>   $productIds
     * @param list<string> $formats
     */
    public function variantRenamed(?Category $category, array $productIds, string $from, string $to, VariantSide $side, array $formats = []): void
    {
        $scope = new TargetScope($category?->id(), $productIds, $formats);
        foreach ($this->targetingCategoryOrProducts($category, $productIds) as $rule) {
            $rule->renameVariant($scope, $from, $to, $side);
        }
    }

    /**
     * @param list<Ulid>   $productIds
     * @param list<string> $formats
     */
    public function usesVariant(Category $category, array $productIds, string $variant, VariantSide $side, array $formats = []): bool
    {
        $scope = new TargetScope($category->id(), $productIds, $formats);

        return array_any($this->targetingCategoryOrProducts($category, $productIds), static fn (DiscountRule $rule): bool => $rule->usesVariant($scope, $variant, $side));
    }

    /**
     * @param list<Ulid> $productIds
     *
     * @return list<DiscountRule>
     */
    private function targetingCategoryOrProducts(?Category $category, array $productIds): array
    {
        return $this->rules->targeting(null === $category ? $productIds : [$category->id(), ...$productIds]);
    }
}
