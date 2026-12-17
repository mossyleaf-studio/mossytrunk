<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalSale;
use App\Integration\Application\OpenedConnection;
use App\Integration\Application\UnreadableSale;

final readonly class SalesReader
{
    public function __construct(private ImportWindow $window)
    {
    }

    public function recent(OpenedConnection $opened): ReadSales
    {
        $sales = [];
        $unreadable = [];
        foreach ($opened->connector->sales($opened->credentials, $this->window->since($opened->connection)) as $sale) {
            if ($sale instanceof UnreadableSale) {
                $unreadable[] = $sale;
                continue;
            }
            $sales[$sale->id] ??= $sale;
        }
        uasort($sales, static fn (ExternalSale $a, ExternalSale $b): int => $a->placedAt <=> $b->placedAt);

        return new ReadSales($sales, $unreadable);
    }
}
