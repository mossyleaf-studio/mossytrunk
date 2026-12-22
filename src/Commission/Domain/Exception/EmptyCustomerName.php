<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class EmptyCustomerName extends InvalidCustomer
{
    public function __construct()
    {
        parent::__construct('commission.empty_customer_name');
    }
}
