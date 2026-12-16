<?php

declare(strict_types=1);

namespace App\Integration\Domain;

enum SalesContext: string
{
    case AtEvent = 'at_event';
    case Online = 'online';
}
