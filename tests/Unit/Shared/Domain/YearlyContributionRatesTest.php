<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\ContributionRates;
use App\Shared\Domain\Exception\ContributionRateOutOfRange;
use App\Shared\Domain\Money;
use App\Shared\Domain\YearlyContributionRates;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class YearlyContributionRatesTest extends TestCase
{
    public function testWithoutAnyValueEveryYearHasTheStandardRates(): void
    {
        $rates = YearlyContributionRates::none()->of(2026);

        self::assertSame([1_280, 1_217], [$rates->sales, $rates->commissions]);
        self::assertSame(1_280, $rates->onSales(Money::cents(10_000))->amount());
        self::assertSame(8_519, $rates->onCommissions(Money::cents(70_000))->amount());
    }

    public function testAYearWithoutAValueTakesTheClosestEarlierOne(): void
    {
        $rates = YearlyContributionRates::none()
            ->with(2027, ContributionRates::of(1_300, 1_250))
            ->with(2025, ContributionRates::of(1_230, 1_200));

        self::assertSame([1_280, 1_230, 1_230, 1_300, 1_300], array_map(static fn (int $year): int => $rates->of($year)->sales, [2024, 2025, 2026, 2027, 2030]));
        self::assertSame(1_250, $rates->of(2027)->commissions);
        self::assertEqualsCanonicalizing([2025, 2027], $rates->years());
    }

    public function testChangingAYearLeavesTheOthers(): void
    {
        $before = YearlyContributionRates::none()->with(2025, ContributionRates::of(1_230, 1_200))->with(2026, ContributionRates::of(1_240, 1_210));

        $after = $before->with(2026, ContributionRates::of(1_290, 1_220));

        self::assertSame([1_230, 1_290], [$after->of(2025)->sales, $after->of(2026)->sales]);
        self::assertSame(1_240, $before->of(2026)->sales);
    }

    #[TestWith([-1, 1_217])]
    #[TestWith([10_001, 1_217])]
    #[TestWith([1_280, -1])]
    #[TestWith([1_280, 10_001])]
    public function testARateIsBetweenZeroAndAHundredPercent(int $sales, int $commissions): void
    {
        $this->expectException(ContributionRateOutOfRange::class);

        ContributionRates::of($sales, $commissions);
    }

    public function testZeroAndAHundredPercentAreAccepted(): void
    {
        $rates = ContributionRates::of(0, 10_000);

        self::assertSame([0, 500], [$rates->onSales(Money::cents(500))->amount(), $rates->onCommissions(Money::cents(500))->amount()]);
    }
}
