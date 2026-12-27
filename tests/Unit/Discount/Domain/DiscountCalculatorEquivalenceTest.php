<?php

declare(strict_types=1);

namespace App\Tests\Unit\Discount\Domain;

use App\Discount\Domain\BasketLine;
use App\Discount\Domain\ConditionSpec;
use App\Discount\Domain\DiscountCalculator;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\TargetSpec;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use App\Tests\Support\UnitByUnitDiscountCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\Uid\Ulid;

final class DiscountCalculatorEquivalenceTest extends TestCase
{
    private Randomizer $random;

    /**
     * @return iterable<string, array{int}>
     */
    public static function seeds(): iterable
    {
        yield 'first' => [671];
        yield 'one product under two spellings of a variant' => [12_345];
    }

    #[DataProvider('seeds')]
    public function testLineByLineFindsTheSameDiscountsAsUnitByUnitOnRandomBasketsAndRules(int $seed): void
    {
        $this->random = new Randomizer(new Mt19937($seed));
        $products = [new Ulid(), new Ulid(), new Ulid(), new Ulid()];
        $categories = [new Ulid(), new Ulid()];
        $collection = new Ulid();
        $applied = 0;

        for ($run = 0; $run < 2_000; ++$run) {
            $basket = [];
            for ($i = $this->random->getInt(1, 6); $i > 0; --$i) {
                $product = $this->random->getInt(0, 3);
                $basket[] = new BasketLine(
                    $products[$product],
                    Money::cents($this->oneOf([1, 99, 333, 500, 500, 1_000, 1_500])),
                    $this->random->getInt(1, 12),
                    $categories[$product % 2],
                    $this->oneOf([null, 'A3', 'a3', 'A4']),
                    $this->oneOf([null, $collection]),
                );
            }
            $rules = [];
            for ($i = $this->random->getInt(1, 8); $i > 0; --$i) {
                $rules[] = $this->randomRule($products, $categories, $collection);
            }
            $rules = $this->random->shuffleArray($rules);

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

        $startedAt = self::processorSeconds();
        $discounts = new DiscountCalculator()->calculate([new BasketLine($product, Money::cents(400), 1_000_001, $category)], $rules, TestMoment::get());

        self::assertLessThan(1.0, self::processorSeconds() - $startedAt);
        self::assertSame(['Lot de 3 ×333333', 'Paire'], array_map(static fn (AppliedDiscount $discount): string => $discount->label, $discounts));
        self::assertSame([66_666_600, 100], array_map(static fn (AppliedDiscount $discount): int => $discount->amount->amount(), $discounts));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function worstShapes(): iterable
    {
        foreach (['equal rules', 'free units at falling prices', 'many conditions', 'small and large quantities', 'overlapping conditions', 'long variants', 'cheap fixed prices', 'large conditions'] as $shape) {
            yield $shape => [$shape];
        }
    }

    #[Group('timing')]
    #[DataProvider('worstShapes')]
    public function testTheMostAndLargestRulesAWorkspaceMayHoldPriceAFullOrderWithinASecond(string $shape): void
    {
        $category = new Ulid();
        $products = array_map(static fn (): Ulid => new Ulid(), range(1, 500));
        $units = ['small and large quantities' => 1, 'cheap fixed prices' => 5, 'many conditions' => 3, 'large conditions' => 1][$shape] ?? 3;
        $basket = array_map(static fn (int $index): BasketLine => new BasketLine($products[$index], Money::cents(100 * (500 - $index)), 'many conditions' === $shape && $index >= 451 ? 1_000 : $units, $category, 'A3 · red'), range(0, 499));
        $rules = array_map(fn (int $rule): DiscountRule => $this->worstRule($shape, $rule, $category, $products), range(0, 199));

        $startedAt = self::processorSeconds();
        $discounts = new DiscountCalculator()->calculate($basket, $rules, TestMoment::get());

        self::assertLessThan(1.0, self::processorSeconds() - $startedAt);
        self::assertSame('long variants' === $shape, [] === $discounts);
    }

    private static function processorSeconds(): float
    {
        $usage = getrusage();
        self::assertIsArray($usage);
        ['ru_utime.tv_sec' => $user, 'ru_utime.tv_usec' => $userMicro, 'ru_stime.tv_sec' => $system, 'ru_stime.tv_usec' => $systemMicro] = $usage;
        self::assertIsInt($user);
        self::assertIsInt($userMicro);
        self::assertIsInt($system);
        self::assertIsInt($systemMicro);

        return $user + $system + ($userMicro + $systemMicro) / 1e6;
    }

    /**
     * @param list<Ulid> $products
     */
    private function worstRule(string $shape, int $rule, Ulid $category, array $products): DiscountRule
    {
        $any = static fn (int $quantity, ?string $variant = null): ConditionSpec => new ConditionSpec($quantity, [TargetSpec::category($category, 'C', $variant)]);
        $conditions = match ($shape) {
            'equal rules', 'free units at falling prices' => [$any(2)],
            'many conditions' => [$any(2), ...array_map(static fn (int $target): ConditionSpec => new ConditionSpec(1, [TargetSpec::product($products[450 + $target], 'P')]), range(1, 49))],
            'small and large quantities' => [$any(0 === $rule ? 1 : 100 + $rule % 151)],
            'overlapping conditions' => [$any(1), $any(1, 'A3'), $any(1, 'A3 · red')],
            'long variants' => [new ConditionSpec(1, array_map(static fn (int $target): TargetSpec => TargetSpec::category($category, 'C', sprintf('A3 · %s%05d', str_repeat('é', 80), 50 * $rule + $target)), range(0, 49)))],
            'cheap fixed prices' => [$any(3)],
            default => [$any(400 + $rule % 100)],
        };
        $action = match (true) {
            'free units at falling prices' === $shape, 'many conditions' === $shape => DiscountAction::percentOff(10_000),
            'cheap fixed prices' === $shape, 'small and large quantities' === $shape && 0 === $rule => DiscountAction::fixedPrice(Money::cents(1 + $rule)),
            'small and large quantities' === $shape, 'large conditions' === $shape => DiscountAction::percentOff(intdiv(10_000, 100 + $rule % 151)),
            default => DiscountAction::percentOff(1_000),
        };

        return DiscountRule::create(TestWorkspace::get(), sprintf('Remise %03d', $rule), $conditions, $action);
    }

    /**
     * @param list<Ulid> $products
     * @param list<Ulid> $categories
     */
    private function randomRule(array $products, array $categories, Ulid $collection): DiscountRule
    {
        $targets = [
            [TargetSpec::product($products[0], 'P', 'A3')],
            [TargetSpec::product($products[1], 'P')],
            [TargetSpec::product($products[2], 'P')],
            [TargetSpec::category($categories[0], 'C', 'A4')],
            [TargetSpec::category($categories[1], 'C')],
            [TargetSpec::category($categories[0], 'C', null, $collection, 'Collection')],
            [TargetSpec::product($products[3], 'P'), TargetSpec::category($categories[0], 'C')],
        ];
        $conditions = array_map(
            fn (int $index): ConditionSpec => new ConditionSpec($this->random->getInt(1, 5), $targets[$index]),
            $this->random->pickArrayKeys($targets, $this->random->getInt(1, 3)),
        );
        $action = match ($this->random->getInt(0, 2)) {
            0 => DiscountAction::fixedPrice(Money::cents($this->random->getInt(1, 3_000))),
            1 => DiscountAction::amountOff(Money::cents($this->random->getInt(1, 800))),
            default => DiscountAction::percentOff($this->oneOf([1, 333, 1_500, 3_333, 5_000, 10_000])),
        };

        return DiscountRule::create(TestWorkspace::get(), $this->oneOf(['A', 'B', 'C']), $conditions, $action);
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
