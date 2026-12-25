<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Shared\Domain\Money;

final class RuleCandidate
{
    /** @var list<int> */
    private array $quantities = [];

    /** @var list<list<int>> */
    private array $lines = [];

    /** @var array<int, int> */
    private array $firstAvailable = [];

    /** @var array<int, int> */
    private array $units = [];

    private Money $saving;

    public function __construct(public readonly DiscountRule $rule, private readonly BasketIndex $basket)
    {
        foreach ($rule->conditionsMostSpecificFirst() as $condition) {
            $this->quantities[] = $condition->quantity();
            $this->lines[] = $basket->matching($condition);
        }
        $this->saving = Money::zero();
    }

    /**
     * @param array<int, int> $left
     */
    public function take(array $left): bool
    {
        $this->units = [];
        foreach ($this->quantities as $position => $quantity) {
            if (!$this->takeFor($position, $quantity, $left)) {
                return false;
            }
        }
        $total = 0;
        foreach ($this->units as $index => $units) {
            $total += $this->basket->price($index) * $units;
        }
        $this->saving = $this->rule->action()->saving(Money::cents($total));

        return [] !== $this->units && $this->saving->isPositive();
    }

    /**
     * @param array<int, int> $left
     */
    public function stillFits(array $left): bool
    {
        foreach ($this->units as $index => $units) {
            if ($left[$index] < $units) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, int> $left
     */
    public function repeats(array $left): int
    {
        $times = \PHP_INT_MAX;
        foreach ($this->units as $index => $units) {
            $times = min($times, (int) floor($left[$index] / $units));
        }

        return $times;
    }

    /**
     * @return array<int, int>
     */
    public function units(): array
    {
        return $this->units;
    }

    public function saving(): Money
    {
        return $this->saving;
    }

    /**
     * @param array<int, int> $left
     */
    private function takeFor(int $position, int $needed, array $left): bool
    {
        $lines = $this->lines[$position];
        $count = \count($lines);
        $first = $this->firstAvailable[$position] ?? 0;
        while ($first < $count && 0 === $left[$lines[$first]]) {
            ++$first;
        }
        $this->firstAvailable[$position] = $first;

        for ($next = $first; $needed > 0 && $next < $count; ++$next) {
            $index = $lines[$next];
            $units = min($needed, $left[$index] - ($this->units[$index] ?? 0));
            if ($units > 0) {
                $this->units[$index] = ($this->units[$index] ?? 0) + $units;
                $needed -= $units;
            }
        }

        return $needed <= 0;
    }
}
