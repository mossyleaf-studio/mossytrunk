<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Product\Domain\Exception\DuplicateVariant;
use App\Product\Domain\Exception\ProductHasNoVariants;
use App\Product\Domain\Exception\UnknownVariant;
use App\Product\Domain\Exception\VariantRequired;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\VariantLabel;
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
        #[ORM\Column(name: 'former_variant', length: 100, nullable: true)]
        private ?string $former = null,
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

        return clone ($this, ['labels' => [...$this->labels, $label]]);
    }

    public function without(string $label): self
    {
        return clone ($this, ['labels' => self::except($this->labels, $label), 'archived' => self::except($this->archived, $label)]);
    }

    public function renamed(string $from, string $to): self
    {
        $to = VariantLabel::clean($to);
        if (null !== $this->named($from) && null !== $this->without($from)->named($to)) {
            throw new DuplicateVariant($to);
        }

        return clone ($this, ['labels' => VariantLabel::renamed($this->labels, $from, $to), 'archived' => VariantLabel::renamed($this->archived, $from, $to)]);
    }

    /**
     * @param list<string> $labels
     */
    public function replacedBy(array $labels): self
    {
        $replaced = array_reduce($labels, static fn (self $variants, string $label): self => $variants->with($label), new self([]));

        return clone ($this, ['labels' => $replaced->labels, 'archived' => array_values(array_filter($this->archived, static fn (string $label): bool => null !== $replaced->named($label)))]);
    }

    public function archiving(string $label, bool $archived): self
    {
        $current = $this->named($label);
        $others = self::except($this->archived, $label);

        return clone ($this, ['archived' => $archived && null !== $current ? [...$others, $current] : $others]);
    }

    public function wasSoldAs(string $suffix): bool
    {
        return VariantLabel::same($this->former, $suffix);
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
        return array_values(array_filter($this->labels, fn (string $label): bool => !$category->isVariantArchived($label) && null === VariantLabel::find($this->archived, $label)));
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
