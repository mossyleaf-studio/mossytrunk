<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Shared\Domain\VariantLabel;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'discount_condition_target')]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'kind', type: 'string', length: 16)]
#[ORM\DiscriminatorMap(['product' => ProductTarget::class, 'category' => CategoryTarget::class, 'format' => FormatTarget::class])]
abstract class ConditionTarget
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: DiscountCondition::class, inversedBy: 'targets')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private DiscountCondition $condition;

    #[ORM\Column(length: 100, nullable: true)]
    protected ?string $variant = null;

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    protected ?Ulid $collectionId = null;

    protected function __construct(DiscountCondition $condition)
    {
        $this->id = new Ulid();
        $this->condition = $condition;
    }

    public static function of(DiscountCondition $condition, TargetSpec $spec): self
    {
        return match ($spec->kind) {
            TargetKind::Product => new ProductTarget($condition, $spec->id, $spec->variant),
            TargetKind::Category => new CategoryTarget($condition, $spec->id, $spec->variant, $spec->collectionId),
            TargetKind::Format => new FormatTarget($condition, $spec->id, $spec->collectionId),
        };
    }

    abstract protected function matchesSubject(Ulid $productId, Ulid $categoryId, ?Ulid $formatId): bool;

    abstract protected function specificityOfSubject(): int;

    abstract public function subjectId(): Ulid;

    /**
     * @param list<Ulid> $productIds
     */
    abstract public function concerns(?Ulid $categoryId, array $productIds): bool;

    abstract public function kind(): string;

    public function matches(Ulid $productId, Ulid $categoryId, ?string $variant, ?Ulid $collectionId = null, ?Ulid $formatId = null): bool
    {
        return $this->matchesSubject($productId, $categoryId, $formatId)
            && (null === $this->variant || VariantLabel::same($this->variant, $variant))
            && (null === $this->collectionId || true === $collectionId?->equals($this->collectionId));
    }

    public function is(TargetKind $kind, Ulid $id, ?string $variant, ?Ulid $collectionId = null): bool
    {
        return $kind->value === $this->kind()
            && $id->equals($this->subjectId())
            && VariantLabel::same($this->variant, $variant)
            && (null === $collectionId ? null === $this->collectionId : true === $this->collectionId?->equals($collectionId));
    }

    public function specificity(): int
    {
        return $this->specificityOfSubject() + (null === $this->variant ? 0 : 1) + (null === $this->collectionId ? 0 : 1);
    }

    public function name(TargetNames $names): string
    {
        return TargetNames::label($names->of($this->subjectId()), null === $this->collectionId ? null : $names->of($this->collectionId), $this->variant);
    }

    public function isIn(Ulid $collectionId): bool
    {
        return true === $this->collectionId?->equals($collectionId);
    }

    public function renameVariant(string $from, string $to): void
    {
        if (VariantLabel::same($this->variant, $from)) {
            $this->variant = $to;
        }
    }

    public function variant(): ?string
    {
        return $this->variant;
    }

    public function collectionId(): ?Ulid
    {
        return $this->collectionId;
    }
}
