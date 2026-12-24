<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork\Save;

use App\Planning\Application\CommissionWork\CommissionRescheduling;
use App\Planning\Application\CommissionWork\CommissionWorkInput;
use App\Planning\Application\CommissionWork\PlannedCommission;
use App\Planning\Domain\CommissionPlanRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class SaveCommissionWorkHandler
{
    public function __construct(
        private PlannedCommission $commissions,
        private CommissionRescheduling $rescheduling,
        private CommissionPlanRepository $plans,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(CommissionWorkInput $input): void
    {
        $planned = $this->commissions->planned($input);
        $this->rescheduling->replacing($planned->commissionId(), $planned)->apply();
        $current = $this->commissions->find(Ulid::fromString($input->commissionId));
        if (null === $current) {
            $this->plans->add($planned);
        } else {
            $current->plan($input->days, $input->margin, $input->startDay, $input->deliveryDay);
        }
        $this->transaction->saveChanges();
    }
}
