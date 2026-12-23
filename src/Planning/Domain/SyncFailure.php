<?php

declare(strict_types=1);

namespace App\Planning\Domain;

enum SyncFailure: string
{
    case Unreachable = 'unreachable';
    case Refused = 'refused';
    case Rejected = 'rejected';
    case Failed = 'failed';
}
