<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Discount\Domain\Exception\ConditionQuantityTooSmall;
use App\Discount\Domain\Exception\ConditionWithoutTarget;
use App\Discount\Domain\Exception\DuplicateConditionTarget;
use App\Shared\Domain\VariantLabel;
use App\Shared\Domain\VariantSide;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'discount_condition')]
class DiscountCondition
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: DiscountRule::class, inversedBy: 'conditions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private DiscountRule $rule;

    #[ORM\Column]
    private int $quantity;

    /** @var Collection<int, ConditionTarget> */
    #[ORM\OneToMany(targetEntity: ConditionTarget::class, mappedBy: 'condition', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private Collection $targets;

    /**
     * @param list<TargetSpec> $targets
     */
    public function __construct(DiscountRule $rule, int $quantity, array $targets)
    {
        if ($quantity < 1) {
            throw new ConditionQuantityTooSmall();
        }
        if ([] === $targets) {
            throw new ConditionWithoutTarget();
        }
        $this->id = new Ulid();
        $this->rule = $rule;
        $this->quantity = $quantity;
        $this->targets = new ArrayCollection();
        foreach ($targets as $spec) {
            if ($this->has($spec->kind, $spec->id, $spec->variant, $spec->collectionId)) {
                throw new DuplicateConditionTarget($spec->label());
            }
            $this->targets->add(ConditionTarget::of($this, $spec));
        }
    }

    public function matches(Ulid $productId, Ulid $categoryId, ?string $variant, ?Ulid $collectionId = null): bool
    {
        return $this->targets->exists(static fn (int $key, ConditionTarget $target): bool => $target->matches($productId, $categoryId, $variant, $collectionId));
    }

    public function has(TargetKind $kind, Ulid $id, ?string $variant, ?Ulid $collectionId = null): bool
    {
        return $this->targets->exists(static fn (int $key, ConditionTarget $target): bool => $target->is($kind, $id, $variant, $collectionId));
    }

    public function filtersByCollection(): bool
    {
        return $this->targets->exists(static fn (int $key, ConditionTarget $target): bool => null !== $target->collectionId());
    }

    public function onlyTargetsCollection(Ulid $collectionId): bool
    {
        return array_all($this->targets(), static fn (ConditionTarget $target): bool => $target->isIn($collectionId));
    }

    public function withdrawCollection(Ulid $collectionId): void
    {
        foreach ($this->targets() as $target) {
            if ($target->isIn($collectionId)) {
                $this->targets->removeElement($target);
            }
        }
    }

    public function specificity(): int
    {
        return array_reduce($this->targets(), static fn (?int $least, ConditionTarget $target): int => min($least ?? $target->specificity(), $target->specificity())) ?? 0;
    }

    /**
     * @return list<ConditionTarget>
     */
    public function targets(): array
    {
        return array_values($this->targets->toArray());
    }

    /**
     * @return list<ProductTarget>
     */
    public function targetsOn(Ulid $productId): array
    {
        return array_values(array_filter($this->targets(), static fn (ConditionTarget $target): bool => $target instanceof ProductTarget && $target->subjectId()->equals($productId)));
    }

    public function onlyTargets(TargetKind $kind, Ulid $id): bool
    {
        return array_all($this->targets(), static fn (ConditionTarget $target): bool => $kind->value === $target->kind() && $target->subjectId()->equals($id));
    }

    public function withdraw(TargetKind $kind, Ulid $id): void
    {
        foreach ($this->targets() as $target) {
            if ($kind->value === $target->kind() && $target->subjectId()->equals($id)) {
                $this->targets->removeElement($target);
            }
        }
    }

    public function drop(ConditionTarget $target): void
    {
        $this->targets->removeElement($target);
    }

    public function isEmpty(): bool
    {
        return $this->targets->isEmpty();
    }

    /**
     * @param list<Ulid>   $productIds
     * @param list<string> $formats
     */
    public function renameVariant(?Ulid $categoryId, array $productIds, string $from, string $to, VariantSide $side, array $formats = []): void
    {
        foreach ($this->targets as $target) {
            if ($target->concerns($categoryId, $productIds) && null === VariantLabel::find($formats, (string) $target->variant())) {
                $target->renameVariant($from, $to, $side);
            }
        }
    }

    /**
     * @param list<Ulid>   $productIds
     * @param list<string> $formats
     */
    public function usesVariant(Ulid $categoryId, array $productIds, string $variant, array $formats = []): bool
    {
        return $this->targets->exists(static fn (int $key, ConditionTarget $target): bool => $target->concerns($categoryId, $productIds) && null !== $target->variant() && null === VariantLabel::find($formats, $target->variant()) && VariantLabel::contains($target->variant(), $variant, []));
    }

    public function name(TargetNames $names): string
    {
        return implode(' / ', array_map(static fn (ConditionTarget $target): string => $target->name($names), $this->targets()));
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function add(int $quantity): void
    {
        $this->quantity += $quantity;
    }
}
