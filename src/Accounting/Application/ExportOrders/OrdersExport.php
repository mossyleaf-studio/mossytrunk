<?php

declare(strict_types=1);

namespace App\Accounting\Application\ExportOrders;

use App\Shared\Domain\DateRange;

interface OrdersExport
{
    /**
     * @return list<OrderExportRow>
     */
    public function within(DateRange $period): array;
}
