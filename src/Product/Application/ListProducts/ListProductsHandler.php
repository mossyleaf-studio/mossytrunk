<?php

declare(strict_types=1);

namespace App\Product\Application\ListProducts;

use App\Design\Application\ProductCollections;
use App\Design\Application\ProductDesigns;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Reporting\Application\ProductSalesLedger;
use App\Reporting\Domain\SalesByProduct;
use App\Shared\Domain\DateRange;
use App\Stock\Application\LowStockThresholds;
use App\Stock\Application\ProductStock;
use App\Stock\Domain\ProductStockSetting;
use App\Stock\Domain\StockRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class ListProductsHandler
{
    public function __construct(
        private ProductRepository $products,
        private ProductSalesLedger $sales,
        private StockRepository $stock,
        private ProductCollections $collections,
        private ProductDesigns $designs,
        private LowStockThresholds $thresholds,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<ProductView>
     */
    public function __invoke(): array
    {
        $year = DateRange::yearOf($this->clock->now());
        $sales = SalesByProduct::of($this->sales->within(DateRange::year($year)));

        $stockByProduct = $this->stock->byProduct();
        $collections = $this->collections->byProduct();
        $thresholds = $this->thresholds->byProduct();
        $products = $this->products->catalogue();
        $designs = $this->designs->ofProducts(array_map(static fn (Product $product): Ulid => $product->id(), $products));

        return array_map(
            static fn (Product $product): ProductView => ProductView::fromProduct(
                $product,
                $year,
                $sales->forProduct($product->id()),
                ProductStock::of($product, $stockByProduct[(string) $product->id()] ?? [], $thresholds[(string) $product->id()] ?? ProductStockSetting::DEFAULT_LOW_STOCK_THRESHOLD),
                $collections[(string) $product->id()] ?? null,
                ($designs[(string) $product->id()] ?? null)?->variants,
                ($designs[(string) $product->id()] ?? null)?->formatId,
            ),
            $products,
        );
    }
}
