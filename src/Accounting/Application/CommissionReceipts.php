<?php

declare(strict_types=1);

namespace App\Accounting\Application;

interface CommissionReceipts
{
    /**
     * @return list<CommissionReceipt>
     */
    public function ofWorkspace(): array;
}
