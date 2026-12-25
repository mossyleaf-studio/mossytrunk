<?php

declare(strict_types=1);

namespace App\Discount\Domain;

final class BasketIndex
{
    /** @var array<string, list<int>> */
    private array $ofSubject = [];

    /** @var array<string, array<int, true>> */
    private array $matched = [];

    /**
     * @param list<BasketLine> $lines
     */
    public function __construct(private readonly array $lines)
    {
        foreach ($lines as $index => $line) {
            $this->ofSubject[$line->productId->toBinary()][] = $index;
            $this->ofSubject[$line->categoryId->toBinary()][] = $index;
        }
    }

    /**
     * @return list<int>
     */
    public function matching(DiscountCondition $condition): array
    {
        $indexes = [];
        foreach ($condition->targets() as $target) {
            $indexes += $this->matchingTarget($target);
        }
        ksort($indexes);

        return array_keys($indexes);
    }

    public function price(int $index): int
    {
        return $this->lines[$index]->unitPrice->amount();
    }

    /**
     * @return array<int, true>
     */
    private function matchingTarget(ConditionTarget $target): array
    {
        $subject = $target->subjectId()->toBinary();
        $key = implode("\0", [$subject, $target->variant() ?? '', $target->collectionId()?->toBinary() ?? '']);
        if (!isset($this->matched[$key])) {
            $this->matched[$key] = [];
            foreach ($this->ofSubject[$subject] ?? [] as $index) {
                $line = $this->lines[$index];
                if ($target->matches($line->productId, $line->categoryId, $line->variant, $line->collectionId)) {
                    $this->matched[$key][$index] = true;
                }
            }
        }

        return $this->matched[$key];
    }
}
