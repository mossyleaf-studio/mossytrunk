<?php

declare(strict_types=1);

namespace App\Stock\Domain;

enum LotOrigin: string
{
    case Purchase = 'purchase';
    case SupplierOrder = 'supplier_order';
    case Correction = 'correction';
    case Return = 'return';
}
