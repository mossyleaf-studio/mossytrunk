<?php

declare(strict_types=1);

namespace App\Planning\Domain;

enum StepState: string
{
    case Done = 'done';
    case Late = 'late';
    case Ongoing = 'ongoing';
    case Waiting = 'waiting';
    case Upcoming = 'upcoming';
}
