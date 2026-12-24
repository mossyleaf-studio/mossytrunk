<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\ReleaseSchedule;
use App\Planning\Domain\ScheduledStep;
use App\Planning\Domain\TakenDays;
use App\Shared\Domain\BusinessTime;
use PHPUnit\Framework\TestCase;

final class HinderedScheduleTest extends TestCase
{
    public function testWorkStepsSkipTheDaysOfACommissionWhileWaitingStepsGoThrough(): void
    {
        $schedule = $this->schedule([
            new PlannedStep('Dessin', 2),
            new PlannedStep('Impression', 2, waiting: true),
            new PlannedStep('Photos', 1),
        ], new TakenDays(['2026-07-08' => 2, '2026-07-06' => 2, '2026-07-04' => 2]));

        self::assertSame([['2026-07-02', '2026-07-03'], ['2026-07-05', '2026-07-06'], ['2026-07-07', '2026-07-07']], self::dates($schedule));
    }

    public function testADayHalfTakenKeepsItsOtherHalf(): void
    {
        $schedule = $this->schedule([new PlannedStep('Dessin', 1)], new TakenDays(['2026-07-08' => 1]));

        self::assertSame([['2026-07-07', '2026-07-08']], self::dates($schedule));
    }

    public function testAFinishedStepKeepsItsDaysAndTheEarlierStepsEndBeforeThem(): void
    {
        $steps = [new PlannedStep('Croquis', 1), new PlannedStep('Dessin', 1, done: true, pinnedStart: '2026-07-02', pinnedEnd: '2026-07-02'), new PlannedStep('Photos', 1)];

        self::assertSame([['2026-07-01', '2026-07-01'], ['2026-07-02', '2026-07-02'], ['2026-07-08', '2026-07-08']], self::dates($this->schedule($steps, new TakenDays())));
    }

    public function testDaysKeptAfterTheDayTheStepsEndOnAreDropped(): void
    {
        $steps = [new PlannedStep('Dessin', 1, done: true, pinnedStart: '2026-07-20', pinnedEnd: '2026-07-20'), new PlannedStep('Photos', 1)];

        self::assertSame([['2026-07-07', '2026-07-07'], ['2026-07-08', '2026-07-08']], self::dates($this->schedule($steps, new TakenDays())));
    }

    public function testDaysKeptUpToTheDayTheStepsEndOnAreKept(): void
    {
        $steps = [new PlannedStep('Photos', 1, done: true, pinnedStart: '2026-07-07', pinnedEnd: '2026-07-08')];

        self::assertSame([['2026-07-07', '2026-07-08']], self::dates($this->schedule($steps, new TakenDays())));
    }

    public function testAStepGivenALatestEndDoesNotEndAfterIt(): void
    {
        $steps = [new PlannedStep('Croquis', 2, pinnedEnd: '2026-07-04'), new PlannedStep('Photos', 1)];

        self::assertSame([['2026-07-03', '2026-07-04'], ['2026-07-08', '2026-07-08']], self::dates($this->schedule($steps, new TakenDays())));
        self::assertSame([['2026-07-06', '2026-07-07'], ['2026-07-08', '2026-07-08']], self::dates($this->schedule([new PlannedStep('Croquis', 2, pinnedEnd: '2026-07-20'), new PlannedStep('Photos', 1)], new TakenDays())));
    }

    public function testAReleaseNoLongerFitsWhenCommissionsPushItsFirstStepBeforeToday(): void
    {
        $steps = [new PlannedStep('Fait', 1, done: true), new PlannedStep('Photos', 2)];
        $free = $this->schedule($steps, new TakenDays());
        $hindered = $this->schedule($steps, new TakenDays(['2026-07-08' => 2]));

        self::assertTrue(ReleaseSchedule::noLongerFits($hindered, $free, BusinessTime::at('2026-07-07')));
        self::assertFalse(ReleaseSchedule::noLongerFits($hindered, $free, BusinessTime::at('2026-07-06')));
        self::assertFalse(ReleaseSchedule::noLongerFits($free, $free, BusinessTime::at('2026-07-08')));
        self::assertFalse(ReleaseSchedule::noLongerFits([], [], BusinessTime::at('2026-07-08')));
    }

    /**
     * @param list<PlannedStep> $steps
     *
     * @return list<ScheduledStep>
     */
    private function schedule(array $steps, TakenDays $taken): array
    {
        return ReleaseSchedule::endingOn(BusinessTime::at('2026-07-08'), $steps, 1, null, $taken);
    }

    /**
     * @param list<ScheduledStep> $schedule
     *
     * @return list<array{string, string}>
     */
    private static function dates(array $schedule): array
    {
        return array_map(static fn (ScheduledStep $step): array => [$step->start->format('Y-m-d'), $step->end->format('Y-m-d')], $schedule);
    }
}
