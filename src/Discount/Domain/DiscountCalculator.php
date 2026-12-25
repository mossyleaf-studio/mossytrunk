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
        $index = new BasketIndex($basket);
        $drawn = [];
        $candidates = array_filter(
            array_map(static fn (DiscountRule $rule): RuleCandidate => new RuleCandidate($rule, $index), $rules),
            static fn (RuleCandidate $candidate): bool => $candidate->settle($left, $drawn),
        );
        /** @var array<string, array{rule: DiscountRule, times: int, saving: Money, units: list<CoveredUnits>}> $applied */
        $applied = [];

        while (null !== $best = $this->best($candidates, $left, $drawn)) {
            $holdings = $best->holdings();
            $times = self::repeats($left, $holdings);
            $id = (string) $best->rule->id();
            $applied[$id] ??= ['rule' => $best->rule, 'times' => 0, 'saving' => Money::zero(), 'units' => []];
            foreach ($holdings as [$line, $units]) {
                $applied[$id]['units'][] = new CoveredUnits($basket[$line]->productId, $basket[$line]->variant, $units * $times);
                $left[$line] -= $units * $times;
                if ($left[$line] < $index->claimed($line)) {
                    $drawn[] = $line;
                }
            }

            $applied[$id]['times'] += $times;
            $applied[$id]['saving'] = $applied[$id]['saving']->add($best->saving()->multiply($times));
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
     * @param array<int, RuleCandidate> $candidates
     * @param array<int, int>           $left
     * @param list<int>                 $drawn
     */
    private function best(array &$candidates, array $left, array $drawn): ?RuleCandidate
    {
        $best = null;
        foreach ($candidates as $key => $candidate) {
            if (null !== $best && !$candidate->saving()->greaterThan($best->saving())) {
                continue;
            }
            if (!$candidate->settle($left, $drawn)) {
                unset($candidates[$key]);
            } elseif (null === $best || $candidate->saving()->greaterThan($best->saving())) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * @param array<int, int>       $left
     * @param list<array{int, int}> $holdings
     */
    private static function repeats(array $left, array $holdings): int
    {
        $perLine = [];
        foreach ($holdings as [$line, $units]) {
            $perLine[$line] = ($perLine[$line] ?? 0) + $units;
        }

        $times = \PHP_INT_MAX;
        foreach ($perLine as $line => $units) {
            $times = min($times, (int) floor($left[$line] / $units));
        }

        return $times;
    }
}
