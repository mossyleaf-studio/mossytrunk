<?php

declare(strict_types=1);

namespace App\Domain\Discount;

enum TargetKind: string
{
    case Product = 'product';
    case Type = 'type';
}
