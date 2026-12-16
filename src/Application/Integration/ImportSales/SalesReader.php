<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Application\Integration\ExternalSale;
use App\Application\Integration\OpenedConnection;

final readonly class SalesReader
{
    public function __construct(private ImportWindow $window)
    {
    }

    /**
     * @return array<string, ExternalSale>
     */
    public function recent(OpenedConnection $opened): array
    {
        $sales = [];
        foreach ($opened->connector->sales($opened->credentials, $this->window->since($opened->connection)) as $sale) {
            $sales[$sale->id] ??= $sale;
        }
        uasort($sales, static fn (ExternalSale $a, ExternalSale $b): int => $a->placedAt <=> $b->placedAt);

        return $sales;
    }
}
