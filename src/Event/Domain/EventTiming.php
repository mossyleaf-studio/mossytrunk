<?php

declare(strict_types=1);

namespace App\Event\Domain;

enum EventTiming: string
{
    case Upcoming = 'upcoming';
    case Ongoing = 'ongoing';
    case Past = 'past';
}
