<?php

declare(strict_types=1);

namespace App\Design\Domain;

enum DesignStatus: string
{
    case InProgress = 'in_progress';
    case Validated = 'validated';
}
