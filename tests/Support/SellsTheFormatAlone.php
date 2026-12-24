<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Product\Application\UpdateCategory\UpdateCategoryHandler;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;

trait SellsTheFormatAlone
{
    use CreatesCategories;
    use CreatesDesignedProducts;

    private function sellingTheFormatAloneToo(int $combinedStock = 3): string
    {
        $category = self::createCategory('Carte', ['15x15' => 500]);
        $design = $this->validated('Renard', $category, ['8x8']);
        self::getContainer()->get(UpdateCategoryHandler::class)($category, 'Carte', '#5b7f3a', null, ['15x15', '8x8']);
        $product = $this->product('Carte Renard')->id;
        $this->sellAs($product, 'Carte Renard', $category, ['15x15 · 8x8', '8x8']);
        self::getContainer()->get(RestockHandler::class)(new Restock($product, '8x8', 4, 100));
        if ($combinedStock > 0) {
            self::getContainer()->get(RestockHandler::class)(new Restock($product, '15x15 · 8x8', $combinedStock, 100));
        }
        $this->clear();

        return $design;
    }
}
