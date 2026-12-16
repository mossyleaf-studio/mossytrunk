<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Integration\Application\Connectors;
use App\Product\Domain\Product;
use App\Reporting\Application\ProductMovement;
use App\Reporting\Application\ProductMovementLedger;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockLot;

final readonly class ProductMovements
{
    public function __construct(
        private ProductMovementLedger $ledger,
        private Connectors $connectors,
    ) {
    }

    /**
     * @param list<StockItem> $stockItems
     *
     * @return list<ProductMovement>
     */
    public function of(Product $product, array $stockItems): array
    {
        $movements = [
            ...$this->lotMovements($stockItems),
            ...$this->ledger->sales($product->id(), $this->connectors->labelOf(...)),
            ...$product->isSupply() ? $this->ledger->supplies($product->id()) : [],
            ...$this->ledger->losses($product->id()),
        ];
        usort($movements, static fn (ProductMovement $a, ProductMovement $b): int => $b->date <=> $a->date);

        return $movements;
    }

    /**
     * @param list<StockItem> $stockItems
     *
     * @return list<ProductMovement>
     */
    private function lotMovements(array $stockItems): array
    {
        $movements = [];
        foreach ($stockItems as $item) {
            foreach ($item->lots() as $lot) {
                $movements[] = new ProductMovement(
                    $lot->receivedAt()->format(\DateTimeInterface::ATOM),
                    $lot->origin()->value,
                    $item->variant(),
                    $lot->quantity(),
                    $lot->totalCost()->amount(),
                    $this->lotLink($lot),
                    null,
                );
            }
        }

        return $movements;
    }

    private function lotLink(StockLot $lot): ?string
    {
        return match (true) {
            null === $lot->sourceId() => null,
            LotOrigin::Return === $lot->origin() => '/orders/'.$lot->sourceId(),
            default => '/supplier-orders/'.$lot->sourceId(),
        };
    }
}
