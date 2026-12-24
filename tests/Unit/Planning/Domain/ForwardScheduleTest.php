<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\ReleaseSchedule;
use App\Planning\Domain\ScheduledStep;
use App\Planning\Domain\TakenDays;
use App\Shared\Domain\BusinessTime;
use PHPUnit\Framework\TestCase;

final class ForwardScheduleTest extends TestCase
{
    public function testTheStepsLeftFollowEachOtherFromTheFirstDayAtTheirFullLength(): void
    {
        $schedule = $this->schedule([
            new PlannedStep('Fait', 3, done: true),
            new PlannedStep('Croquis', 0.5, perDesign: true),
            new PlannedStep('Dessin', 0.5),
            new PlannedStep('Photos', 2),
        ], 3);

        self::assertSame([['Croquis', 1.5, '2026-07-01', '2026-07-02'], ['Dessin', 0.5, '2026-07-02', '2026-07-02'], ['Photos', 2, '2026-07-03', '2026-07-04']], array_map(static fn (ScheduledStep $step): array => [$step->label, $step->duration, $step->start->format('Y-m-d'), $step->end->format('Y-m-d')], $schedule));
    }

    public function testWorkSkipsTheRestDayAndTheCommissionsWhileAWaitingStepRunsThroughBoth(): void
    {
        $schedule = $this->schedule([
            new PlannedStep('Dessin', 2),
            new PlannedStep('Impression', 3, waiting: true),
            new PlannedStep('Photos', 1),
        ], 1, 4, new TakenDays(['2026-07-01' => 2, '2026-07-03' => 1, '2026-07-04' => 2, '2026-07-07' => 2]));

        self::assertSame([['2026-07-03', '2026-07-06'], ['2026-07-06', '2026-07-09'], ['2026-07-10', '2026-07-10']], array_map(static fn (ScheduledStep $step): array => [$step->start->format('Y-m-d'), $step->end->format('Y-m-d')], $schedule));
    }

    /**
     * @param list<PlannedStep> $steps
     *
     * @return list<ScheduledStep>
     */
    private function schedule(array $steps, int $designs, ?int $restDay = null, TakenDays $taken = new TakenDays()): array
    {
        return ReleaseSchedule::startingOn(BusinessTime::at('2026-07-01 15:00'), $steps, $designs, $restDay, $taken);
    }
}
