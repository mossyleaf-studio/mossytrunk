<?php

declare(strict_types=1);

namespace App\Stock\Application\GetStockSheet;

final readonly class StockSheetLine
{
    public function __construct(
        public string $productId,
        public ?string $variant,
        public string $label,
        public ?string $categoryName,
        public int $onHand,
        public int $soldAtEvent,
        public bool $supply,
    ) {
    }
}
