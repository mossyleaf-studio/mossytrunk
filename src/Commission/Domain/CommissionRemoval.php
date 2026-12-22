<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Commission\Domain\Exception\PaidCommissionNotDeletable;

final readonly class CommissionRemoval
{
    public function __construct(private CommissionRepository $commissions)
    {
    }

    public function remove(Commission $commission): void
    {
        if ($commission->isPaid()) {
            throw new PaidCommissionNotDeletable();
        }

        $this->commissions->remove($commission);
    }
}
