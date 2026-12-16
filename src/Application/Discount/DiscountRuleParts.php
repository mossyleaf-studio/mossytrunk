<?php

declare(strict_types=1);

namespace App\Application\Discount;

use App\Domain\Design\DesignCollectionRepository;
use App\Domain\Discount\ConditionSpec;
use App\Domain\Discount\DiscountTrigger;
use App\Domain\Discount\TargetSpec;
use App\Domain\Discount\ValidityPeriod;
use App\Domain\Product\ProductRepository;
use App\Domain\Product\ProductTypeRepository;
use App\Domain\Shared\DiscountAction;
use App\Domain\Shared\DiscountActionKind;
use Symfony\Component\Uid\Ulid;

final readonly class DiscountRuleParts
{
    public function __construct(
        private ProductRepository $products,
        private ProductTypeRepository $types,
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
        return $definition->manual ? DiscountTrigger::manual() : DiscountTrigger::automatic();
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
        if (TargetDefinition::TYPE !== $target->kind) {
            return DiscountTargets::product($this->products->get(Ulid::fromString($target->targetId)), $variant);
        }

        return DiscountTargets::type(
            $this->types->get(Ulid::fromString($target->targetId)),
            $variant,
            null !== $target->collectionId && '' !== $target->collectionId ? $this->collections->get(Ulid::fromString($target->collectionId)) : null,
        );
    }

    private static function date(?string $date): ?\DateTimeImmutable
    {
        return null === $date || '' === $date ? null : new \DateTimeImmutable($date);
    }
}
