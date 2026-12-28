<?php

declare(strict_types=1);

namespace App\Stock\Application\GetStockSheet;

use App\Event\Domain\ConfirmedEvents;
use App\Product\Domain\ProductRepository;
use App\Reporting\Application\ProductSalesLedger;
use App\Shared\Domain\VariantLabel;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class GetStockSheetHandler
{
    public function __construct(
        private ConfirmedEvents $confirmedEvents,
        private ProductSalesLedger $sales,
        private ProductRepository $products,
        private StockRepository $stock,
    ) {
    }

    /**
     * @return list<StockSheetLine>
     */
    public function __invoke(string $eventId): array
    {
        $event = $this->confirmedEvents->get(Ulid::fromString($eventId));

        $sold = [];
        foreach ($this->sales->ofEvent($event->id()) as $product) {
            $sold[self::key((string) $product->productId, $product->variant)] = $product->quantity;
        }

        $onHand = [];
        foreach ($this->stock->all() as $item) {
            $onHand[self::key((string) $item->product()->id(), $item->variant())] = $item->onHand();
        }

        $lines = [];
        foreach ($this->products->all() as $product) {
            foreach ($product->hasVariants() ? $product->variants() : [null] as $variant) {
                $key = self::key((string) $product->id(), $variant);
                $lines[] = new StockSheetLine(
                    (string) $product->id(),
                    $variant,
                    VariantLabel::display($product->displayName(), $variant),
                    $product->category()->name(),
                    $onHand[$key] ?? 0,
                    $sold[$key] ?? 0,
                    $product->isSupply(),
                );
            }
        }

        return $lines;
    }

    private static function key(string $productId, ?string $variant): string
    {
        return $productId.'|'.$variant;
    }
}
