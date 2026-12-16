<?php

declare(strict_types=1);

namespace App\Application\Discount\ListDiscountRules;

use App\Application\Discount\DiscountTargets;
use App\Domain\Design\DesignCollectionRepository;
use App\Domain\Discount\ConditionTarget;
use App\Domain\Discount\DiscountCondition;
use App\Domain\Discount\DiscountRule;
use App\Domain\Discount\TargetKind;
use App\Domain\Discount\TargetNames;
use App\Domain\Product\ProductRepository;
use App\Domain\Product\ProductTypeRepository;

final readonly class RuleTargetNames
{
    public function __construct(
        private ProductRepository $products,
        private ProductTypeRepository $types,
        private DesignCollectionRepository $collections,
    ) {
    }

    /**
     * @param list<DiscountRule> $rules
     */
    public function of(array $rules): TargetNames
    {
        $targets = array_merge(...array_map(
            static fn (DiscountRule $rule): array => array_merge(...array_map(static fn (DiscountCondition $condition): array => $condition->targets(), $rule->conditions())),
            $rules,
        ));

        $productIds = array_map(
            static fn (ConditionTarget $target) => $target->subjectId(),
            array_filter($targets, static fn (ConditionTarget $target): bool => TargetKind::Product->value === $target->kind()),
        );
        $usesTypes = array_any($targets, static fn (ConditionTarget $target): bool => TargetKind::Type->value === $target->kind());
        $usesCollections = array_any($targets, static fn (ConditionTarget $target): bool => null !== $target->collectionId());

        return DiscountTargets::names(
            ...array_values($this->products->findByIds(array_values($productIds))),
            ...($usesTypes ? $this->types->all() : []),
            ...($usesCollections ? $this->collections->all() : []),
        );
    }
}
