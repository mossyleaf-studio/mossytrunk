<?php

declare(strict_types=1);

namespace App\Commission\Domain;

enum DocumentKind: string
{
    case Quote = 'quote';
    case Invoice = 'invoice';
}
