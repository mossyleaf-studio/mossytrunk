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
        $candidates = $this->candidates(new BasketIndex($basket), $left, $rules);
        /** @var array<string, array{rule: DiscountRule, times: int, saving: Money, units: list<CoveredUnits>}> $applied */
        $applied = [];

        while (null !== $best = $this->best($candidates, $left)) {
            $times = $best->repeats($left);
            $id = (string) $best->rule->id();
            $applied[$id] ??= ['rule' => $best->rule, 'times' => 0, 'saving' => Money::zero(), 'units' => []];
            foreach ($best->units() as $index => $units) {
                $applied[$id]['units'][] = new CoveredUnits($basket[$index]->productId, $basket[$index]->variant, $units * $times);
                $left[$index] -= $units * $times;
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
     * @param array<int, int>    $left
     * @param list<DiscountRule> $rules
     *
     * @return array<int, RuleCandidate>
     */
    private function candidates(BasketIndex $basket, array $left, array $rules): array
    {
        $candidates = array_map(static fn (DiscountRule $rule): RuleCandidate => new RuleCandidate($rule, $basket), $rules);

        return array_filter($candidates, static fn (RuleCandidate $candidate): bool => $candidate->take($left));
    }

    /**
     * @param array<int, RuleCandidate> $candidates
     * @param array<int, int>           $left
     */
    private function best(array &$candidates, array $left): ?RuleCandidate
    {
        while ([] !== $candidates) {
            $top = array_key_first($candidates);
            foreach ($candidates as $key => $candidate) {
                if ($candidate->saving()->greaterThan($candidates[$top]->saving())) {
                    $top = $key;
                }
            }
            if ($candidates[$top]->stillFits($left)) {
                return $candidates[$top];
            }
            if (!$candidates[$top]->take($left)) {
                unset($candidates[$top]);
            }
        }

        return null;
    }
}
