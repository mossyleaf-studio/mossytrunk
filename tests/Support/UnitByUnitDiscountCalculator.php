<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Discount\Domain\BasketLine;
use App\Discount\Domain\ConditionTarget;
use App\Discount\Domain\DiscountRule;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantLabel;
use Symfony\Component\Uid\Ulid;

final class UnitByUnitDiscountCalculator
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

        $units = $this->expand($basket);
        /** @var array<string, array{rule: DiscountRule, times: int, saving: Money, units: list<array{productId: Ulid, variant: ?string}>}> $applied */
        $applied = [];

        while (null !== $best = $this->bestApplication($units, $rules)) {
            [$rule, $unitKeys, $saving] = $best;
            $id = (string) $rule->id();
            $applied[$id] ??= ['rule' => $rule, 'times' => 0, 'saving' => Money::zero(), 'units' => []];
            foreach ($unitKeys as $key) {
                $applied[$id]['units'][] = ['productId' => $units[$key]['productId'], 'variant' => $units[$key]['variant']];
                unset($units[$key]);
            }

            ++$applied[$id]['times'];
            $applied[$id]['saving'] = $applied[$id]['saving']->add($saving);
        }

        return array_values(array_map(
            static fn (array $entry): AppliedDiscount => new AppliedDiscount(
                $entry['times'] > 1 ? \sprintf('%s ×%d', $entry['rule']->name(), $entry['times']) : $entry['rule']->name(),
                $entry['saving'],
                $entry['rule']->id(),
                covers: self::tally($entry['units']),
            ),
            $applied,
        ));
    }

    /**
     * @param list<BasketLine> $basket
     *
     * @return array<int, array{productId: Ulid, categoryId: Ulid, variant: ?string, collectionId: ?Ulid, price: Money}>
     */
    private function expand(array $basket): array
    {
        $units = [];
        foreach ($basket as $line) {
            for ($i = 0; $i < $line->quantity; ++$i) {
                $units[] = ['productId' => $line->productId, 'categoryId' => $line->categoryId, 'variant' => $line->variant, 'collectionId' => $line->collectionId, 'price' => $line->unitPrice];
            }
        }

        usort($units, static fn (array $a, array $b): int => $b['price']->amount() <=> $a['price']->amount());

        return $units;
    }

    /**
     * @param array<int, array{productId: Ulid, categoryId: Ulid, variant: ?string, collectionId: ?Ulid, price: Money}> $units
     * @param list<DiscountRule>                                                                                        $rules
     *
     * @return array{DiscountRule, list<int>, Money}|null
     */
    private function bestApplication(array $units, array $rules): ?array
    {
        $best = null;

        foreach ($rules as $rule) {
            $taken = $this->take($units, $rule);
            if (null === $taken) {
                continue;
            }

            $saving = $rule->action()->saving(Money::sum(array_map(static fn (int $key): Money => $units[$key]['price'], $taken)));
            if ($saving->isPositive() && (null === $best || $saving->greaterThan($best[2]))) {
                $best = [$rule, $taken, $saving];
            }
        }

        return $best;
    }

    /**
     * @param array<int, array{productId: Ulid, categoryId: Ulid, variant: ?string, collectionId: ?Ulid, price: Money}> $units
     *
     * @return list<int>|null
     */
    private function take(array $units, DiscountRule $rule): ?array
    {
        $taken = [];
        foreach ($rule->conditionsMostSpecificFirst() as $condition) {
            $matching = array_keys(array_filter($units, static fn (array $unit): bool => array_any($condition->targets(), static fn (ConditionTarget $target): bool => self::targets($target, $unit))));
            if (\count($matching) < $condition->quantity()) {
                return null;
            }
            foreach (\array_slice($matching, 0, $condition->quantity()) as $key) {
                $taken[] = $key;
                unset($units[$key]);
            }
        }

        return $taken;
    }

    /**
     * @param array{productId: Ulid, categoryId: Ulid, variant: ?string, collectionId: ?Ulid, price: Money} $unit
     */
    private static function targets(ConditionTarget $target, array $unit): bool
    {
        return ($target->subjectId()->equals($unit['productId']) || $target->subjectId()->equals($unit['categoryId']))
            && (null === $target->variant() || VariantLabel::hasFormat($unit['variant'], $target->variant()))
            && (null === $target->collectionId() || true === $unit['collectionId']?->equals($target->collectionId()));
    }

    /**
     * @param list<array{productId: Ulid, variant: ?string}> $units
     *
     * @return list<CoveredUnits>
     */
    private static function tally(array $units): array
    {
        $tallied = [];
        foreach ($units as $unit) {
            $key = new ItemKey($unit['productId'], $unit['variant'])->signature();
            $tallied[$key] = new CoveredUnits($unit['productId'], $unit['variant'], ($tallied[$key]->quantity ?? 0) + 1);
        }

        return array_values($tallied);
    }
}
