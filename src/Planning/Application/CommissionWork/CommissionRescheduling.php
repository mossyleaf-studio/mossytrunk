<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork;

use App\Planning\Application\PlanningCalendar;
use App\Planning\Application\PlanningDay;
use App\Planning\Application\ReleaseView;
use App\Planning\Application\ReleaseViews;
use App\Planning\Domain\CommissionPlan;
use App\Planning\Domain\CommissionPlanRepository;
use App\Planning\Domain\CommissionSchedule;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\Release;
use App\Planning\Domain\ReleaseRepository;
use App\Planning\Domain\ReleaseShift;
use App\Planning\Domain\TakenDays;
use Symfony\Component\Uid\Ulid;

final readonly class CommissionRescheduling
{
    public function __construct(
        private CommissionPlanRepository $plans,
        private ReleaseRepository $releases,
        private ReleaseViews $views,
        private PlanningCalendar $calendar,
    ) {
    }

    /**
     * What the releases become once the commission's work is $after (null: taken off the planning). Changes nothing.
     */
    public function replacing(Ulid $commissionId, ?CommissionPlan $after): CommissionImpact
    {
        $day = $this->calendar->today();
        $plans = array_values(array_filter($this->plans->all(), static fn (CommissionPlan $plan): bool => !$plan->commissionId()->equals($commissionId)));
        if (null !== $after) {
            $plans[] = $after;
        }
        $schedule = CommissionSchedule::of($plans, $day->restDay);
        $releases = $this->releases->all();
        $before = $this->views->of($releases, $day);
        $changedFrom = $day->taken->firstDifference($schedule->taken());
        $changes = array_map(
            fn (Release $release, ReleaseView $view): ReleaseChange => $this->change($release, $view, $day, $schedule->taken(), $changedFrom),
            $releases,
            $before,
        );
        $changed = array_map(static function (ReleaseChange $change): Release {
            $copy = clone $change->release;
            $change->applyTo($copy);

            return $copy;
        }, $changes);

        return new CommissionImpact($changes, $this->views->of($changed, $day->taking($schedule->taken())), $schedule);
    }

    private function change(Release $release, ReleaseView $view, PlanningDay $day, TakenDays $taken, ?string $changedFrom): ReleaseChange
    {
        $dates = [];
        $starts = [];
        foreach ($view->steps as $step) {
            $dates[$step['label']] = [$step['start'], $step['end']];
            if (!$step['done']) {
                $starts[$step['label']] = $step['start'];
            }
        }
        $steps = $this->uncapped($release->stepsKeeping($dates), $dates, $changedFrom);
        if ($view->past || null !== $release->eventId()) {
            return new ReleaseChange($release, $steps, null, $view->owner);
        }

        $copy = clone $release;
        $copy->hold($steps);
        $newDay = ReleaseShift::dayKeeping($copy, $starts, $view->designs(), $day->restDay, $taken);

        return $newDay->format('Y-m-d') === $view->day
            ? new ReleaseChange($release, $steps, null, $view->owner)
            : new ReleaseChange($release, $this->capped($steps, $dates, $changedFrom), $newDay, $view->owner);
    }

    /**
     * A commission reaching a step's days frees it from the latest end it was given.
     *
     * @param list<PlannedStep>                    $steps
     * @param array<string, array{string, string}> $dates
     *
     * @return list<PlannedStep>
     */
    private function uncapped(array $steps, array $dates, ?string $changedFrom): array
    {
        return array_map(static fn (PlannedStep $step): PlannedStep => !$step->done && null !== $changedFrom && $dates[$step->label][1] >= $changedFrom ? $step->held(null, null) : $step, $steps);
    }

    /**
     * The steps before the commission stay where they are when the release moves.
     *
     * @param list<PlannedStep>                    $steps
     * @param array<string, array{string, string}> $dates
     *
     * @return list<PlannedStep>
     */
    private function capped(array $steps, array $dates, ?string $changedFrom): array
    {
        return array_map(static fn (PlannedStep $step): PlannedStep => !$step->done && $dates[$step->label][1] < $changedFrom ? $step->held(null, $dates[$step->label][1]) : $step, $steps);
    }
}
