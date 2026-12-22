<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class PaidCommissionNotDeletable extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.paid_not_deletable');
    }
}
