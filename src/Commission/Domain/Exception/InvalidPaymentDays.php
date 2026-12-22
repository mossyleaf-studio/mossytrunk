<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class InvalidPaymentDays extends InvalidCommission
{
    public function __construct(int $max)
    {
        parent::__construct('commission.invalid_payment_days', ['max' => $max]);
    }
}
