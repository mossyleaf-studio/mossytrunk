<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork\Show;

use App\Planning\Application\CommissionWork\PlannedCommission;
use App\Planning\Application\PlanningCalendar;
use App\Planning\Domain\CommissionEffort;
use App\Planning\Domain\CommissionPlan;
use App\Planning\Domain\CommissionPlanRepository;
use App\Planning\Domain\CommissionSchedule;
use App\Planning\Domain\PlanningSettingsRepository;
use App\Shared\Domain\BusinessTime;
use Symfony\Component\Uid\Ulid;

final readonly class ShowCommissionWorkHandler
{
    public function __construct(
        private PlannedCommission $commissions,
        private CommissionPlanRepository $plans,
        private PlanningSettingsRepository $settings,
        private PlanningCalendar $calendar,
    ) {
    }

    public function __invoke(string $commissionId): CommissionWorkView
    {
        $plan = $this->commissions->find(Ulid::fromString($commissionId));
        $day = $this->calendar->today();
        $start = BusinessTime::local($day->today);
        if ((int) $start->format('N') === $day->restDay) {
            $start = $start->modify('+1 day');
        }

        return new CommissionWorkView(
            null === $plan ? null : $this->item($plan, CommissionSchedule::of($this->plans->all(), $day->restDay)),
            $this->settings->current()?->commissionMargin() ?? CommissionEffort::DEFAULT_MARGIN,
            BusinessTime::day($start),
        );
    }

    /**
     * @return array{days: int|float, margin: int, plannedDays: int|float, startDay: string, deliveryDay: ?string, start: string, end: string, afterDelivery: bool, done: bool}
     */
    private function item(CommissionPlan $plan, CommissionSchedule $schedule): array
    {
        return [
            'days' => $plan->days(),
            'margin' => $plan->marginPercent(),
            'plannedDays' => $plan->plannedDays(),
            'startDay' => BusinessTime::day($plan->startDay()),
            'deliveryDay' => $plan->deliveryDay()?->format('Y-m-d'),
            'start' => BusinessTime::day($schedule->startOf($plan)),
            'end' => BusinessTime::day($schedule->endOf($plan)),
            'afterDelivery' => $schedule->endsAfterDelivery($plan),
            'done' => $plan->isDone(),
        ];
    }
}
