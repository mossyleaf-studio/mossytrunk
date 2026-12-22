<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class InvoicedCommissionNotDeletable extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.invoiced_not_deletable');
    }
}
