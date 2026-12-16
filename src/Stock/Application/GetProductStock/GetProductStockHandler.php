<?php

declare(strict_types=1);

namespace App\Stock\Application\GetProductStock;

use App\Product\Domain\ProductRepository;
use App\Stock\Application\ProductStock;
use App\Stock\Application\StockItemView;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class GetProductStockHandler
{
    public function __construct(
        private ProductRepository $products,
        private StockRepository $stock,
    ) {
    }

    /**
     * @return list<StockItemView>
     */
    public function __invoke(string $productId): array
    {
        $product = $this->products->get(Ulid::fromString($productId));

        return ProductStock::of($product, $this->stock->ofProduct($product->id()))->items;
    }
}
