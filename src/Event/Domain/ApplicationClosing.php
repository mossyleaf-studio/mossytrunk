<?php

declare(strict_types=1);

namespace App\Event\Domain;

enum ApplicationClosing: string
{
    case Day = 'day';
    case UntilEvent = 'until_event';
    case NotAnnounced = 'not_announced';
}
