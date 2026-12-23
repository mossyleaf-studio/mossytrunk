<?php

declare(strict_types=1);

namespace App\Reporting\Application;

use App\Reporting\Domain\CommissionTotals;

interface PaidCommissions
{
    /**
     * @return array<string, CommissionTotals>
     */
    public function totalsByMonth(): array;
}
