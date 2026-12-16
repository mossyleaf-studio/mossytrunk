<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

final class ReschedulingStrandsExpense extends InvalidEvent
{
    public function __construct(string $label)
    {
        parent::__construct('event.rescheduling_strands_expense', ['label' => $label]);
    }
}
