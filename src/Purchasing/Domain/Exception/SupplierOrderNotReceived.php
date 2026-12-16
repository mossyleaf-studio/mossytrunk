<?php

declare(strict_types=1);

namespace App\Purchasing\Domain\Exception;

final class SupplierOrderNotReceived extends InvalidPurchase
{
    public function __construct(string $reference)
    {
        parent::__construct('purchasing.supplier_order_not_received', ['reference' => $reference]);
    }
}
