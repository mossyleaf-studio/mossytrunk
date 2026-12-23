<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class IssueDayAfterNextInvoice extends InvalidCommission
{
    public function __construct(\DateTimeImmutable $nextInvoiceDay)
    {
        parent::__construct('commission.issue_day_after_next_invoice', ['date' => new \DateTimeImmutable($nextInvoiceDay->format('Y-m-d'))]);
    }
}
