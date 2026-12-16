<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Shared;

use App\Domain\Shared\CostAllocation;
use App\Domain\Shared\Money;
use App\Tests\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CostAllocationTest extends TestCase
{
    public function testEqualSharesSpreadTheLeftoverCentsOnTheFirstParts(): void
    {
        self::assertSame([100, 100, 100, 100, 100], self::cents(CostAllocation::equally(Money::cents(500), 5)));
        self::assertSame([34, 33, 33], self::cents(CostAllocation::equally(Money::cents(100), 3)));
    }

    public function testProportionalSharesFollowTheWeightsAndAddUpExactly(): void
    {
        $shares = CostAllocation::proportionally(Money::cents(1_000), [Money::cents(3_000), Money::cents(1_000)]);

        self::assertSame([750, 250], self::cents($shares));
    }

    public function testProportionalSharesGiveTheLeftoverToTheLargestRemainders(): void
    {
        $shares = CostAllocation::proportionally(Money::cents(100), [Money::cents(1), Money::cents(1), Money::cents(1)]);

        self::assertSame(100, array_sum(self::cents($shares)));
    }

    public function testWeightlessLinesShareEqually(): void
    {
        self::assertSame([50, 50], self::cents(CostAllocation::proportionally(Money::cents(100), [Money::zero(), Money::zero()])));
    }

    /**
     * @return iterable<string, array{int, list<int>, list<int>}>
     */
    public static function proportionalCases(): iterable
    {
        foreach (self::fixture('proportionally') as $index => $case) {
            yield (string) $index => [Json::int($case, 'amount'), self::ints($case, 'weights'), self::ints($case, 'expected')];
        }
    }

    /**
     * @param list<int> $weights
     * @param list<int> $expected
     */
    #[DataProvider('proportionalCases')]
    public function testProportionalSharesMatchTheSharedFixture(int $amount, array $weights, array $expected): void
    {
        $shares = CostAllocation::proportionally(Money::cents($amount), array_map(Money::cents(...), $weights));

        self::assertSame($expected, self::cents($shares));
    }

    /**
     * @return iterable<string, array{int, int, list<int>}>
     */
    public static function equalCases(): iterable
    {
        foreach (self::fixture('equally') as $index => $case) {
            yield (string) $index => [Json::int($case, 'amount'), Json::int($case, 'parts'), self::ints($case, 'expected')];
        }
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('equalCases')]
    public function testEqualSharesMatchTheSharedFixture(int $amount, int $parts, array $expected): void
    {
        self::assertSame($expected, self::cents(CostAllocation::equally(Money::cents($amount), $parts)));
    }

    /**
     * @return iterable<string, array{list<int|null>, int|null, int|null, list<int>}>
     */
    public static function landedCases(): iterable
    {
        foreach (self::fixture('landedCosts') as $index => $case) {
            $prices = array_values(array_map(static fn (mixed $price): ?int => \is_int($price) ? $price : null, Json::array($case, 'prices')));
            $discount = Json::at($case, 'discount');
            $fees = Json::at($case, 'deliveryFees');
            yield (string) $index => [$prices, \is_int($discount) ? $discount : null, \is_int($fees) ? $fees : null, self::ints($case, 'expected')];
        }
    }

    /**
     * @param list<int|null> $prices
     * @param list<int>      $expected
     */
    #[DataProvider('landedCases')]
    public function testLandedCostsMatchTheSharedFixture(array $prices, ?int $discount, ?int $deliveryFees, array $expected): void
    {
        $amounts = array_map(static fn (?int $price): Money => Money::cents($price ?? 0), $prices);
        $discounts = CostAllocation::proportionally(Money::cents($discount ?? 0), $amounts);
        $fees = CostAllocation::equally(Money::cents($deliveryFees ?? 0), \count($amounts));

        $landed = [];
        foreach ($amounts as $index => $amount) {
            $landed[] = $amount->amount() - $discounts[$index]->amount() + $fees[$index]->amount();
        }

        self::assertSame($expected, $landed);
    }

    /**
     * @return list<array<mixed>>
     */
    private static function fixture(string $name): array
    {
        $json = file_get_contents(__DIR__.'/../../../Fixtures/cost-allocation.json');
        self::assertIsString($json);

        return array_values(array_map(
            static fn (mixed $case): array => \is_array($case) ? $case : [],
            Json::array(Json::decode($json), $name),
        ));
    }

    /**
     * @param array<mixed> $case
     *
     * @return list<int>
     */
    private static function ints(array $case, string $key): array
    {
        return array_values(array_map(static fn (mixed $value): int => \is_int($value) ? $value : 0, Json::array($case, $key)));
    }

    /**
     * @param list<Money> $shares
     *
     * @return list<int>
     */
    private static function cents(array $shares): array
    {
        return array_map(static fn (Money $share): int => $share->amount(), $shares);
    }
}
