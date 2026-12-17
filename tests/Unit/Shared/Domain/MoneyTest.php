<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Exception\InvalidDecimalAmount;
use App\Shared\Domain\Money;
use App\Tests\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testArithmetic(): void
    {
        $money = Money::cents(1_250)->add(Money::cents(250))->subtract(Money::cents(500))->multiply(3);

        self::assertSame(3_000, $money->amount());
    }

    public function testSumOfAmounts(): void
    {
        self::assertSame(600, Money::sum([Money::cents(100), Money::cents(200), Money::cents(300)])->amount());
        self::assertTrue(Money::sum([])->isZero());
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function percentages(): iterable
    {
        yield '12.8 % of 100 €' => [10_000, 1_280, 1_280];
        yield 'exact result' => [1_250, 1_280, 160];
        yield 'the whole amount' => [10_000, 10_000, 10_000];
        yield 'rounds 0.5 cent up' => [125, 1_000, 13];
        yield 'rounds to nearest cent' => [1_234, 1_280, 158];
        yield 'negative amounts round away from zero' => [-125, 1_000, -13];
    }

    #[DataProvider('percentages')]
    public function testPercentageInBasisPoints(int $cents, int $basisPoints, int $expected): void
    {
        self::assertSame($expected, Money::cents($cents)->percentage($basisPoints)->amount());
    }

    /**
     * @return iterable<string, array{string|int|float, int}>
     */
    public static function decimals(): iterable
    {
        yield 'whole euros' => ['19', 1_900];
        yield 'two decimals' => ['19.99', 1_999];
        yield 'one decimal' => ['0.5', 50];
        yield 'float 0.29' => [0.29, 29];
        yield 'float 19.99' => [19.99, 1_999];
        yield 'integer' => [4, 400];
        yield 'half cent rounds up where a float loses it' => ['1.005', 101];
        yield 'float half cent' => [1.005, 101];
        yield 'another half cent' => ['2.675', 268];
        yield 'below half a cent' => ['1.0049', 100];
        yield 'negative rounds away from zero' => ['-1.005', -101];
        yield 'leading dot' => ['.5', 50];
        yield 'trailing dot' => ['5.', 500];
        yield 'negative leading dot' => ['-.5', -50];
        yield 'surrounding spaces' => [' 12.50 ', 1_250];
        yield 'float just under half a cent at the eighth decimal' => [0.00499999, 0];
        yield 'float just under half a cent at the ninth decimal' => [0.00499999949, 1];
    }

    #[DataProvider('decimals')]
    public function testFromDecimalParsesWithoutAFloat(string|int|float $amount, int $expected): void
    {
        self::assertSame($expected, Money::fromDecimal($amount)->amount());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notDecimals(): iterable
    {
        yield 'words' => ['12 euros'];
        yield 'empty' => [''];
        yield 'spaces' => [' '];
        yield 'minus alone' => ['-'];
        yield 'dot alone' => ['.'];
        yield 'minus dot' => ['-.'];
    }

    #[DataProvider('notDecimals')]
    public function testFromDecimalRefusesWhatIsNotADecimal(string $amount): void
    {
        $this->expectException(InvalidDecimalAmount::class);

        Money::fromDecimal($amount);
    }

    public function testComparisons(): void
    {
        self::assertTrue(Money::cents(-1)->isNegative());
        self::assertTrue(Money::cents(1)->isPositive());
        self::assertTrue(Money::zero()->isZero());
        self::assertTrue(Money::cents(2)->greaterThan(Money::cents(1)));
        self::assertTrue(Money::cents(1)->lessThan(Money::cents(2)));
        self::assertTrue(Money::cents(5)->equals(Money::cents(5)));
        self::assertFalse(Money::cents(5)->lessThan(Money::cents(5)));
        self::assertFalse(Money::cents(5)->greaterThan(Money::cents(5)));
    }

    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function prorateCases(): iterable
    {
        $json = file_get_contents(__DIR__.'/../../../Fixtures/money-rounding.json');
        self::assertIsString($json);

        foreach (Json::array(Json::decode($json), 'prorate') as $index => $case) {
            yield (string) $index => [Json::int($case, 'cents'), Json::int($case, 'part'), Json::int($case, 'whole'), Json::int($case, 'expected')];
        }
    }

    #[DataProvider('prorateCases')]
    public function testProrateMatchesTheSharedFixture(int $cents, int $part, int $whole, int $expected): void
    {
        self::assertSame($expected, Money::cents($cents)->prorate($part, $whole)->amount());
    }
}
