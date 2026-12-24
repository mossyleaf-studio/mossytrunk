<?php

declare(strict_types=1);

namespace App\Planning\Domain\Exception;

final class EstimateNotInHalfDays extends InvalidPlanning
{
    public function __construct()
    {
        parent::__construct('planning.estimate_not_in_half_days');
    }
}
