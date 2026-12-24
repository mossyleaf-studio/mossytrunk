<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalSale;
use App\Order\Domain\OrderedItem;

final readonly class SaleImporter
{
    public function __construct(private ImportedOrderPlacement $placement)
    {
    }

    public function import(ExternalSale $sale, SalesImport $import): SaleOutcome
    {
        if ([] === $sale->lines) {
            return SaleOutcome::WithoutItems;
        }
        $items = self::itemsOf($sale, $import->resolver);
        $event = $import->needsEvent ? $import->eventCovering($sale->placedAt) : null;
        if ($import->needsEvent && null === $event) {
            return SaleOutcome::WithoutEvent;
        }
        if (null === $items) {
            return SaleOutcome::WaitingForItems;
        }
        $this->placement->place($sale, $event, $items, $import);

        return SaleOutcome::Imported;
    }

    /**
     * @return list<OrderedItem>|null
     */
    private static function itemsOf(ExternalSale $sale, ExternalItemResolver $resolver): ?array
    {
        $items = [];
        $resolved = true;
        foreach ($sale->lines as $line) {
            $ordered = $resolver->resolve($line, $sale->placedAt);
            if (null === $ordered) {
                $resolved = false;
                continue;
            }
            array_push($items, ...$ordered);
        }

        return $resolved ? $items : null;
    }
}
