<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\CostAllocation;
use App\Shared\Domain\Exception\AmountOutOfRange;
use App\Shared\Domain\Money;
use App\Tests\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CostAllocationTest extends TestCase
{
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

    public function testSharesWhoseArithmeticOverflowsAreRefused(): void
    {
        $this->expectException(AmountOutOfRange::class);

        CostAllocation::proportionally(Money::cents(4_294_967_294), [Money::cents(4_294_967_294)]);
    }

    public function testTheLargestSharesTheArithmeticHoldsAreAllocated(): void
    {
        self::assertSame([\PHP_INT_MAX], self::cents(CostAllocation::proportionally(Money::cents(\PHP_INT_MAX), [Money::cents(1)])));
    }

    /**
     * @return list<array<mixed>>
     */
    public static function fixture(string $name): array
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
    public static function ints(array $case, string $key): array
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
