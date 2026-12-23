<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Product\Domain\Exception\DuplicateVariant;
use App\Product\Domain\Exception\ProductHasNoVariants;
use App\Product\Domain\Exception\UnknownVariant;
use App\Product\Domain\Exception\VariantChoiceMissing;
use App\Product\Domain\Exception\VariantRequired;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\VariantLabel;

final readonly class ProductVariants
{
    /**
     * @param list<string> $labels
     */
    private function __construct(private array $labels)
    {
    }

    /**
     * @param list<string> $labels
     */
    public static function of(array $labels): self
    {
        return new self($labels);
    }

    /**
     * @return list<string>
     */
    public function labels(): array
    {
        return $this->labels;
    }

    public function with(string $label): self
    {
        $label = VariantLabel::clean($label);
        if (null !== $this->named($label)) {
            throw new DuplicateVariant($label);
        }

        return new self([...$this->labels, $label]);
    }

    public function without(string $label): self
    {
        return new self(array_values(array_filter($this->labels, static fn (string $existing): bool => !VariantLabel::same($existing, $label))));
    }

    public function renamed(string $from, string $to): self
    {
        $to = VariantLabel::clean($to);
        $renamed = VariantLabel::renamed($this->labels, $from, $to);
        if (\count(array_unique(array_map(mb_strtolower(...), $renamed))) < \count($renamed)) {
            throw new DuplicateVariant($to);
        }

        return new self($renamed);
    }

    /**
     * @param list<string> $labels
     */
    public function replacedBy(array $labels): self
    {
        return array_reduce($labels, static fn (self $variants, string $label): self => $variants->with($label), new self([]));
    }

    public function any(): bool
    {
        return [] !== $this->labels;
    }

    public function offers(?string $label): bool
    {
        return VariantLabel::offers($this->labels, $label);
    }

    public function named(string $label): ?string
    {
        return VariantLabel::find($this->labels, $label);
    }

    /**
     * @return list<string>
     */
    public function activeIn(Category $category): array
    {
        return array_values(array_filter($this->labels, static fn (string $label): bool => !$category->isVariantArchived($label)));
    }

    public function chosen(?string $choice, string $productName): ?string
    {
        $choice = OptionalText::of($choice);
        if (!$this->any()) {
            return null === $choice ? null : throw new ProductHasNoVariants($productName);
        }

        return null === $choice
            ? throw new VariantRequired($productName) : $this->named($choice) ?? throw new UnknownVariant($productName, $choice);
    }

    public function assertChosenAmong(Category $category, string $productName): void
    {
        $formats = $category->variants();
        if ([] !== $formats && !array_any($this->labels, static fn (string $label): bool => null !== VariantLabel::split($label, $formats)[0])) {
            throw new VariantChoiceMissing($productName, $category->name());
        }
    }
}
