<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class IssueDayBeforeLastInvoice extends InvalidCommission
{
    public function __construct(\DateTimeImmutable $lastInvoiceDay)
    {
        parent::__construct('commission.issue_day_before_last_invoice', ['date' => new \DateTimeImmutable($lastInvoiceDay->format('Y-m-d'))]);
    }
}
