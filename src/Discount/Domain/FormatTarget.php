<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
class FormatTarget extends ConditionTarget
{
    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $formatId;

    public function __construct(DiscountCondition $condition, Ulid $formatId, ?Ulid $collectionId = null)
    {
        parent::__construct($condition);
        $this->formatId = $formatId;
        $this->collectionId = $collectionId;
    }

    public function subjectId(): Ulid
    {
        return $this->formatId;
    }

    public function concerns(?Ulid $categoryId, array $productIds): bool
    {
        return false;
    }

    public function kind(): string
    {
        return TargetKind::Format->value;
    }

    protected function matchesSubject(Ulid $productId, Ulid $categoryId, ?Ulid $formatId): bool
    {
        return true === $formatId?->equals($this->formatId);
    }

    protected function specificityOfSubject(): int
    {
        return 1;
    }
}
