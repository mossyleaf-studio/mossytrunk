<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use Symfony\Component\Uid\Ulid;

interface CommissionPlanRepository
{
    public function add(CommissionPlan $plan): void;

    public function remove(CommissionPlan $plan): void;

    public function ofCommission(Ulid $commissionId): ?CommissionPlan;

    /**
     * @return list<CommissionPlan>
     */
    public function all(): array;
}
