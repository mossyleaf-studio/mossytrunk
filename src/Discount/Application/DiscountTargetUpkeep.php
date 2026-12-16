<?php

declare(strict_types=1);

namespace App\Discount\Application;

use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountRuleRepository;
use App\Product\Domain\Product;
use App\Product\Domain\ProductType;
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

    public function typeRemoved(ProductType $type): void
    {
        foreach ($this->rules->targeting([$type->id()]) as $rule) {
            $rule->withdrawType($type->id(), $type->name());
        }
    }

    public function collectionRemoved(Ulid $collectionId, string $collectionName): void
    {
        foreach ($this->rules->targeting([$collectionId]) as $rule) {
            $rule->withdrawCollection($collectionId, $collectionName);
        }
    }

    /**
     * @param list<Ulid> $productIds
     */
    public function variantRenamed(ProductType $type, array $productIds, string $from, string $to): void
    {
        foreach ($this->targetingTypeOrProducts($type, $productIds) as $rule) {
            $rule->renameVariant($type->id(), $productIds, $from, $to);
        }
    }

    /**
     * @param list<Ulid> $productIds
     */
    public function usesVariant(ProductType $type, array $productIds, string $variant): bool
    {
        return array_any($this->targetingTypeOrProducts($type, $productIds), static fn (DiscountRule $rule): bool => $rule->usesVariant($type->id(), $productIds, $variant));
    }

    /**
     * @param list<Ulid> $productIds
     *
     * @return list<DiscountRule>
     */
    private function targetingTypeOrProducts(ProductType $type, array $productIds): array
    {
        return $this->rules->targeting([$type->id(), ...$productIds]);
    }
}
