<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reporting\Domain;

use App\Reporting\Domain\CommissionTotals;
use App\Reporting\Domain\EventAmounts;
use App\Reporting\Domain\MonthlyResults;
use App\Reporting\Domain\SalesTotals;
use App\Shared\Domain\ContributionRates;
use App\Shared\Domain\Money;
use App\Shared\Domain\YearlyContributionRates;
use PHPUnit\Framework\TestCase;

final class MonthlyResultsTest extends TestCase
{
    public function testSalesCountInTheirMonthAndExpensesInTheEventStartMonth(): void
    {
        $event = new EventAmounts(new \DateTimeImmutable('2026-04-30'), Money::cents(5_000), Money::zero(), Money::zero());
        $december = new EventAmounts(new \DateTimeImmutable('2025-12-31'), Money::zero(), Money::zero(), Money::zero());

        $results = MonthlyResults::of([
            '2026-04' => self::sales(1, 2_000, 400),
            '2026-05' => self::sales(1, 1_000, 200),
            '2025-12' => self::sales(1, 1_000, 200),
        ], [$event, $december], [], YearlyContributionRates::none());

        $april = $results->month(2026, 4);
        self::assertSame(1, $april->sales->orderCount);
        self::assertSame(2_000, $april->sales->turnover->amount());
        self::assertSame(5_000, $april->sales->expenses->amount());
        self::assertSame(256, $april->sales->urssaf->amount());
        self::assertSame(2_000 - 400 - 5_000 - 256, $april->result->amount());

        $may = $results->month(2026, 5);
        self::assertSame(1_000, $may->sales->turnover->amount());
        self::assertTrue($may->sales->expenses->isZero());

        self::assertTrue($results->month(2026, 6)->sales->turnover->isZero());
        self::assertSame(3_000, $results->year(2026)->sales->turnover->amount());
        self::assertSame(2, $results->year(2026)->sales->orderCount);
        self::assertSame(1_000, $results->year(2025)->sales->turnover->amount());
        self::assertSame([2026, 2025], $results->years());
    }

    public function testACommissionAddsItsAmountLessTheArtistAuthorContributionsToTheMonthItWasPaidIn(): void
    {
        $results = MonthlyResults::of(['2026-12' => self::sales(1, 1_000, 200)], [], ['2026-12' => new CommissionTotals(2, Money::cents(70_000)), '2025-03' => new CommissionTotals(1, Money::cents(10_000))], YearlyContributionRates::none());

        $december = $results->month(2026, 12)->toArray();
        self::assertSame(1_000, $december['turnover']);
        self::assertSame(128, $december['urssaf']);
        self::assertSame(2, $december['commissionCount']);
        self::assertSame(70_000, $december['commissions']);
        self::assertSame(8_519, $december['commissionContributions']);
        self::assertSame(1_000 - 200 - 128 + 70_000 - 8_519, $december['result']);
        self::assertSame($december, $results->year(2026)->toArray());
        self::assertSame(10_000 - 1_217, $results->year(2025)->toArray()['result']);
        self::assertSame([2026, 2025], $results->years());
    }

    public function testEachYearHasItsOwnContributionRates(): void
    {
        $rates = YearlyContributionRates::none()->with(2025, ContributionRates::of(1_000, 2_000))->with(2026, ContributionRates::of(3_000, 4_000));

        $results = MonthlyResults::of(['2025-12' => self::sales(1, 1_000, 0), '2026-01' => self::sales(1, 1_000, 0)], [], ['2025-12' => new CommissionTotals(1, Money::cents(1_000)), '2026-01' => new CommissionTotals(1, Money::cents(1_000)), '2026-02' => new CommissionTotals(2, Money::zero())], $rates);

        self::assertSame([100, 200], [$results->year(2025)->sales->urssaf->amount(), $results->year(2025)->commissionContributions->amount()]);
        self::assertSame(3, $results->year(2026)->commissions->count);
        self::assertSame([300, 400], [$results->year(2026)->sales->urssaf->amount(), $results->year(2026)->commissionContributions->amount()]);
    }

    private static function sales(int $orders, int $gross, int $cost): SalesTotals
    {
        return new SalesTotals($orders, Money::cents($gross), Money::zero(), Money::zero(), Money::cents($cost), Money::zero(), Money::zero());
    }
}
