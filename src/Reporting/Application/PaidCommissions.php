<?php

declare(strict_types=1);

namespace App\Reporting\Application;

use App\Shared\Domain\Money;

interface PaidCommissions
{
    /**
     * @return array<string, Money>
     */
    public function totalsByMonth(): array;
}
