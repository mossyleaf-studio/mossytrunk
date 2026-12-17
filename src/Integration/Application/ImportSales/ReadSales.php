<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalSale;
use App\Integration\Application\UnreadableSale;

final readonly class ReadSales
{
    /**
     * @param array<string, ExternalSale> $sales
     * @param list<UnreadableSale>        $unreadable
     */
    public function __construct(public array $sales, public array $unreadable)
    {
    }

    /**
     * @return list<string>
     */
    public function unreadableReferences(): array
    {
        return array_values(array_filter(array_map(static fn (UnreadableSale $sale): string => $sale->reference, $this->unreadable)));
    }
}
