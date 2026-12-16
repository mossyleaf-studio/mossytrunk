<?php

declare(strict_types=1);

namespace App\Purchasing\Domain;

enum Currency: string
{
    case Euro = 'EUR';
    case Dollar = 'USD';
}
