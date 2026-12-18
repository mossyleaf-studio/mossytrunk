<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Embeddable]
final readonly class ItemKey
{
    public function __construct(
        #[ORM\Column(type: UlidType::NAME)]
        public Ulid $productId,
        #[ORM\Column(nullable: true)]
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
