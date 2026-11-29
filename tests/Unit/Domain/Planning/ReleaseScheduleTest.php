<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Planning;

use App\Domain\Planning\ReleaseSchedule;
use App\Domain\Planning\ScheduledStep;
use App\Domain\Planning\StepState;
use App\Domain\Shared\BusinessTime;
use PHPUnit\Framework\TestCase;

final class ReleaseScheduleTest extends TestCase
{
    public function testTheStepsChainBackwardEndingOnTheGivenDay(): void
    {
        $schedule = ReleaseSchedule::endingOn(BusinessTime::at('2026-07-08 15:30'), [
            ['label' => 'Dessin', 'days' => 3, 'perDesign' => false, 'waiting' => false, 'done' => false],
            ['label' => 'Impression', 'days' => 2, 'perDesign' => false, 'waiting' => false, 'done' => true],
            ['label' => 'Emballage', 'days' => 1, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], 1, null);

        self::assertSame([
            ['Dessin', 3, false, '2026-07-03', '2026-07-05'],
            ['Impression', 2, true, '2026-07-06', '2026-07-07'],
            ['Emballage', 1, false, '2026-07-08', '2026-07-08'],
        ], self::summary($schedule));
    }

    public function testOneDayStepsTakeOneDayEach(): void
    {
        $schedule = ReleaseSchedule::endingOn(BusinessTime::at('2026-07-08'), [
            ['label' => 'Relecture', 'days' => 1, 'perDesign' => false, 'waiting' => false, 'done' => false],
            ['label' => 'Envoi', 'days' => 1, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], 1, null);

        self::assertSame([
            ['Relecture', 1, false, '2026-07-07', '2026-07-07'],
            ['Envoi', 1, false, '2026-07-08', '2026-07-08'],
        ], self::summary($schedule));
    }

    public function testHalfDayStepsShareADay(): void
    {
        $schedule = ReleaseSchedule::endingOn(BusinessTime::at('2026-07-08'), [
            ['label' => 'Dessin', 'days' => 1, 'perDesign' => false, 'waiting' => false, 'done' => false],
            ['label' => 'Croquis', 'days' => 1.5, 'perDesign' => false, 'waiting' => false, 'done' => false],
            ['label' => 'Relecture', 'days' => 0.5, 'perDesign' => false, 'waiting' => false, 'done' => false],
            ['label' => 'Envoi', 'days' => 0.5, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], 1, null);

        self::assertSame([
            ['Dessin', 1, '2026-07-05', '2026-07-06'],
            ['Croquis', 1.5, '2026-07-06', '2026-07-07'],
            ['Relecture', 0.5, '2026-07-08', '2026-07-08'],
            ['Envoi', 0.5, '2026-07-08', '2026-07-08'],
        ], self::durations($schedule));
    }

    public function testAPerDesignStepLastsItsDaysForEachDesign(): void
    {
        $schedule = ReleaseSchedule::endingOn(BusinessTime::at('2026-07-08'), [
            ['label' => 'Croquis', 'days' => 0.5, 'perDesign' => true, 'waiting' => false, 'done' => false],
            ['label' => 'Impression', 'days' => 2, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], 5, null);

        self::assertSame([
            ['Croquis', 2.5, '2026-07-04', '2026-07-06'],
            ['Impression', 2, '2026-07-07', '2026-07-08'],
        ], self::durations($schedule));
        self::assertSame([0.5, true], [$schedule[0]->days, $schedule[0]->perDesign]);
    }

    public function testAPerDesignStepWithoutDesignsCountsOneDesign(): void
    {
        $schedule = ReleaseSchedule::endingOn(BusinessTime::at('2026-07-08'), [
            ['label' => 'Croquis', 'days' => 2, 'perDesign' => true, 'waiting' => false, 'done' => false],
        ], 0, null);

        self::assertSame([['Croquis', 2, '2026-07-07', '2026-07-08']], self::durations($schedule));
    }

    public function testAWaitingStepKeepsItsPlaceInTheChainAndIsWaitingOnceStarted(): void
    {
        [$order, $photos] = ReleaseSchedule::endingOn(BusinessTime::at('2026-07-08'), [
            ['label' => 'Impression', 'days' => 3, 'perDesign' => false, 'waiting' => true, 'done' => false],
            ['label' => 'Photos', 'days' => 1, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], 1, null);

        self::assertSame([['Impression', 3, '2026-07-05', '2026-07-07'], ['Photos', 1, '2026-07-08', '2026-07-08']], self::durations([$order, $photos]));
        self::assertTrue($order->waiting);
        self::assertSame(StepState::Upcoming, $order->stateOn(BusinessTime::at('2026-07-04')));
        self::assertSame(StepState::Waiting, $order->stateOn(BusinessTime::at('2026-07-05')));
        self::assertSame(StepState::Waiting, $order->stateOn(BusinessTime::at('2026-07-07 23:00')));
        self::assertSame(StepState::Late, $order->stateOn(BusinessTime::at('2026-07-08')));
        self::assertSame(StepState::Ongoing, $photos->stateOn(BusinessTime::at('2026-07-08')));
    }

    public function testWorkStepsSkipTheRestDayWhileWaitingStepsGoOn(): void
    {
        $schedule = ReleaseSchedule::endingOn(BusinessTime::at('2026-07-07'), [
            ['label' => 'Dessin', 'days' => 4, 'perDesign' => false, 'waiting' => false, 'done' => false],
            ['label' => 'Impression', 'days' => 4, 'perDesign' => false, 'waiting' => true, 'done' => false],
            ['label' => 'Photos', 'days' => 1, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], 1, 1);

        self::assertSame([
            ['Dessin', 4, '2026-06-28', '2026-07-02'],
            ['Impression', 4, '2026-07-03', '2026-07-06'],
            ['Photos', 1, '2026-07-07', '2026-07-07'],
        ], self::durations($schedule));
    }

    public function testAWorkStepEndingOnTheRestDayEndsTheDayBefore(): void
    {
        $schedule = ReleaseSchedule::endingOn(BusinessTime::at('2026-07-06'), [
            ['label' => 'Photos', 'days' => 0.5, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], 1, 1);

        self::assertSame([['Photos', 0.5, '2026-07-05', '2026-07-05']], self::durations($schedule));
    }

    public function testDaysStayParisMidnightsAcrossTheSpringClockChange(): void
    {
        $schedule = ReleaseSchedule::endingOn(BusinessTime::at('2026-03-30'), [
            ['label' => 'Dessin', 'days' => 5, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], 1, null);

        self::assertSame('2026-03-26 00:00 Europe/Paris', $schedule[0]->start->format('Y-m-d H:i e'));
        self::assertSame('2026-03-30 00:00 Europe/Paris', $schedule[0]->end->format('Y-m-d H:i e'));
    }

    public function testDaysStayParisMidnightsAcrossTheAutumnClockChange(): void
    {
        $schedule = ReleaseSchedule::endingOn(BusinessTime::at('2026-10-26'), [
            ['label' => 'Dessin', 'days' => 4, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], 1, null);

        self::assertSame('2026-10-23 00:00 Europe/Paris', $schedule[0]->start->format('Y-m-d H:i e'));
        self::assertSame('2026-10-26 00:00 Europe/Paris', $schedule[0]->end->format('Y-m-d H:i e'));
    }

    public function testAStepStateDependsOnToday(): void
    {
        [$step] = ReleaseSchedule::endingOn(BusinessTime::at('2026-07-08'), [
            ['label' => 'Impression', 'days' => 3, 'perDesign' => false, 'waiting' => false, 'done' => false],
        ], 1, null);

        self::assertSame(StepState::Upcoming, $step->stateOn(BusinessTime::at('2026-07-05 23:00')));
        self::assertSame(StepState::Ongoing, $step->stateOn(BusinessTime::at('2026-07-06 08:00')));
        self::assertSame(StepState::Ongoing, $step->stateOn(BusinessTime::at('2026-07-08 23:59')));
        self::assertSame(StepState::Late, $step->stateOn(BusinessTime::at('2026-07-09 00:00')));
    }

    public function testADoneStepIsDoneWhateverTheDay(): void
    {
        [$step] = ReleaseSchedule::endingOn(BusinessTime::at('2026-07-08'), [
            ['label' => 'Impression', 'days' => 3, 'perDesign' => false, 'waiting' => false, 'done' => true],
        ], 1, null);

        self::assertSame(StepState::Done, $step->stateOn(BusinessTime::at('2026-07-01')));
        self::assertSame(StepState::Done, $step->stateOn(BusinessTime::at('2026-07-20')));
    }

    public function testAReleaseWithoutStepsHasNoSchedule(): void
    {
        self::assertSame([], ReleaseSchedule::endingOn(BusinessTime::at('2026-07-08'), [], 1, null));
    }

    /**
     * @param list<ScheduledStep> $schedule
     *
     * @return list<array{string, int|float, string, string}>
     */
    private static function durations(array $schedule): array
    {
        return array_map(static fn (ScheduledStep $step): array => [$step->label, $step->duration, $step->start->format('Y-m-d'), $step->end->format('Y-m-d')], $schedule);
    }

    /**
     * @param list<ScheduledStep> $schedule
     *
     * @return list<array{string, int|float, bool, string, string}>
     */
    private static function summary(array $schedule): array
    {
        return array_map(static fn (ScheduledStep $step): array => [$step->label, $step->days, $step->done, $step->start->format('Y-m-d'), $step->end->format('Y-m-d')], $schedule);
    }
}
