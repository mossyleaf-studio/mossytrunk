<?php

declare(strict_types=1);

namespace App\Shared\Domain;

enum DiscountActionKind: string
{
    case FixedPrice = 'fixedPrice';
    case AmountOff = 'amountOff';
    case PercentOff = 'percentOff';
}
