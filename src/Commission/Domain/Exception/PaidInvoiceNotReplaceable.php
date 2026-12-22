<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class PaidInvoiceNotReplaceable extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.paid_invoice_not_replaceable');
    }
}
