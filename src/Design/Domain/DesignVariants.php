<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Design\Domain\Exception\DuplicateDesignVariant;
use App\Design\Domain\Exception\UnknownDesignVariant;
use App\Shared\Domain\VariantLabel;
use App\Shared\Domain\VariantRenaming;
use App\Shared\Domain\VariantSide;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class DesignVariants
{
    /**
     * @param list<string> $labels
     * @param list<string> $archived
     */
    private function __construct(
        #[ORM\Column(name: 'variants', type: 'json', options: ['default' => '[]'])]
        private array $labels = [],
        #[ORM\Column(name: 'archived_variants', type: 'json', options: ['default' => '[]'])]
        private array $archived = [],
    ) {
    }

    public static function none(): self
    {
        return new self();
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
        return array_values(array_filter($this->labels, fn (string $label): bool => null === VariantLabel::find($this->archived, $label)));
    }

    private function find(string $label): ?string
    {
        return VariantLabel::find($this->labels, $label);
    }

    public function known(string $label, string $designName): string
    {
        return $this->find($label) ?? throw new UnknownDesignVariant($designName, trim($label));
    }

    public function with(string $label): self
    {
        $label = VariantLabel::part($label);
        if (null !== $this->find($label)) {
            throw new DuplicateDesignVariant($label);
        }

        return new self([...$this->labels, $label], $this->archived);
    }

    /**
     * @param list<string> $labels
     */
    public function joinedBy(array $labels): self
    {
        return array_reduce($labels, static fn (self $variants, string $label): self => null === $variants->find($label) ? $variants->with($label) : $variants, $this);
    }

    public function renamed(string $from, string $to): self
    {
        $to = VariantLabel::part($to);
        if (!VariantLabel::same($from, $to) && null !== $this->find($to)) {
            throw new DuplicateDesignVariant($to);
        }

        return new self(VariantRenaming::renamed($this->labels, $from, $to, VariantSide::Option), VariantRenaming::renamed($this->archived, $from, $to, VariantSide::Option));
    }

    public function archiving(string $label, bool $archived): self
    {
        $current = $this->find($label);
        $others = self::except($this->archived, $label);

        return new self($this->labels, $archived && null !== $current ? [...$others, $current] : $others);
    }

    public function without(string $label): self
    {
        return new self(self::except($this->labels, $label), self::except($this->archived, $label));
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
