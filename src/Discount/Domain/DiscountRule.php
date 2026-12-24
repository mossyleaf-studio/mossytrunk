<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Discount\Domain\Exception\DiscountExpired;
use App\Discount\Domain\Exception\DiscountNotRunning;
use App\Discount\Domain\Exception\DiscountNotValidOn;
use App\Discount\Domain\Exception\EmptyDiscountName;
use App\Discount\Domain\Exception\OnlyEligibleCategory;
use App\Discount\Domain\Exception\OnlyEligibleCollection;
use App\Discount\Domain\Exception\OnlyEligibleProduct;
use App\Identity\Domain\Workspace;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\VariantSide;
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
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private Collection $conditions;

    #[ORM\Embedded(class: DiscountAction::class, columnPrefix: 'action_')]
    private DiscountAction $action;

    #[ORM\Embedded(class: ValidityPeriod::class, columnPrefix: 'valid_')]
    private ValidityPeriod $validity;

    #[ORM\Column(length: 16, enumType: DiscountTrigger::class, options: ['default' => 'automatic'])]
    private DiscountTrigger $trigger = DiscountTrigger::Automatic;

    /**
     * @param list<ConditionSpec> $conditions
     */
    private function __construct(Ulid $id, Workspace $workspace, string $name, array $conditions, DiscountAction $action, ValidityPeriod $validity, DiscountTrigger $trigger)
    {
        $this->id = $id;
        $this->workspace = $workspace;
        $this->conditions = new ArrayCollection();
        $this->redefine($name, $conditions, $action, $validity, $trigger);
    }

    /**
     * @param list<ConditionSpec> $conditions
     */
    public static function create(Workspace $workspace, string $name, array $conditions, DiscountAction $action, ?ValidityPeriod $validity = null, DiscountTrigger $trigger = DiscountTrigger::Automatic): self
    {
        return new self(new Ulid(), $workspace, $name, $conditions, $action, $validity ?? ValidityPeriod::always(), $trigger);
    }

    /**
     * @param list<ConditionSpec> $conditions
     */
    public function redefine(string $name, array $conditions, DiscountAction $action, ?ValidityPeriod $validity = null, DiscountTrigger $trigger = DiscountTrigger::Automatic): void
    {
        $name = trim($name);
        if ('' === $name) {
            throw new EmptyDiscountName();
        }
        $this->upkeep()->replace($this, $trigger->conditionsFrom($conditions));

        $this->name = $name;
        $this->action = $action;
        $this->validity = $validity ?? ValidityPeriod::always();
        $this->trigger = $trigger;
    }

    /**
     * @param list<string> $byVariants
     */
    public function replaceProduct(Ulid $replaced, string $replacedName, ?string $movedVariant, Ulid $by, ?string $byVariant, array $byVariants): void
    {
        $conditions = $this->upkeep();
        $conditions->replaceProduct($replaced, $movedVariant, $by, $byVariant, $byVariants);
        if ($conditions->lacksAny()) {
            throw new OnlyEligibleProduct($this->name, $replacedName);
        }
    }

    public function withdrawProduct(Ulid $productId, string $productName): void
    {
        if ($this->upkeep()->onlyTargets(TargetKind::Product, $productId)) {
            throw new OnlyEligibleProduct($this->name, $productName);
        }
        $this->upkeep()->withdraw(TargetKind::Product, $productId);
    }

    public function withdrawCategory(Ulid $categoryId, string $categoryName): void
    {
        if ($this->upkeep()->onlyTargets(TargetKind::Category, $categoryId)) {
            throw new OnlyEligibleCategory($this->name, $categoryName);
        }
        $this->upkeep()->withdraw(TargetKind::Category, $categoryId);
    }

    public function withdrawCollection(Ulid $collectionId, string $collectionName): void
    {
        if ($this->upkeep()->onlyTargetsCollection($collectionId)) {
            throw new OnlyEligibleCollection($this->name, $collectionName);
        }
        $this->upkeep()->withdrawCollection($collectionId);
    }

    public function filtersByCollection(): bool
    {
        return $this->upkeep()->filtersByCollection();
    }

    /**
     * @param list<Ulid>   $productIds
     * @param list<string> $formats
     */
    public function renameVariant(?Ulid $categoryId, array $productIds, string $from, string $to, VariantSide $side, array $formats = []): void
    {
        $this->upkeep()->renameVariant($categoryId, $productIds, $from, $to, $side, $formats);
    }

    /**
     * @param list<Ulid>   $productIds
     * @param list<string> $formats
     */
    public function usesVariant(Ulid $categoryId, array $productIds, string $variant, array $formats = []): bool
    {
        return $this->upkeep()->usesVariant($categoryId, $productIds, $variant, $formats);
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
        return $this->trigger()->appliesAutomatically() && $this->appliesOn($moment);
    }

    public function grantOn(\DateTimeImmutable $placedAt): AppliedDiscount
    {
        $this->trigger()->assertManual($this->name);
        if (!$this->appliesOn($placedAt)) {
            throw new DiscountNotValidOn($this->name, $placedAt);
        }

        return AppliedDiscount::granted($this->name, $this->id, $this->action);
    }

    public function trigger(): DiscountTrigger
    {
        return $this->trigger;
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
        return $this->upkeep()->all();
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

    private function upkeep(): DiscountConditions
    {
        return new DiscountConditions($this->conditions, $this->trigger());
    }
}
