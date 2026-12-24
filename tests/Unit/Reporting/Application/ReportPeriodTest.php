<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reporting\Application;

use App\Reporting\Application\ReportPeriod;
use App\Reporting\Application\SalesLedger;
use App\Shared\Domain\BusinessTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ReportPeriodTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, array{string, string}|null}>
     */
    public static function previousPeriods(): iterable
    {
        yield 'twelve months, the same days a year before' => ['2026-12-24', '12m', ['2025-01-01', '2025-12-24']];
        yield 'twelve months ending on a leap day' => ['2028-02-29', '12m', ['2026-03-01', '2027-02-28']];
        yield 'a past year' => ['2029-06-10', '2028', ['2027-01-01', '2027-12-31']];
        yield 'the current year, up to the same day' => ['2026-12-24', '2026', ['2025-01-01', '2025-12-24']];
        yield 'the current year on a leap day' => ['2028-02-29', '2028', ['2027-01-01', '2027-02-28']];
        yield 'since the start' => ['2026-12-24', 'all', null];
    }

    /**
     * @param array{string, string}|null $expected
     */
    #[DataProvider('previousPeriods')]
    public function testThePreviousPeriod(string $today, string $choice, ?array $expected): void
    {
        $period = new ReportPeriod(self::createStub(SalesLedger::class), new MockClock(BusinessTime::at("$today 12:00")));

        $previous = $period->previous($choice);

        self::assertSame($expected, null === $previous ? null : [$previous->start()->format('Y-m-d'), $previous->end()->format('Y-m-d')]);
    }
}
