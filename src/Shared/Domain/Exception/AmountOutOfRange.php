<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class AmountOutOfRange extends DomainException
{
    public function __construct()
    {
        parent::__construct('amount.out_of_range');
    }
}
