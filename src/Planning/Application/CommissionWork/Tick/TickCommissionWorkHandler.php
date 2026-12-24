<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork\Tick;

use App\Planning\Application\CommissionWork\CommissionRescheduling;
use App\Planning\Application\CommissionWork\PlannedCommission;
use App\Planning\Application\PlanningCalendar;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class TickCommissionWorkHandler
{
    public function __construct(
        private PlannedCommission $commissions,
        private CommissionRescheduling $rescheduling,
        private PlanningCalendar $calendar,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $commissionId, bool $done): void
    {
        $plan = $this->commissions->get(Ulid::fromString($commissionId));
        if ($done === $plan->isDone()) {
            return;
        }
        $day = $this->calendar->today();
        $worked = $day->commissions->daysOf($plan);
        $ticked = clone $plan;
        $done ? $ticked->finish($worked, $day->today) : $ticked->reopen();
        $this->rescheduling->replacing($plan->commissionId(), $ticked)->apply();
        $done ? $plan->finish($worked, $day->today) : $plan->reopen();
        $this->transaction->saveChanges();
    }
}
