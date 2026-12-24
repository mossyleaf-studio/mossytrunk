<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Product\Domain\Exception\DuplicateCategoryVariant;
use App\Product\Domain\Exception\UnknownCategoryVariant;
use App\Shared\Domain\VariantLabel;
use App\Shared\Domain\VariantRenaming;
use App\Shared\Domain\VariantSide;

final readonly class CategoryVariants
{
    /**
     * @param list<string> $labels
     * @param list<string> $archived
     */
    private function __construct(private array $labels, private array $archived)
    {
    }

    /**
     * @param list<string> $variants
     * @param list<string> $archived
     */
    public static function of(array $variants, array $archived): self
    {
        return new self($variants, $archived);
    }

    /**
     * @return list<string>
     */
    public function labels(): array
    {
        return $this->labels;
    }

    /**
     * @return list<string>
     */
    public function archivedLabels(): array
    {
        return $this->archived;
    }

    /**
     * @return list<string>
     */
    public function activeLabels(): array
    {
        return array_values(array_filter($this->labels, fn (string $label): bool => !$this->isArchived($label)));
    }

    public function isArchived(string $label): bool
    {
        return array_any($this->archived, static fn (string $archived): bool => VariantLabel::hasFormat($label, $archived));
    }

    public function named(string $label): ?string
    {
        return VariantLabel::find($this->labels, $label);
    }

    public function spellingOf(string $label): string
    {
        $label = VariantLabel::clean($label);

        return $this->named($label) ?? $label;
    }

    public function offering(string $label): self
    {
        $label = VariantLabel::part($label);

        return null === $this->named($label) ? new self([...$this->labels, $label], $this->archived) : $this;
    }

    /**
     * @param list<string> $labels
     */
    public function defining(array $labels): self
    {
        $defined = [];
        foreach ($labels as $label) {
            $label = VariantLabel::part($label);
            if (null !== VariantLabel::find($defined, $label)) {
                throw new DuplicateCategoryVariant($label);
            }
            $defined[] = $label;
        }

        return new self($defined, array_values(array_filter($this->archived, static fn (string $archived): bool => null !== VariantLabel::find($defined, $archived))));
    }

    /**
     * @param list<string> $labels
     */
    public function archiving(array $labels, string $categoryName): self
    {
        $archived = [];
        foreach ($labels as $label) {
            $known = $this->named($label) ?? throw new UnknownCategoryVariant($categoryName, trim($label));
            if (null === VariantLabel::find($archived, $known)) {
                $archived[] = $known;
            }
        }

        return new self($this->labels, $archived);
    }

    public function renaming(string $from, string $to): self
    {
        $to = VariantLabel::part($to);
        $namesake = $this->named($to);
        if (null !== $namesake && !VariantLabel::same($namesake, $from)) {
            throw new DuplicateCategoryVariant($to);
        }

        return new self(VariantRenaming::renamed($this->labels, $from, $to, VariantSide::Format), VariantRenaming::renamed($this->archived, $from, $to, VariantSide::Format));
    }
}
