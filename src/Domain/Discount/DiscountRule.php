<?php

declare(strict_types=1);

namespace App\Domain\Discount;

use App\Domain\Discount\Exception\DiscountExpired;
use App\Domain\Discount\Exception\DiscountNotRunning;
use App\Domain\Discount\Exception\DiscountNotValidOn;
use App\Domain\Discount\Exception\DuplicateConditionTarget;
use App\Domain\Discount\Exception\EmptyDiscountName;
use App\Domain\Discount\Exception\NoDiscountCondition;
use App\Domain\Discount\Exception\NotAManualDiscount;
use App\Domain\Discount\Exception\OnlyEligibleCollection;
use App\Domain\Discount\Exception\OnlyEligibleProduct;
use App\Domain\Discount\Exception\OnlyEligibleType;
use App\Domain\Identity\Workspace;
use App\Domain\Shared\AppliedDiscount;
use App\Domain\Shared\DiscountAction;
use App\Domain\Shared\VariantLabel;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'discount_rule')]
class DiscountRule
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(length: 255)]
    private string $name;

    /** @var Collection<int, DiscountCondition> */
    #[ORM\OneToMany(targetEntity: DiscountCondition::class, mappedBy: 'rule', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $conditions;

    #[ORM\Embedded(class: DiscountAction::class, columnPrefix: 'action_')]
    private DiscountAction $action;

    #[ORM\Embedded(class: ValidityPeriod::class, columnPrefix: 'valid_')]
    private ValidityPeriod $validity;

    #[ORM\Column(options: ['default' => false])]
    private bool $manual = false;

    /**
     * @param list<ConditionSpec> $conditions
     */
    private function __construct(Ulid $id, Workspace $workspace, string $name, array $conditions, DiscountAction $action, ValidityPeriod $validity, bool $manual)
    {
        $this->id = $id;
        $this->workspace = $workspace;
        $this->conditions = new ArrayCollection();
        $this->redefine($name, $conditions, $action, $validity, $manual);
    }

    /**
     * @param list<ConditionSpec> $conditions
     */
    public static function create(Workspace $workspace, string $name, array $conditions, DiscountAction $action, ?ValidityPeriod $validity = null, bool $manual = false): self
    {
        return new self(new Ulid(), $workspace, $name, $conditions, $action, $validity ?? ValidityPeriod::always(), $manual);
    }

    /**
     * @param list<ConditionSpec> $conditions
     */
    public function redefine(string $name, array $conditions, DiscountAction $action, ?ValidityPeriod $validity = null, bool $manual = false): void
    {
        $name = trim($name);
        if ('' === $name) {
            throw new EmptyDiscountName();
        }
        $conditions = $manual ? [] : $conditions;
        if (!$manual && [] === $conditions) {
            throw new NoDiscountCondition();
        }

        $built = [];
        foreach ($conditions as $spec) {
            $condition = new DiscountCondition($this, $spec->quantity, $spec->targets);
            foreach ($spec->targets as $target) {
                if (array_any($built, static fn (DiscountCondition $other): bool => $other->has($target->kind, $target->id, $target->variant, $target->collectionId))) {
                    throw new DuplicateConditionTarget($target->label());
                }
            }
            $built[] = $condition;
        }

        $this->name = $name;
        $this->action = $action;
        $this->validity = $validity ?? ValidityPeriod::always();
        $this->manual = $manual;
        $this->conditions->clear();
        foreach ($built as $condition) {
            $this->conditions->add($condition);
        }
    }

    /**
     * @param list<string> $byVariants
     */
    public function replaceProduct(Ulid $replaced, string $replacedName, ?string $movedVariant, Ulid $by, ?string $byVariant, array $byVariants): void
    {
        if ($this->manual) {
            return;
        }
        foreach ($this->conditions() as $condition) {
            foreach ($condition->targetsOn($replaced) as $source) {
                $this->move($condition, $source, $movedVariant, $by, $byVariant, $byVariants);
            }
            if ($condition->isEmpty()) {
                $this->conditions->removeElement($condition);
            }
        }
        if ($this->conditions->isEmpty()) {
            throw new OnlyEligibleProduct($this->name, $replacedName);
        }
    }

    public function withdrawProduct(Ulid $productId, string $productName): void
    {
        if (!$this->manual && $this->onlyTargets(TargetKind::Product, $productId)) {
            throw new OnlyEligibleProduct($this->name, $productName);
        }
        $this->withdraw(TargetKind::Product, $productId);
    }

    public function withdrawType(Ulid $typeId, string $typeName): void
    {
        if (!$this->manual && $this->onlyTargets(TargetKind::Type, $typeId)) {
            throw new OnlyEligibleType($this->name, $typeName);
        }
        $this->withdraw(TargetKind::Type, $typeId);
    }

    public function withdrawCollection(Ulid $collectionId, string $collectionName): void
    {
        if (!$this->manual && $this->conditions->forAll(static fn (int $key, DiscountCondition $condition): bool => $condition->onlyTargetsCollection($collectionId))) {
            throw new OnlyEligibleCollection($this->name, $collectionName);
        }
        foreach ($this->conditions() as $condition) {
            $condition->withdrawCollection($collectionId);
            if ($condition->isEmpty()) {
                $this->conditions->removeElement($condition);
            }
        }
    }

    public function filtersByCollection(): bool
    {
        return $this->conditions->exists(static fn (int $key, DiscountCondition $condition): bool => $condition->filtersByCollection());
    }

    /**
     * @param list<Ulid> $productIds
     */
    public function renameVariant(Ulid $typeId, array $productIds, string $from, string $to): void
    {
        foreach ($this->conditions as $condition) {
            $condition->renameVariant($typeId, $productIds, $from, $to);
        }
    }

    /**
     * @param list<Ulid> $productIds
     */
    public function usesVariant(Ulid $typeId, array $productIds, string $variant): bool
    {
        return $this->conditions->exists(static fn (int $key, DiscountCondition $condition): bool => $condition->usesVariant($typeId, $productIds, $variant));
    }

    public function startOn(\DateTimeImmutable $today): void
    {
        match ($this->statusOn($today)) {
            DiscountStatus::Expired => throw new DiscountExpired($this->name),
            DiscountStatus::Upcoming => $this->validity = $this->validity->startingOn($today),
            DiscountStatus::Running => null,
        };
    }

    public function stopBefore(\DateTimeImmutable $today): void
    {
        if (DiscountStatus::Running !== $this->statusOn($today)) {
            throw new DiscountNotRunning($this->name);
        }

        $this->validity = $this->validity->endingBefore($today);
    }

    public function statusOn(\DateTimeImmutable $moment): DiscountStatus
    {
        return $this->validity->statusOn($moment);
    }

    public function appliesOn(\DateTimeImmutable $moment): bool
    {
        return $this->validity->covers($moment);
    }

    public function appliesAutomaticallyOn(\DateTimeImmutable $moment): bool
    {
        return !$this->manual && $this->appliesOn($moment);
    }

    public function grantOn(\DateTimeImmutable $placedAt): AppliedDiscount
    {
        if (!$this->manual) {
            throw new NotAManualDiscount($this->name);
        }
        if (!$this->appliesOn($placedAt)) {
            throw new DiscountNotValidOn($this->name, $placedAt);
        }

        return AppliedDiscount::granted($this->name, $this->id, $this->action);
    }

    public function isManual(): bool
    {
        return $this->manual;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * @return list<DiscountCondition>
     */
    public function conditions(): array
    {
        return array_values($this->conditions->toArray());
    }

    /**
     * @return list<DiscountCondition>
     */
    public function conditionsMostSpecificFirst(): array
    {
        $conditions = $this->conditions();
        usort($conditions, static fn (DiscountCondition $a, DiscountCondition $b): int => $b->specificity() <=> $a->specificity());

        return $conditions;
    }

    public function action(): DiscountAction
    {
        return $this->action;
    }

    public function validity(): ValidityPeriod
    {
        return $this->validity;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }

    /**
     * @param list<string> $byVariants
     */
    private function move(DiscountCondition $condition, ProductTarget $source, ?string $movedVariant, Ulid $by, ?string $byVariant, array $byVariants): void
    {
        $variant = null === $source->variant() || VariantLabel::same($source->variant(), $movedVariant) ? $byVariant : VariantLabel::find($byVariants, $source->variant());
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

    private function onlyTargets(TargetKind $kind, Ulid $id): bool
    {
        return $this->conditions->forAll(static fn (int $key, DiscountCondition $condition): bool => $condition->onlyTargets($kind, $id));
    }

    private function withdraw(TargetKind $kind, Ulid $id): void
    {
        foreach ($this->conditions() as $condition) {
            $condition->withdraw($kind, $id);
            if ($condition->isEmpty()) {
                $this->conditions->removeElement($condition);
            }
        }
    }
}
