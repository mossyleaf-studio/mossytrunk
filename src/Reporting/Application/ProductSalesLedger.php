<?php

declare(strict_types=1);

namespace App\Reporting\Application;

use App\Reporting\Domain\ArticleTotals;
use App\Reporting\Domain\ProductSales;
use App\Shared\Domain\DateRange;
use Symfony\Component\Uid\Ulid;

interface ProductSalesLedger
{
    /**
     * @return list<ProductSales>
     */
    public function ofEvent(Ulid $eventId): array;

    /**
     * @return list<ProductSales>
     */
    public function within(DateRange $period): array;

    public function articleTotals(DateRange $period): ArticleTotals;

    public function ofProduct(Ulid $productId, ?DateRange $period = null): ?ProductSales;
}
