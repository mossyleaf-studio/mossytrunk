<?php

declare(strict_types=1);

namespace App\Product\Application\GetProduct;

use App\Product\Application\ListProducts\ProductView;
use App\Reporting\Application\ProductMovement;

final readonly class ProductDetailView
{
    /**
     * @param list<ProductMovement>                                                                 $movements
     * @param list<array{id: string, format: ?string, price: int, since: string, sinceDay: string}> $priceHistory
     * @param array{id: string, name: string}|null                                                  $design
     */
    public function __construct(
        public ProductView $product,
        public int $unitsSoldEver,
        public array $movements,
        public array $priceHistory,
        public ?array $design,
    ) {
    }
}
