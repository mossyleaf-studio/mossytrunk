<?php

declare(strict_types=1);

namespace App\Application\Product\GetProduct;

use App\Application\Design\ProductDesigns;
use App\Application\Product\ListProducts\ProductView;
use App\Application\Product\ProductMovements;
use App\Application\Reporting\ProductSalesLedger;
use App\Application\Stock\ProductStock;
use App\Domain\Product\ProductRepository;
use App\Domain\Product\SellingPriceChange;
use App\Domain\Shared\BusinessTime;
use App\Domain\Shared\DateRange;
use App\Domain\Stock\StockRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class GetProductHandler
{
    public function __construct(
        private ProductRepository $products,
        private ProductSalesLedger $sales,
        private StockRepository $stock,
        private ProductDesigns $designs,
        private ClockInterface $clock,
        private ProductMovements $movements,
    ) {
    }

    public function __invoke(string $productId): ProductDetailView
    {
        $product = $this->products->get(Ulid::fromString($productId));
        $year = DateRange::yearOf($this->clock->now());
        $stockItems = $this->stock->ofProduct($product->id());
        $design = $this->designs->of($product->id());

        return new ProductDetailView(
            ProductView::fromProduct($product, $year, $this->sales->ofProduct($product->id(), DateRange::year($year)), ProductStock::of($product, $stockItems), $design?->collection),
            $this->sales->ofProduct($product->id())->quantity ?? 0,
            $this->movements->of($product, $stockItems),
            array_reverse(array_map(static fn (SellingPriceChange $change): array => [
                'id' => (string) $change->id(),
                'price' => $change->price()->amount(),
                'since' => $change->since()->format(\DateTimeInterface::ATOM),
                'sinceDay' => BusinessTime::day($change->since()),
            ], $product->priceHistory())),
            null === $design ? null : ['id' => $design->id, 'name' => $design->name],
        );
    }
}
