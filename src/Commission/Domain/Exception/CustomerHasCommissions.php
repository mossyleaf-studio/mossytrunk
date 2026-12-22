<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class CustomerHasCommissions extends InvalidCustomer
{
    public function __construct()
    {
        parent::__construct('commission.customer_has_commissions');
    }
}
