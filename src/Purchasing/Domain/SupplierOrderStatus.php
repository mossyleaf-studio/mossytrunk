<?php

declare(strict_types=1);

namespace App\Purchasing\Domain;

enum SupplierOrderStatus: string
{
    case Ordered = 'ordered';
    case Received = 'received';
}
