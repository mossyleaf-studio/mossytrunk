<?php

declare(strict_types=1);

namespace App\Tests\Unit\Discount\Domain;

use App\Discount\Domain\BasketLine;
use App\Discount\Domain\ConditionSpec;
use App\Discount\Domain\DiscountCalculator;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\Exception\DuplicateConditionTarget;
use App\Discount\Domain\TargetSpec;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use App\Tests\Support\UnitByUnitDiscountCalculator;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\Uid\Ulid;

final class DiscountCalculatorEquivalenceTest extends TestCase
{
    private Randomizer $random;

    public function testLineByLineFindsTheSameDiscountsAsUnitByUnitOnRandomBasketsAndRules(): void
    {
        $this->random = new Randomizer(new Mt19937(671));
        $products = [new Ulid(), new Ulid(), new Ulid(), new Ulid()];
        $categories = [new Ulid(), new Ulid()];
        $collection = new Ulid();
        $applied = 0;

        for ($run = 0; $run < 3_000; ++$run) {
            $basket = [];
            for ($i = $this->random->getInt(1, 6); $i > 0; --$i) {
                $product = $this->random->getInt(0, 3);
                $basket[] = new BasketLine(
                    $products[$product],
                    Money::cents($this->oneOf([1, 99, 333, 500, 500, 1_000, 1_500])),
                    $this->random->getInt(1, 25),
                    $categories[$product % 2],
                    $this->oneOf([null, 'A3', 'a3', 'A4']),
                    $this->oneOf([null, $collection]),
                );
            }
            $rules = [];
            for ($i = $this->random->getInt(1, 4); $i > 0; --$i) {
                $rule = $this->randomRule($products, $categories, $collection);
                if (null !== $rule) {
                    $rules[] = $rule;
                }
            }

            $expected = new UnitByUnitDiscountCalculator()->calculate($basket, $rules, TestMoment::get());
            $actual = new DiscountCalculator()->calculate($basket, $rules, TestMoment::get());

            self::assertSame(self::asArrays($expected), self::asArrays($actual), "run $run");
            $applied += [] === $expected ? 0 : 1;
        }

        self::assertGreaterThan(1_000, $applied);
    }

    public function testAMillionUnitsAreDiscountedWithoutGoingThroughEachOfThem(): void
    {
        $product = new Ulid();
        $category = new Ulid();
        $rules = [
            DiscountRule::create(TestWorkspace::get(), 'Lot de 3', [new ConditionSpec(3, [TargetSpec::category($category, 'Sticker')])], DiscountAction::fixedPrice(Money::cents(1_000))),
            DiscountRule::create(TestWorkspace::get(), 'Paire', [new ConditionSpec(2, [TargetSpec::product($product, 'Brume')])], DiscountAction::amountOff(Money::cents(100))),
        ];

        $startedAt = hrtime(true);
        $discounts = new DiscountCalculator()->calculate([new BasketLine($product, Money::cents(400), 1_000_001, $category)], $rules, TestMoment::get());

        self::assertLessThan(1.0, (hrtime(true) - $startedAt) / 1e9);
        self::assertSame(['Lot de 3 ×333333', 'Paire'], array_map(static fn (AppliedDiscount $discount): string => $discount->label, $discounts));
        self::assertSame([66_666_600, 100], array_map(static fn (AppliedDiscount $discount): int => $discount->amount->amount(), $discounts));
    }

    /**
     * @param list<Ulid> $products
     * @param list<Ulid> $categories
     */
    private function randomRule(array $products, array $categories, Ulid $collection): ?DiscountRule
    {
        $conditions = [];
        for ($i = $this->random->getInt(1, 3); $i > 0; --$i) {
            $targets = match ($this->random->getInt(0, 3)) {
                0 => [TargetSpec::product($products[$this->random->getInt(0, 3)], 'P', $this->oneOf([null, 'A3']))],
                1 => [TargetSpec::category($categories[$this->random->getInt(0, 1)], 'C', $this->oneOf([null, 'A4']))],
                2 => [TargetSpec::category($categories[$this->random->getInt(0, 1)], 'C', null, $collection, 'Collection')],
                default => [TargetSpec::product($products[0], 'P'), TargetSpec::category($categories[1], 'C')],
            };
            $conditions[] = new ConditionSpec($this->random->getInt(1, 5), $targets);
        }
        $action = match ($this->random->getInt(0, 2)) {
            0 => DiscountAction::fixedPrice(Money::cents($this->random->getInt(1, 3_000))),
            1 => DiscountAction::amountOff(Money::cents($this->random->getInt(1, 800))),
            default => DiscountAction::percentOff($this->oneOf([1, 333, 1_500, 3_333, 5_000, 10_000])),
        };

        try {
            return DiscountRule::create(TestWorkspace::get(), $this->oneOf(['A', 'B', 'C']), $conditions, $action);
        } catch (DuplicateConditionTarget) {
            return null;
        }
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $values
     *
     * @return T
     */
    private function oneOf(array $values): mixed
    {
        return $values[$this->random->getInt(0, \count($values) - 1)];
    }

    /**
     * @param list<AppliedDiscount> $discounts
     *
     * @return list<array<string, mixed>>
     */
    private static function asArrays(array $discounts): array
    {
        return array_map(static fn (AppliedDiscount $discount): array => [
            'label' => $discount->label,
            'amount' => $discount->amount->amount(),
            'ruleId' => (string) $discount->ruleId,
            'covers' => array_map(static fn ($cover): array => $cover->toArray(), $discount->covers),
        ], $discounts);
    }
}
