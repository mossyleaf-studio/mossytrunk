<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Shared\Domain\VariantLabel;

final class BasketIndex
{
    /** @var array<string, array<string, array<string, array<int, true>>>> */
    private array $matching = [];

    /** @var array<int, int> */
    private array $claimed = [];

    /**
     * @param list<BasketLine> $lines
     */
    public function __construct(private readonly array $lines)
    {
        foreach ($lines as $index => $line) {
            $variants = ['', ...(null === $line->variant ? [] : VariantLabel::formatKeys($line->variant))];
            $collections = ['', $line->collectionId?->toBinary() ?? ''];
            foreach ([$line->productId->toBinary(), $line->categoryId->toBinary()] as $subject) {
                foreach ($variants as $variant) {
                    foreach ($collections as $collection) {
                        $this->matching[$subject][$variant][$collection][$index] = true;
                    }
                }
            }
        }
    }

    /**
     * @return list<int>
     */
    public function matching(DiscountCondition $condition): array
    {
        $indexes = [];
        foreach ($condition->targets() as $target) {
            $variant = null === $target->variant() ? '' : VariantLabel::formatKey($target->variant());
            $indexes += $this->matching[$target->subjectId()->toBinary()][$variant][$target->collectionId()?->toBinary() ?? ''] ?? [];
        }
        ksort($indexes);

        return array_keys($indexes);
    }

    public function price(int $index): int
    {
        return $this->lines[$index]->unitPrice->amount();
    }

    public function claim(int $index, int $units): void
    {
        $this->claimed[$index] = max($units, $this->claimed($index));
    }

    public function claimed(int $index): int
    {
        return $this->claimed[$index] ?? 0;
    }

    public function size(): int
    {
        return \count($this->lines);
    }
}
