<?php

declare(strict_types=1);

namespace App\Planning\Domain\Exception;

final class MarginOutOfRange extends InvalidPlanning
{
    public function __construct(int $max)
    {
        parent::__construct('planning.margin_out_of_range', ['max' => $max]);
    }
}
