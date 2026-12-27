<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reporting\Domain\Analysis;

use App\Reporting\Domain\Analysis\Exposure;
use App\Reporting\Domain\Analysis\OrderCalendar;
use App\Reporting\Domain\Analysis\SellingDay;
use App\Reporting\Domain\Analysis\SleepingStock;
use App\Reporting\Domain\ReportedLot;
use App\Reporting\Domain\ReportedProduct;
use App\Shared\Domain\Money;
use App\Tests\Support\Reported;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SleepingStockTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function yearsOfSales(): iterable
    {
        yield 'the units beyond a year of sales' => [100, 30, 3_500];
        yield 'all of it sells in a year' => [30, 30, 0];
        yield 'it sells more than it has' => [20, 30, 0];
        yield 'nothing left' => [0, 0, 0];
        yield 'negative stock' => [-3, 0, 0];
        yield 'nothing sold' => [100, 0, 5_000];
    }

    #[DataProvider('yearsOfSales')]
    public function testTheUnitsBeyondAYearOfSalesSleep(int $onHand, int $sold, int $cost): void
    {
        $product = Reported::product([Reported::stock($onHand, lots: $onHand > 0 ? [Reported::lot($onHand, 50 * $onHand)] : [])]);

        self::assertSame($cost, SleepingStock::costOf($product, self::year(0, 200, $sold))->amount());
    }

    public function testAnArticleThatArrivedDuringTheYearIsMeasuredOnItsPace(): void
    {
        self::assertSame(3_000, SleepingStock::costOf(self::hundredUnits(), self::year(50, 150, 30))->amount());
    }

    public function testSleepingUnitsAreRoundedDown(): void
    {
        $product = Reported::product([Reported::stock(10, lots: [Reported::lot(10, 100)])]);

        self::assertSame(60, SleepingStock::costOf($product, self::year(105, 150, 2))->amount());
    }

    public function testAnArticleTooEarlyToJudgeDoesNotSleep(): void
    {
        self::assertSame(0, SleepingStock::costOf(self::hundredUnits(), self::year(60, 149, 0))->amount());
        self::assertSame(0, SleepingStock::costOf(self::hundredUnits(), self::year(200, 160, 0))->amount());
    }

    public function testTheNewestLotsOfAllVariantsSleepAndALotSleepingInPartCountsItsLastUnits(): void
    {
        $product = Reported::product([
            Reported::stock(10, lots: [Reported::lot(4, 40, receivedAt: '2026-01-01'), Reported::lot(6, 1_000, 9, '2026-05-01')]),
            Reported::stock(5, lots: [Reported::lot(5, 1_000, receivedAt: '2026-03-01')]),
            Reported::stock(0, lots: [Reported::lot(3, 3_000, receivedAt: '2026-07-01')]),
            Reported::stock(7, offered: false, lots: [Reported::lot(7, 7_000, receivedAt: '2026-06-01')]),
        ]);

        self::assertSame(667 + 400, SleepingStock::costOf($product, self::year(0, 200, 7))->amount());
    }

    public function testLotsAreOrderedByDayThenId(): void
    {
        $older = new ReportedLot('b', new \DateTimeImmutable('2026-01-01'), 1, 1, Money::zero());
        $newer = new ReportedLot('a', new \DateTimeImmutable('2026-02-01'), 1, 1, Money::zero());
        $sameDay = new ReportedLot('c', new \DateTimeImmutable('2026-01-01'), 1, 1, Money::zero());

        self::assertSame([-1, 1, -1], [$older->compareTo($newer), $newer->compareTo($older), $older->compareTo($sameDay)]);
    }

    private static function hundredUnits(): ReportedProduct
    {
        return Reported::product([Reported::stock(100, lots: [Reported::lot(100, 5_000)])]);
    }

    private static function year(int $before, int $since, int $sold): Exposure
    {
        $calendar = OrderCalendar::of([new SellingDay('2026-01-10', $before, null), new SellingDay('2026-03-01', $since, null)]);

        return Exposure::of($calendar, '2026-03-01', $sold);
    }
}
