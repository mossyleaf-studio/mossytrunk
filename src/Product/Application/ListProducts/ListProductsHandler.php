<?php

declare(strict_types=1);

namespace App\Product\Application\ListProducts;

use App\Design\Application\ProductCollections;
use App\Design\Application\ProductDesigns;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Reporting\Application\ProductSalesLedger;
use App\Reporting\Domain\SalesByProduct;
use App\Shared\Application\BusinessYear;
use App\Shared\Domain\DateRange;
use App\Stock\Application\LowStockThresholds;
use App\Stock\Application\ProductStock;
use App\Stock\Domain\ProductStockSetting;
use App\Stock\Domain\StockRepository;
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
        private BusinessYear $businessYear,
    ) {
    }

    /**
     * @return list<ProductView>
     */
    public function __invoke(): array
    {
        $year = $this->businessYear->current();
        $sales = SalesByProduct::of($this->sales->within(DateRange::year($year)));

        $stockByProduct = $this->stock->byProduct();
        $collections = $this->collections->byProduct();
        $thresholds = $this->thresholds->byProduct();

        $rates = $this->businessYear->contributionRates();
        $products = $this->products->catalogue();
        $designVariants = $this->designs->variantsOf(array_map(static fn (Product $product): Ulid => $product->id(), $products));

        return array_map(
            static fn (Product $product): ProductView => ProductView::fromProduct(
                $product,
                $year,
                $sales->forProduct($product->id()),
                ProductStock::of($product, $stockByProduct[(string) $product->id()] ?? [], $thresholds[(string) $product->id()] ?? ProductStockSetting::DEFAULT_LOW_STOCK_THRESHOLD),
                $collections[(string) $product->id()] ?? null,
                $designVariants[(string) $product->id()] ?? null,
                $rates,
            ),
            $products,
        );
    }
}
