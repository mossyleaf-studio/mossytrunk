<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
class CategoryTarget extends ConditionTarget
{
    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $categoryId;

    public function __construct(DiscountCondition $condition, Ulid $categoryId, ?string $variant = null, ?Ulid $collectionId = null)
    {
        parent::__construct($condition);
        $this->categoryId = $categoryId;
        $this->collectionId = $collectionId;
        $this->variant = $variant;
    }

    public function subjectId(): Ulid
    {
        return $this->categoryId;
    }

    public function concerns(?Ulid $categoryId, array $productIds): bool
    {
        return null !== $categoryId && $this->categoryId->equals($categoryId);
    }

    public function kind(): string
    {
        return TargetKind::Category->value;
    }

    protected function matchesSubject(Ulid $productId, Ulid $categoryId, ?Ulid $formatId): bool
    {
        return $this->categoryId->equals($categoryId);
    }

    protected function specificityOfSubject(): int
    {
        return 0;
    }
}
