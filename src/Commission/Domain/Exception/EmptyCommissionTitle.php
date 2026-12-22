<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class EmptyCommissionTitle extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.empty_title');
    }
}
