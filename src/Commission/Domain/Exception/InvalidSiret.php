<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class InvalidSiret extends InvalidCustomer
{
    public function __construct()
    {
        parent::__construct('commission.invalid_siret');
    }
}
