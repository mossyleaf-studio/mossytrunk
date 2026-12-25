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

    /** @var array<int, int> */
    private array $held = [];

    /** @var array<int, int> */
    private array $taken = [];

    /** @var array<int, int> */
    private array $lastHolder = [];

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
            $line = $drawn[$this->seen];
            if (($this->taken[$line] ?? 0) > $left[$line]) {
                $this->release($line, $left);
            }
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

        return [] !== $this->held && $this->saving->isPositive();
    }

    /**
     * @return list<array{int, int}>
     */
    public function holdings(): array
    {
        ksort($this->held);
        $holdings = [];
        foreach ($this->held as $key => $units) {
            $holdings[] = [$key % $this->basket->size(), $units];
        }

        return $holdings;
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
            $units = min($this->missing[$condition] ?? 0, $left[$line] - ($this->taken[$line] ?? 0) + $this->heldAfter($condition, $line));
            if ($units > 0) {
                $this->hold($condition, $line, $units);
                $this->release($line, $left);
            }
            if (!isset($this->missing[$condition])) {
                return true;
            }
        }

        return false;
    }

    private function heldAfter(int $condition, int $line): int
    {
        $held = 0;
        for ($later = $this->lastHolder[$line] ?? 0; $later > $condition; --$later) {
            $held += $this->held[$later * $this->basket->size() + $line] ?? 0;
        }

        return $held;
    }

    /**
     * @param array<int, int> $left
     */
    private function release(int $line, array $left): void
    {
        $excess = ($this->taken[$line] ?? 0) - $left[$line];
        for ($condition = $this->lastHolder[$line] ?? 0; $excess > 0; --$condition) {
            $units = min($excess, $this->held[$condition * $this->basket->size() + $line] ?? 0);
            if ($units > 0) {
                $this->hold($condition, $line, -$units);
                $excess -= $units;
            }
        }
    }

    private function hold(int $condition, int $line, int $units): void
    {
        $key = $condition * $this->basket->size() + $line;
        $this->held[$key] = ($this->held[$key] ?? 0) + $units;
        if (!$this->held[$key]) {
            unset($this->held[$key]);
        }
        $this->taken[$line] = ($this->taken[$line] ?? 0) + $units;
        $this->basket->claim($line, $this->taken[$line]);
        $this->lastHolder[$line] = max($condition, $this->lastHolder[$line] ?? 0);
        $this->missing[$condition] = ($this->missing[$condition] ?? 0) - $units;
        if (!$this->missing[$condition]) {
            unset($this->missing[$condition]);
        }
        $this->total += $this->basket->price($line) * $units;
    }
}
