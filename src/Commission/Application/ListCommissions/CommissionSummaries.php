<?php

declare(strict_types=1);

namespace App\Commission\Application\ListCommissions;

interface CommissionSummaries
{
    /**
     * @return list<CommissionSummaryView>
     */
    public function list(): array;
}
