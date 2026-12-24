<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork\Remove;

use App\Planning\Application\CommissionWork\CommissionRescheduling;
use App\Planning\Application\CommissionWork\PlannedCommission;
use App\Planning\Domain\CommissionPlanRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class RemoveCommissionWorkHandler
{
    public function __construct(
        private PlannedCommission $commissions,
        private CommissionRescheduling $rescheduling,
        private CommissionPlanRepository $plans,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $commissionId): void
    {
        $plan = $this->commissions->get(Ulid::fromString($commissionId));
        $this->rescheduling->replacing($plan->commissionId(), null)->apply();
        $this->plans->remove($plan);
        $this->transaction->saveChanges();
    }
}
