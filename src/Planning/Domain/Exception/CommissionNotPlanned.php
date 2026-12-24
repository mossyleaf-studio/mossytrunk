<?php

declare(strict_types=1);

namespace App\Planning\Domain\Exception;

final class CommissionNotPlanned extends InvalidPlanning
{
    public function __construct()
    {
        parent::__construct('planning.commission_not_planned');
    }
}
