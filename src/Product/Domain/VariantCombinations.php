<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Shared\Domain\VariantLabel;

final readonly class VariantCombinations
{
    /**
     * @param list<string> $labels
     * @param list<string> $formats
     */
    private function __construct(private array $labels, private array $formats)
    {
    }

    /**
     * @param list<string> $labels
     * @param list<string> $formats
     */
    public static function of(array $labels, array $formats): self
    {
        return new self($labels, $formats);
    }

    /**
     * @return list<string>
     */
    public function labels(): array
    {
        return $this->labels;
    }

    public function adding(string $part): self
    {
        $part = VariantLabel::sold($part, $this->formats);
        if (VariantLabel::isCombination($part)) {
            return $this->with([$part]);
        }
        if (array_any($this->labels, fn (string $label): bool => VariantLabel::contains($label, $part, $this->formats))) {
            return $this;
        }
        $isFormat = null !== VariantLabel::find($this->formats, $part);
        $others = $this->parts($isFormat ? 1 : 0);
        if ([] === $others) {
            return $this->with([$part]);
        }
        $combinations = array_map(static fn (string $other): string => $isFormat ? VariantLabel::compose($part, $other) : VariantLabel::compose($other, $part), $others);
        $kept = [] === $this->parts($isFormat ? 0 : 1) ? array_values(array_diff($this->labels, $others)) : $this->labels;

        return (new self($kept, $this->formats))->with($combinations);
    }

    public function removing(string $part): self
    {
        $kept = array_values(array_filter($this->labels, fn (string $label): bool => !VariantLabel::contains($label, $part, $this->formats)));
        if ([] !== $kept) {
            return new self($kept, $this->formats);
        }
        $others = $this->parts(null === VariantLabel::find($this->parts(0), $part) ? 0 : 1);

        return (new self([], $this->formats))->with(array_values(array_filter($others, static fn (string $other): bool => !VariantLabel::same($other, $part))));
    }

    public function removingOption(string $option): self
    {
        $kept = array_values(array_filter($this->labels, fn (string $label): bool => !VariantLabel::hasOption($label, $option, $this->formats)));

        return [] !== $kept ? new self($kept, $this->formats) : (new self([], $this->formats))->with($this->parts(0));
    }

    /**
     * @param list<string> $labels
     */
    private function with(array $labels): self
    {
        $all = $this->labels;
        foreach ($labels as $label) {
            if (null === VariantLabel::find($all, $label)) {
                $all[] = $label;
            }
        }
        $ordered = [];
        foreach ($this->formats as $format) {
            array_push($ordered, ...array_filter($all, fn (string $label): bool => VariantLabel::same(VariantLabel::split($label, $this->formats)[0], $format)));
        }

        return new self([...$ordered, ...array_values(array_diff($all, $ordered))], $this->formats);
    }

    /**
     * @param 0|1 $side
     *
     * @return list<string>
     */
    private function parts(int $side): array
    {
        $parts = array_map(fn (string $label): ?string => VariantLabel::split($label, $this->formats)[$side], $this->labels);

        return array_values(array_unique(array_filter($parts, is_string(...))));
    }
}
