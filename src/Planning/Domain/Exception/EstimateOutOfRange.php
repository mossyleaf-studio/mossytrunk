<?php

declare(strict_types=1);

namespace App\Planning\Domain\Exception;

final class EstimateOutOfRange extends InvalidPlanning
{
    public function __construct(int $max)
    {
        parent::__construct('planning.estimate_out_of_range', ['max' => $max]);
    }
}
