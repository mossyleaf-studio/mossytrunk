<?php

declare(strict_types=1);

namespace App\Discount\Application;

use App\Design\Domain\DesignCollectionRepository;
use App\Discount\Domain\ConditionSpec;
use App\Discount\Domain\DiscountTrigger;
use App\Discount\Domain\TargetSpec;
use App\Discount\Domain\ValidityPeriod;
use App\Product\Domain\CategoryRepository;
use App\Product\Domain\Exception\SupplyIsNotSold;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\DiscountActionKind;
use Symfony\Component\Uid\Ulid;

final readonly class DiscountRuleParts
{
    public function __construct(
        private ProductRepository $products,
        private CategoryRepository $categories,
        private DesignCollectionRepository $collections,
    ) {
    }

    /**
     * @return list<ConditionSpec>
     */
    public function conditions(DiscountRuleDefinition $definition): array
    {
        $conditions = array_map(fn (ConditionDefinition $condition): ConditionSpec => new ConditionSpec(
            $condition->quantity,
            array_map(fn (TargetDefinition $target): TargetSpec => $this->target($target, $definition->manual), $condition->targets),
        ), $definition->conditions);

        return $definition->manual ? [] : $conditions;
    }

    public function trigger(DiscountRuleDefinition $definition): DiscountTrigger
    {
        return $definition->manual ? DiscountTrigger::Manual : DiscountTrigger::Automatic;
    }

    public function action(DiscountRuleDefinition $definition): DiscountAction
    {
        return DiscountAction::of(DiscountActionKind::from($definition->actionKind), $definition->actionValue);
    }

    public function validity(DiscountRuleDefinition $definition): ValidityPeriod
    {
        return ValidityPeriod::between(self::date($definition->startsOn), self::date($definition->endsOn));
    }

    private function target(TargetDefinition $target, bool $manual): TargetSpec
    {
        $variant = $manual || null === $target->variant || '' === trim($target->variant) ? null : $target->variant;
        if (TargetDefinition::CATEGORY !== $target->kind) {
            $product = $this->products->get(Ulid::fromString($target->targetId));
            if ($product->isSupply()) {
                throw new SupplyIsNotSold($product->displayName());
            }

            return DiscountTargets::product($product, $variant);
        }

        return DiscountTargets::category(
            $this->categories->get(Ulid::fromString($target->targetId)),
            $variant,
            null !== $target->collectionId && '' !== $target->collectionId ? $this->collections->get(Ulid::fromString($target->collectionId)) : null,
        );
    }

    private static function date(?string $date): ?\DateTimeImmutable
    {
        return null === $date || '' === $date ? null : BusinessTime::at($date);
    }
}
