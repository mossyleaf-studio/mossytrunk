<?php

declare(strict_types=1);

namespace App\Purchasing\Domain\Exception;

final class ReceptionOnNewSupplierOrder extends InvalidPurchase
{
    public function __construct()
    {
        parent::__construct('purchasing.reception_on_new_supplier_order');
    }
}
