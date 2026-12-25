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
use App\Shared\Domain\VariantRenaming;
use App\Shared\Domain\VariantSide;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class ProductVariants
{
    /**
     * @param list<string> $labels
     * @param list<string> $archived
     */
    private function __construct(
        #[ORM\Column(name: 'variants', type: 'json')]
        private array $labels,
        #[ORM\Column(name: 'archived_variants', type: 'json', options: ['default' => '[]'])]
        private array $archived = [],
    ) {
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

        VariantLengths::assertStorable([$label]);

        return new self([...$this->labels, $label], $this->archived);
    }

    public function without(string $label): self
    {
        return new self(self::except($this->labels, $label), $this->archived);
    }

    /**
     * @param list<string> $formats
     */
    public function renamed(string $from, string $to, VariantSide $side, array $formats = []): self
    {
        $to = VariantLabel::clean($to);
        $renamed = VariantRenaming::renamed($this->labels, $from, $to, $side, $formats);
        if (\count(array_unique(array_map(mb_strtolower(...), $renamed))) < \count($renamed)) {
            throw new DuplicateVariant($to);
        }

        VariantLengths::assertStorable($renamed);

        return new self($renamed, VariantSide::Option === $side ? VariantRenaming::renamed($this->archived, $from, $to, $side) : $this->archived);
    }

    /**
     * @param list<string> $labels
     */
    public function replacedBy(array $labels): self
    {
        return array_reduce($labels, static fn (self $variants, string $label): self => $variants->with($label), new self([], $this->archived));
    }

    public function archiving(string $option, bool $archived): self
    {
        $others = self::except($this->archived, $option);

        return new self($this->labels, $archived ? [...$others, $option] : $others);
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
        $formats = $category->variants();

        return array_values(array_filter($this->labels, fn (string $label): bool => !$category->isVariantArchived($label)
            && !array_any($this->archived, static fn (string $option): bool => VariantLabel::hasOption($label, $option, $formats))));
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

    /**
     * @param list<string> $labels
     *
     * @return list<string>
     */
    private static function except(array $labels, string $label): array
    {
        return array_values(array_filter($labels, static fn (string $existing): bool => !VariantLabel::same($existing, $label)));
    }
}
