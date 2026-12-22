<?php

declare(strict_types=1);

namespace App\Commission\Domain;

enum CustomerKind: string
{
    case Private = 'private';
    case Business = 'business';
}
