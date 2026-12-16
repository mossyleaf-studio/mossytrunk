<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use Symfony\Component\Uid\Ulid;

final readonly class ItemKey
{
    public function __construct(
        public Ulid $productId,
        public ?string $variant,
    ) {
    }

    public function equals(self $other): bool
    {
        return $this->productId->equals($other->productId) && VariantLabel::same($this->variant, $other->variant);
    }

    public function signature(): string
    {
        return $this->productId.'|'.(null === $this->variant ? '' : '='.mb_strtolower(trim($this->variant)));
    }
}
