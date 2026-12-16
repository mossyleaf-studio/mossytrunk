<?php

declare(strict_types=1);

namespace App\Application\Accounting\ExportOrders;

use App\Domain\Shared\DateRange;

interface OrdersExport
{
    /**
     * @return list<OrderExportRow>
     */
    public function within(DateRange $period): array;
}
