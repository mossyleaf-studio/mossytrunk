<?php

declare(strict_types=1);

namespace App\Discount\Domain;

enum TargetKind: string
{
    case Product = 'product';
    case Category = 'category';
    case Format = 'format';
}
