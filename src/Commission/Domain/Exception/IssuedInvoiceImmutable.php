<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class IssuedInvoiceImmutable extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.issued_invoice_immutable');
    }
}
