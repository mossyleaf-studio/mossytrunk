<?php

declare(strict_types=1);

namespace App\Stock\Application\ListStockChecks;

use App\Product\Domain\ProductRepository;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckLine;
use App\Stock\Domain\StockCheckRepository;
use Symfony\Component\Uid\Ulid;

final readonly class ListStockChecksHandler
{
    public function __construct(
        private StockCheckRepository $checks,
        private ProductRepository $products,
    ) {
    }

    /**
     * @return list<StockCheckView>
     */
    public function __invoke(string $eventId): array
    {
        $checks = $this->checks->ofEvent(Ulid::fromString($eventId));
        $products = $this->products->findByIds(array_merge(...array_map(
            static fn (StockCheck $check): array => array_map(static fn (StockCheckLine $line): Ulid => $line->productId(), $check->lines()),
            $checks,
        )));

        return array_map(static fn (StockCheck $check): StockCheckView => StockCheckView::of($check, $products), $checks);
    }
}
