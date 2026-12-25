<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Shared\Domain\Money;

final class RuleCandidate
{
    /** @var list<list<int>> */
    private array $lines = [];

    /** @var array<int, int> */
    private array $missing = [];

    /** @var array<int, int> */
    private array $cursors = [];

    /** @var array<int, array<int, int>> */
    private array $held = [];

    private int $total = 0;

    private int $priced = -1;

    private int $seen = 0;

    private Money $saving;

    public function __construct(public readonly DiscountRule $rule, private readonly BasketIndex $basket)
    {
        foreach ($rule->conditionsMostSpecificFirst() as $condition) {
            $this->lines[] = $basket->matching($condition);
            $this->missing[] = $condition->quantity();
            $this->cursors[] = 0;
        }
        $this->saving = Money::zero();
    }

    /**
     * @param array<int, int> $left
     * @param list<int>       $drawn
     */
    public function settle(array $left, array $drawn): bool
    {
        for ($count = \count($drawn); $this->seen < $count; ++$this->seen) {
            $this->release($drawn[$this->seen], $left);
        }
        while ([] !== $this->missing) {
            if (!$this->fill(min(array_keys($this->missing)), $left)) {
                return false;
            }
        }
        if ($this->priced !== $this->total) {
            $this->priced = $this->total;
            $this->saving = $this->rule->action()->saving(Money::cents($this->total));
        }

        return $this->saving->isPositive();
    }

    /**
     * @return list<array{int, int}>
     */
    public function holdings(): array
    {
        $holdings = [];
        foreach ($this->held as $line => $conditions) {
            foreach ($conditions as $condition => $units) {
                $holdings[$condition * $this->basket->size() + $line] = [$line, $units];
            }
        }
        ksort($holdings);

        return array_values($holdings);
    }

    public function saving(): Money
    {
        return $this->saving;
    }

    /**
     * @param array<int, int> $left
     */
    private function fill(int $condition, array $left): bool
    {
        $lines = $this->lines[$condition];
        for ($count = \count($lines); $this->cursors[$condition] < $count; ++$this->cursors[$condition]) {
            $line = $lines[$this->cursors[$condition]];
            if (!$left[$line]) {
                continue;
            }
            $this->hold($condition, $line, $this->missing[$condition]);
            $this->release($line, $left);
            $this->basket->claim($line, $this->taken($line));
            if (!isset($this->missing[$condition])) {
                return true;
            }
        }

        return false;
    }

    private function taken(int $line): int
    {
        return array_sum($this->held[$line] ?? []);
    }

    /**
     * @param array<int, int> $left
     */
    private function release(int $line, array $left): void
    {
        $excess = $this->taken($line) - $left[$line];
        while ($excess > 0 && [] !== $this->held[$line]) {
            $condition = max(array_keys($this->held[$line]));
            $units = min($excess, $this->held[$line][$condition]);
            $this->hold($condition, $line, -$units);
            $excess -= $units;
        }
    }

    private function hold(int $condition, int $line, int $units): void
    {
        $this->held[$line][$condition] = ($this->held[$line][$condition] ?? 0) + $units;
        if (!$this->held[$line][$condition]) {
            unset($this->held[$line][$condition]);
        }
        $this->missing[$condition] = ($this->missing[$condition] ?? 0) - $units;
        if (!$this->missing[$condition]) {
            unset($this->missing[$condition]);
        }
        $this->total += $this->basket->price($line) * $units;
    }
}
