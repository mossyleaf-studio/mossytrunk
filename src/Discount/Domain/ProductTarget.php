<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
class ProductTarget extends ConditionTarget
{
    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $productId;

    public function __construct(DiscountCondition $condition, Ulid $productId, ?string $variant = null)
    {
        parent::__construct($condition);
        $this->retarget($productId, $variant);
    }

    public function retarget(Ulid $productId, ?string $variant): void
    {
        $this->productId = $productId;
        $this->variant = $variant;
    }

    public function subjectId(): Ulid
    {
        return $this->productId;
    }

    public function concerns(?Ulid $categoryId, array $productIds): bool
    {
        return array_any($productIds, fn (Ulid $id): bool => $id->equals($this->productId));
    }

    public function kind(): string
    {
        return TargetKind::Product->value;
    }

    protected function matchesSubject(Ulid $productId, Ulid $categoryId, ?Ulid $formatId): bool
    {
        return $this->productId->equals($productId);
    }

    protected function specificityOfSubject(): int
    {
        return 3;
    }
}
