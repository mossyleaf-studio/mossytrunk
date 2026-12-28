<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

final class NotAWholeMonth extends InvalidEvent
{
    public function __construct()
    {
        parent::__construct('event.not_a_whole_month');
    }
}
