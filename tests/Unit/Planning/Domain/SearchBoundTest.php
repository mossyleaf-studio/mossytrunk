<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Planning\Domain\CommissionPlan;
use App\Planning\Domain\CommissionSchedule;
use App\Planning\Domain\Exception\SearchOutOfBounds;
use App\Planning\Domain\HalfDayWalk;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\Release;
use App\Planning\Domain\ReleaseSchedule;
use App\Planning\Domain\ReleaseShift;
use App\Planning\Domain\SearchBound;
use App\Planning\Domain\TakenDays;
use App\Shared\Domain\BusinessTime;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class SearchBoundTest extends TestCase
{
    public function testAWalkGoesUpToItsBoundAndNoFurther(): void
    {
        $walk = HalfDayWalk::forwardFrom(BusinessTime::at('2026-07-01'), null, new TakenDays());
        $walk->take(SearchBound::HALF_DAYS, false);

        $this->expectException(SearchOutOfBounds::class);
        $walk->take(1, false);
    }

    public function testCommissionsStopLookingForAFreeDayPastTheBound(): void
    {
        $plans = array_map(static fn (): CommissionPlan => CommissionPlan::of(TestWorkspace::get(), new Ulid(), 365, 500, BusinessTime::at('2026-07-01'), null), range(1, 15));

        $this->expectException(SearchOutOfBounds::class);
        CommissionSchedule::of($plans, 1);
    }

    public function testCommissionsStillFindTheLastDayOfTheBound(): void
    {
        $plans = array_map(static fn (): CommissionPlan => CommissionPlan::of(TestWorkspace::get(), new Ulid(), 365, 500, BusinessTime::at('2026-07-01'), null), range(1, 16));
        $plans[] = CommissionPlan::of(TestWorkspace::get(), new Ulid(), 297, 400, BusinessTime::at('2026-07-01'), null);

        $schedule = CommissionSchedule::of($plans, null);

        $last = $schedule->endOf($schedule->plans()[16]);
        self::assertSame(BusinessTime::at('2026-07-01')->modify(\sprintf('+%d days', SearchBound::DAYS - 1))->format('Y-m-d'), $last->format('Y-m-d'));
    }

    public function testTheSearchForAReleaseDayReachesItsBound(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, [new PlannedStep('Dessin', 1)]);
        $from = BusinessTime::at('2026-07-09');
        $start = $from->modify(\sprintf('+%d days', SearchBound::RELEASE_DAYS - 1))->format('Y-m-d');

        $day = ReleaseShift::dayKeeping($release, ['Dessin' => $start], 1, null, new TakenDays());

        self::assertSame($from->modify(\sprintf('+%d days', SearchBound::RELEASE_DAYS))->format('Y-m-d'), $day->format('Y-m-d'));
    }

    public function testTheSearchForAReleaseDayStopsPastItsBound(): void
    {
        $release = Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-09'), null, [new PlannedStep('Dessin', 1)]);

        $this->expectException(SearchOutOfBounds::class);
        ReleaseShift::dayKeeping($release, ['Dessin' => '2040-01-01'], 1, null, new TakenDays());
    }

    public function testStepsNeverMakeAScheduleWalkPastTheBound(): void
    {
        $steps = [new PlannedStep('Dessin', 40_000), new PlannedStep('Vernis', 365, true), new PlannedStep('Envoi', 1)];
        $day = BusinessTime::at('2026-07-09');

        $backward = ReleaseSchedule::endingOn($day, $steps, 500, 1);
        $forward = ReleaseSchedule::startingOn($day, $steps, 500, 1);

        self::assertSame([0.5, 18_261.5, 1], array_column($backward, 'duration'));
        self::assertSame([18_262.5, 0.5, 0.5], array_column($forward, 'duration'));
    }
}
