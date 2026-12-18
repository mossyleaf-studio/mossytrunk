<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class CostLabelTooLong extends InvalidCostLabel
{
    public function __construct(int $max)
    {
        parent::__construct('shared.cost_label_too_long', ['max' => $max]);
    }
}
