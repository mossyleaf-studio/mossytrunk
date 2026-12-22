<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class InvoiceNumberingStarted extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.invoice_numbering_started');
    }
}
