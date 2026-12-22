<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class InvalidFirstInvoiceNumber extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.invalid_first_invoice_number');
    }
}
