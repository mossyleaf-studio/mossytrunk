<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

final class UnconfirmingEventWithActivity extends InvalidEvent
{
    public function __construct()
    {
        parent::__construct('event.unconfirming_with_activity');
    }
}
