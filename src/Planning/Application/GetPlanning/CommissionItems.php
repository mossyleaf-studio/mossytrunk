<?php

declare(strict_types=1);

namespace App\Planning\Application\GetPlanning;

use App\Planning\Application\CommissionNames;
use App\Planning\Application\PlanningDay;
use App\Planning\Domain\AgendaCommission;
use App\Planning\Domain\CommissionPlan;
use App\Planning\Domain\CommissionPlanRepository;
use App\Planning\Domain\CommissionSchedule;
use App\Shared\Domain\BusinessTime;

final readonly class CommissionItems
{
    public function __construct(
        private CommissionPlanRepository $plans,
        private CommissionNames $names,
    ) {
    }

    public function on(PlanningDay $day): Commissions
    {
        $plans = $this->plans->all();
        $schedule = CommissionSchedule::of($plans, $day->restDay);
        $names = $this->names->of(array_map(static fn (CommissionPlan $plan) => $plan->commissionId(), $plans));
        usort($plans, static fn (CommissionPlan $a, CommissionPlan $b): int => BusinessTime::day($schedule->startOf($a)) <=> BusinessTime::day($schedule->startOf($b)));
        $items = [];
        $agenda = [];
        foreach ($plans as $plan) {
            $id = (string) $plan->commissionId();
            $entry = AgendaCommission::on($plan, $schedule, $day->today);
            $agenda[] = $entry;
            $items[$id] = ['kind' => 'commission', 'id' => $id] + $names[$id] + [
                'plannedDays' => $plan->plannedDays(),
                'start' => BusinessTime::day($entry->start()),
                'end' => BusinessTime::day($entry->end()),
                'deliveryDay' => $plan->deliveryDay()?->format('Y-m-d'),
                'afterDelivery' => $schedule->endsAfterDelivery($plan),
                'done' => $plan->isDone(),
                'state' => $entry->state()->value,
            ];
        }

        return new Commissions($items, $agenda);
    }
}
