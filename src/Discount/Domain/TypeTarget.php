<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
class TypeTarget extends ConditionTarget
{
    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $typeId;

    public function __construct(DiscountCondition $condition, Ulid $typeId, ?string $variant = null, ?Ulid $collectionId = null)
    {
        parent::__construct($condition);
        $this->typeId = $typeId;
        $this->collectionId = $collectionId;
        $this->variant = $variant;
    }

    public function subjectId(): Ulid
    {
        return $this->typeId;
    }

    public function concerns(Ulid $typeId, array $productIds): bool
    {
        return $this->typeId->equals($typeId);
    }

    public function kind(): string
    {
        return TargetKind::Type->value;
    }

    protected function matchesSubject(Ulid $productId, Ulid $typeId): bool
    {
        return $this->typeId->equals($typeId);
    }

    protected function specificityOfSubject(): int
    {
        return 0;
    }
}
