<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use Symfony\Component\Uid\Ulid;

final readonly class SellableItem
{
    public function __construct(
        public ?Ulid $productId,
        public ?string $variant,
        public string $productName,
        public Money $sellingPrice,
        public Money $buyingPrice,
        public ?Ulid $categoryId,
        public bool $outsideCatalogue = false,
    ) {
    }

    public static function unknown(string $label, Money $sellingPrice): self
    {
        return new self(null, null, $label, $sellingPrice, Money::zero(), null);
    }

    public static function outsideCatalogue(string $label, ?string $variation, Money $sellingPrice): self
    {
        return new self(null, $variation, $label, $sellingPrice, Money::zero(), null, true);
    }

    public function isKnown(): bool
    {
        return null !== $this->productId;
    }

    public function key(): ?ItemKey
    {
        return null === $this->productId ? null : new ItemKey($this->productId, $this->variant);
    }

    public function at(Money $sellingPrice): self
    {
        return new self($this->productId, $this->variant, $this->productName, $sellingPrice, $this->buyingPrice, $this->categoryId, $this->outsideCatalogue);
    }

    public function label(): string
    {
        return VariantLabel::display($this->productName, $this->variant);
    }
}
