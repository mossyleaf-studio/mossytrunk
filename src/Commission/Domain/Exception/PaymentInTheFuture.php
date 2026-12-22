<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class PaymentInTheFuture extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.payment_in_the_future');
    }
}
