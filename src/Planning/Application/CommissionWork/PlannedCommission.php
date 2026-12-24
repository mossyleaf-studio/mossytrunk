<?php

declare(strict_types=1);

namespace App\Planning\Application\CommissionWork;

use App\Planning\Application\CommissionNames;
use App\Planning\Domain\CommissionPlan;
use App\Planning\Domain\CommissionPlanRepository;
use App\Planning\Domain\Exception\CommissionNotPlanned;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\Exception\NotFound;
use Symfony\Component\Uid\Ulid;

final readonly class PlannedCommission
{
    public function __construct(
        private CommissionNames $names,
        private CommissionPlanRepository $plans,
        private WorkspaceContext $workspace,
    ) {
    }

    public function find(Ulid $commissionId): ?CommissionPlan
    {
        if ([] === $this->names->of([$commissionId])) {
            throw new NotFound('commission', (string) $commissionId);
        }

        return $this->plans->ofCommission($commissionId);
    }

    public function get(Ulid $commissionId): CommissionPlan
    {
        return $this->find($commissionId) ?? throw new CommissionNotPlanned();
    }

    public function planned(CommissionWorkInput $input): CommissionPlan
    {
        $commissionId = Ulid::fromString($input->commissionId);
        $current = $this->find($commissionId);
        if (null === $current) {
            return CommissionPlan::of($this->workspace->current(), $commissionId, $input->days, $input->margin, $input->startDay, $input->deliveryDay);
        }

        $planned = clone $current;
        $planned->plan($input->days, $input->margin, $input->startDay, $input->deliveryDay);

        return $planned;
    }
}
