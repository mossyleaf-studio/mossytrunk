<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

final class ConfirmingApproximateDates extends InvalidEvent
{
    public function __construct()
    {
        parent::__construct('event.confirming_approximate_dates');
    }
}
