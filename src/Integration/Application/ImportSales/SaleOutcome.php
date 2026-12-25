<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

enum SaleOutcome
{
    case Imported;
    case WithoutItems;
    case WithoutEvent;
    case WaitingForItems;
    case Refused;
}
