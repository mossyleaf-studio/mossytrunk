<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Planning\Application\PlanningDay;
use App\Planning\Application\ReleaseView;
use App\Planning\Domain\Agenda;
use App\Planning\Domain\AgendaCommission;
use App\Planning\Domain\CommissionPlan;
use App\Planning\Domain\CommissionSchedule;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\Release;
use App\Planning\Domain\ReleaseShift;
use App\Planning\Domain\StepState;
use App\Planning\Domain\TakenDays;
use App\Shared\Domain\BusinessTime;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class CommissionReleaseTest extends TestCase
{
    public function testTheReleaseMovesToTheFirstDayKeepingEveryStepLeft(): void
    {
        $release = $this->release([new PlannedStep('Dessin', 2)]);
        $taken = new TakenDays(['2026-07-08' => 2]);

        self::assertSame('2026-07-11', ReleaseShift::dayKeeping($release, ['Dessin' => '2026-07-08'], 1, null, $taken)->format('Y-m-d'));
        self::assertSame('2026-07-10', ReleaseShift::dayKeeping($release, [], 1, null, $taken)->format('Y-m-d'));
    }

    public function testAMovedReleaseSkipsTheRestDayAndAnUnmovedOneStaysOnIt(): void
    {
        $release = $this->release([new PlannedStep('Dessin', 2)]);
        $taken = new TakenDays(['2026-07-08' => 2]);

        self::assertSame('2026-07-12', ReleaseShift::dayKeeping($release, ['Dessin' => '2026-07-08'], 1, 6, $taken)->format('Y-m-d'));
        self::assertSame('2026-07-10', ReleaseShift::dayKeeping($release, [], 1, 5, $taken)->format('Y-m-d'));
    }

    public function testAStepBeforeAFinishedOneDoesNotHoldTheReleaseBack(): void
    {
        $release = $this->release([new PlannedStep('Croquis', 1), new PlannedStep('Dessin', 1, done: true, pinnedStart: '2026-07-07', pinnedEnd: '2026-07-07'), new PlannedStep('Photos', 1)]);
        $taken = new TakenDays(['2026-07-06' => 2, '2026-07-09' => 2]);

        self::assertSame('2026-07-11', ReleaseShift::dayKeeping($release, ['Croquis' => '2026-07-06', 'Photos' => '2026-07-09'], 1, null, $taken)->format('Y-m-d'));
    }

    public function testAHeldStepKeepsItsDaysThroughAReplanAndLosesThemOnceUntickedOrRescheduled(): void
    {
        $release = $this->release([new PlannedStep('Dessin', 1, done: true), new PlannedStep('Photos', 1)]);
        $release->hold($release->stepsKeeping(['Dessin' => ['2026-07-02', '2026-07-03'], 'Photos' => ['2026-07-04', '2026-07-04']]));
        $held = [new PlannedStep('Dessin', 1, done: true, pinnedStart: '2026-07-02', pinnedEnd: '2026-07-03'), new PlannedStep('Photos', 1)];
        self::assertEquals($held, $release->steps());

        $release->replan([new PlannedStep('Dessin', 2, done: true), new PlannedStep('Photos', 1)]);
        self::assertSame(['2026-07-02', '2026-07-03'], [$release->steps()[0]->pinnedStart, $release->steps()[0]->pinnedEnd]);

        $release->schedule(BusinessTime::at('2026-07-10'), null);
        self::assertSame('2026-07-02', $release->steps()[0]->pinnedStart);
        $release->schedule(BusinessTime::at('2026-07-11'), null);
        self::assertEquals([new PlannedStep('Dessin', 2, done: true), new PlannedStep('Photos', 1)], $release->steps());

        $release->hold($held);
        $release->tick('Dessin', true);
        self::assertSame(['2026-07-02', '2026-07-03'], [$release->steps()[0]->pinnedStart, $release->steps()[0]->pinnedEnd]);
        $release->tick('Dessin', false);
        self::assertSame([null, null], [$release->steps()[0]->pinnedStart, $release->steps()[0]->pinnedEnd]);
    }

    public function testALatestEndSurvivesAReplanAndTheStoredStep(): void
    {
        $release = $this->release([new PlannedStep('Photos', 1)]);
        $release->hold([new PlannedStep('Photos', 1, pinnedEnd: '2026-07-04')]);
        $release->replan([new PlannedStep('Photos', 2)]);
        $step = $release->steps()[0];

        self::assertSame([null, '2026-07-04'], [$step->pinnedStart, $step->pinnedEnd]);
        self::assertEquals($step, PlannedStep::fromStored($step->stored()));
        self::assertSame(['label', 'days', 'perDesign', 'waiting', 'done', 'pinnedEnd'], array_keys($step->stored()));
        self::assertSame(['label', 'days', 'perDesign', 'waiting', 'done'], array_keys((new PlannedStep('Photos', 1))->stored()));
    }

    public function testTheDaysTakenDifferFromTheFirstDayThatChanged(): void
    {
        $taken = new TakenDays(['2026-07-03' => 2, '2026-07-05' => 1]);

        self::assertNull($taken->firstDifference($taken));
        self::assertSame('2026-07-05', $taken->firstDifference(new TakenDays(['2026-07-03' => 2, '2026-07-05' => 2])));
        self::assertSame('2026-07-02', $taken->firstDifference(new TakenDays(['2026-07-03' => 2, '2026-07-02' => 2])));
        self::assertSame('2026-07-03', $taken->firstDifference(new TakenDays()));
    }

    public function testACommissionIsGroupedByTheStateOfItsWork(): void
    {
        $plan = CommissionPlan::of(TestWorkspace::get(), new Ulid(), 2, 0, BusinessTime::at('2026-07-08'), null);
        $schedule = CommissionSchedule::of([$plan], null);
        $on = static fn (string $today): StepState => AgendaCommission::on($plan, $schedule, BusinessTime::at($today))->state();

        self::assertSame([StepState::Upcoming, StepState::Ongoing, StepState::Ongoing, StepState::Late], [$on('2026-07-07'), $on('2026-07-08'), $on('2026-07-09'), $on('2026-07-10')]);
        $entry = AgendaCommission::on($plan, $schedule, BusinessTime::at('2026-07-10'));
        self::assertSame([$entry], Agenda::of([$entry], [], BusinessTime::at('2026-07-10'))->late);

        $plan->finish([], BusinessTime::at('2026-07-10'));
        self::assertSame(StepState::Done, $on('2026-07-10'));
    }

    public function testOnlyAnEventReleaseStillToComeIsMarkedAsNoLongerFitting(): void
    {
        $day = new PlanningDay(BusinessTime::at('2026-07-09'), 3, null, CommissionSchedule::of([], null), new TakenDays(['2026-07-09' => 2]));
        $view = ReleaseView::of($this->release([new PlannedStep('Dessin', 1)]), $day, 1, ['kind' => 'collection', 'id' => 'c', 'name' => 'Sous-bois'], null);

        self::assertSame(['2026-07-08', false], [$view->steps[0]['start'], $view->tight]);
    }

    /**
     * @param list<PlannedStep> $steps
     */
    private function release(array $steps): Release
    {
        return Release::ofCollection(TestWorkspace::get(), new Ulid(), BusinessTime::at('2026-07-10'), null, $steps);
    }
}
