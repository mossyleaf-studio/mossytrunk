<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

final class IssueDayInTheFuture extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.issue_day_in_the_future');
    }
}
