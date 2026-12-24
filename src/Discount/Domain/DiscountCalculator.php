<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\Money;

final class DiscountCalculator
{
    /**
     * @param list<BasketLine>   $basket
     * @param list<DiscountRule> $rules
     *
     * @return list<AppliedDiscount>
     */
    public function calculate(array $basket, array $rules, \DateTimeImmutable $placedAt): array
    {
        $rules = array_filter($rules, static fn (DiscountRule $rule): bool => $rule->appliesAutomaticallyOn($placedAt));
        usort($rules, static fn (DiscountRule $a, DiscountRule $b): int => strcmp($a->name(), $b->name()) ?: strcmp((string) $a->id(), (string) $b->id()));

        usort($basket, static fn (BasketLine $a, BasketLine $b): int => $b->unitPrice->amount() <=> $a->unitPrice->amount());
        $left = array_map(static fn (BasketLine $line): int => $line->quantity, $basket);
        /** @var array<string, array{rule: DiscountRule, times: int, saving: Money, units: list<CoveredUnits>}> $applied */
        $applied = [];

        while (null !== $best = $this->bestApplication($basket, $left, $rules)) {
            [$rule, $taken, $saving] = $best;
            $times = self::repeats($left, $taken);
            $id = (string) $rule->id();
            $applied[$id] ??= ['rule' => $rule, 'times' => 0, 'saving' => Money::zero(), 'units' => []];
            foreach ($taken as [$index, $units]) {
                $applied[$id]['units'][] = new CoveredUnits($basket[$index]->productId, $basket[$index]->variant, $units * $times);
                $left[$index] -= $units * $times;
            }

            $applied[$id]['times'] += $times;
            $applied[$id]['saving'] = $applied[$id]['saving']->add($saving->multiply($times));
        }

        return array_values(array_map(
            static fn (array $entry): AppliedDiscount => new AppliedDiscount(
                $entry['times'] > 1 ? \sprintf('%s ×%d', $entry['rule']->name(), $entry['times']) : $entry['rule']->name(),
                $entry['saving'],
                $entry['rule']->id(),
                covers: CoveredUnits::tally($entry['units']),
            ),
            $applied,
        ));
    }

    /**
     * @param list<BasketLine>   $basket
     * @param array<int, int>    $left
     * @param list<DiscountRule> $rules
     *
     * @return array{DiscountRule, list<array{int, int}>, Money}|null
     */
    private function bestApplication(array $basket, array $left, array $rules): ?array
    {
        $best = null;

        foreach ($rules as $rule) {
            $taken = $this->take($basket, $left, $rule);
            if (null === $taken) {
                continue;
            }

            $saving = $rule->action()->saving(Money::sum(array_map(static fn (array $take): Money => $basket[$take[0]]->unitPrice->multiply($take[1]), $taken)));
            if ($saving->isPositive() && (null === $best || $saving->greaterThan($best[2]))) {
                $best = [$rule, $taken, $saving];
            }
        }

        return $best;
    }

    /**
     * @param list<BasketLine> $basket
     * @param array<int, int>  $left
     *
     * @return list<array{int, int}>|null
     */
    private function take(array $basket, array $left, DiscountRule $rule): ?array
    {
        $taken = [];
        foreach ($rule->conditionsMostSpecificFirst() as $condition) {
            $needed = $condition->quantity();
            foreach ($basket as $index => $line) {
                $units = min($needed, $left[$index]);
                if ($units > 0 && $condition->matches($line->productId, $line->categoryId, $line->variant, $line->collectionId)) {
                    $taken[] = [$index, $units];
                    $left[$index] -= $units;
                    $needed -= $units;
                }
            }
            if ($needed > 0) {
                return null;
            }
        }

        return $taken;
    }

    /**
     * @param array<int, int>       $left
     * @param list<array{int, int}> $taken
     */
    private static function repeats(array $left, array $taken): int
    {
        $perLine = [];
        foreach ($taken as [$index, $units]) {
            $perLine[$index] = ($perLine[$index] ?? 0) + $units;
        }

        $times = \PHP_INT_MAX;
        foreach ($perLine as $index => $units) {
            $times = min($times, (int) floor($left[$index] / $units));
        }

        return $times;
    }
}
