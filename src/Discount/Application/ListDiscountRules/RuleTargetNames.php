<?php

declare(strict_types=1);

namespace App\Discount\Application\ListDiscountRules;

use App\Design\Domain\DesignCollectionRepository;
use App\Discount\Application\DiscountTargets;
use App\Discount\Domain\ConditionTarget;
use App\Discount\Domain\DiscountCondition;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\TargetKind;
use App\Discount\Domain\TargetNames;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\ProductTypeRepository;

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
