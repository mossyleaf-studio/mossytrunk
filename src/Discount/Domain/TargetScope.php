<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Shared\Domain\VariantLabel;
use Symfony\Component\Uid\Ulid;

final readonly class TargetScope
{
    /**
     * @param list<Ulid>   $productIds
     * @param list<string> $formats
     */
    public function __construct(
        private ?Ulid $categoryId,
        private array $productIds,
        private array $formats = [],
    ) {
    }

    public function reaches(ConditionTarget $target): bool
    {
        return $target->concerns($this->categoryId, $this->productIds) && null === VariantLabel::find($this->formats, (string) $target->variant());
    }
}
