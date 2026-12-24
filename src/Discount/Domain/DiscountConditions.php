<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Discount\Domain\Exception\DuplicateConditionTarget;
use App\Shared\Domain\VariantLabel;
use App\Shared\Domain\VariantSide;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Uid\Ulid;

final readonly class DiscountConditions
{
    /**
     * @param Collection<int, DiscountCondition> $conditions
     */
    public function __construct(private Collection $conditions, private DiscountTrigger $trigger)
    {
    }

    /**
     * @param list<ConditionSpec> $specs
     */
    public function replace(DiscountRule $rule, array $specs): void
    {
        $built = [];
        foreach ($specs as $spec) {
            $condition = new DiscountCondition($rule, $spec->quantity, $spec->targets);
            foreach ($spec->targets as $target) {
                if (array_any($built, static fn (DiscountCondition $other): bool => $other->has($target->kind, $target->id, $target->variant, $target->collectionId))) {
                    throw new DuplicateConditionTarget($target->label());
                }
            }
            $built[] = $condition;
        }

        $this->conditions->clear();
        foreach ($built as $condition) {
            $this->conditions->add($condition);
        }
    }

    /**
     * @param list<string> $byVariants
     */
    public function replaceProduct(Ulid $replaced, ?string $movedVariant, Ulid $by, ?string $byVariant, array $byVariants): void
    {
        foreach ($this->all() as $condition) {
            foreach ($condition->targetsOn($replaced) as $source) {
                $this->move($condition, $source, $movedVariant, $by, $byVariant, $byVariants);
            }
            $this->removeIfEmpty($condition);
        }
    }

    public function withdraw(TargetKind $kind, Ulid $id): void
    {
        foreach ($this->all() as $condition) {
            $condition->withdraw($kind, $id);
            $this->removeIfEmpty($condition);
        }
    }

    public function withdrawCollection(Ulid $collectionId): void
    {
        foreach ($this->all() as $condition) {
            $condition->withdrawCollection($collectionId);
            $this->removeIfEmpty($condition);
        }
    }

    public function onlyTargets(TargetKind $kind, Ulid $id): bool
    {
        return $this->required() && $this->conditions->forAll(static fn (int $key, DiscountCondition $condition): bool => $condition->onlyTargets($kind, $id));
    }

    public function onlyTargetsCollection(Ulid $collectionId): bool
    {
        return $this->required() && $this->conditions->forAll(static fn (int $key, DiscountCondition $condition): bool => $condition->onlyTargetsCollection($collectionId));
    }

    public function lacksAny(): bool
    {
        return $this->required() && $this->conditions->isEmpty();
    }

    public function filtersByCollection(): bool
    {
        return $this->conditions->exists(static fn (int $key, DiscountCondition $condition): bool => $condition->filtersByCollection());
    }

    /**
     * @param list<Ulid>   $productIds
     * @param list<string> $formats
     */
    public function renameVariant(?Ulid $categoryId, array $productIds, string $from, string $to, VariantSide $side, array $formats = []): void
    {
        foreach ($this->conditions as $condition) {
            $condition->renameVariant($categoryId, $productIds, $from, $to, $side, $formats);
        }
    }

    /**
     * @param list<Ulid>   $productIds
     * @param list<string> $formats
     */
    public function usesVariant(Ulid $categoryId, array $productIds, string $label, array $formats = []): bool
    {
        return $this->conditions->exists(static fn (int $key, DiscountCondition $condition): bool => $condition->usesVariant($categoryId, $productIds, $label, $formats));
    }

    /**
     * @return list<DiscountCondition>
     */
    public function all(): array
    {
        return array_values($this->conditions->toArray());
    }

    private function required(): bool
    {
        return !$this->trigger->isManual();
    }

    private function removeIfEmpty(DiscountCondition $condition): void
    {
        if ($condition->isEmpty()) {
            $this->conditions->removeElement($condition);
        }
    }

    /**
     * @param list<string> $byVariants
     */
    private function move(DiscountCondition $condition, ProductTarget $source, ?string $movedVariant, Ulid $by, ?string $byVariant, array $byVariants): void
    {
        $variant = null === $source->variant() || VariantLabel::same($source->variant(), $movedVariant) ? $byVariant : VariantLabel::held($byVariants, $source->variant());
        if (null !== $source->variant() && null === $variant) {
            $condition->drop($source);

            return;
        }

        $existing = $this->conditionOn($by, $variant);
        if (null === $existing) {
            $source->retarget($by, $variant);

            return;
        }
        $condition->drop($source);
        if ($existing !== $condition && $condition->isEmpty()) {
            $existing->add($condition->quantity());
        }
    }

    private function conditionOn(Ulid $productId, ?string $variant): ?DiscountCondition
    {
        return $this->conditions->findFirst(static fn (int $key, DiscountCondition $condition): bool => $condition->has(TargetKind::Product, $productId, $variant));
    }
}
