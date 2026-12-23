<?php

declare(strict_types=1);

namespace App\Product\Application\GetProduct;

use App\Design\Application\ProductDesigns;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Application\ProductMovements;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\SellingPriceChange;
use App\Reporting\Application\ProductSalesLedger;
use App\Shared\Application\BusinessYear;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\DateRange;
use App\Stock\Application\LowStockThresholds;
use App\Stock\Application\ProductStock;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class GetProductHandler
{
    public function __construct(
        private ProductRepository $products,
        private ProductSalesLedger $sales,
        private StockRepository $stock,
        private ProductDesigns $designs,
        private BusinessYear $businessYear,
        private ProductMovements $movements,
        private LowStockThresholds $thresholds,
    ) {
    }

    public function __invoke(string $productId): ProductDetailView
    {
        $product = $this->products->get(Ulid::fromString($productId));
        $year = $this->businessYear->current();
        $stockItems = $this->stock->ofProduct($product->id());
        $design = $this->designs->of($product->id());

        return new ProductDetailView(
            ProductView::fromProduct($product, $year, $this->sales->ofProduct($product->id(), DateRange::year($year)), ProductStock::of($product, $stockItems, $this->thresholds->of($product->id())), $design?->collection, $design?->variants, $this->businessYear->contributionRates()),
            $this->sales->ofProduct($product->id())->quantity ?? 0,
            $this->movements->of($product, $stockItems),
            array_reverse(array_map(static fn (SellingPriceChange $change): array => [
                'id' => (string) $change->id(),
                'format' => '' === $change->format() ? null : $change->format(),
                'price' => $change->price()->amount(),
                'since' => $change->since()->format(\DateTimeInterface::ATOM),
                'sinceDay' => BusinessTime::day($change->since()),
            ], $product->prices()->history())),
            null === $design ? null : ['id' => $design->id, 'name' => $design->name],
        );
    }
}
