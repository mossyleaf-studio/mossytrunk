<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\Money;
use App\Stock\Domain\ProductStockSetting;
use Doctrine\ORM\EntityManagerInterface;

trait CreatesProducts
{
    /**
     * @param list<string> $variants
     */
    protected static function createProduct(string $name, int $sellingPrice, int $cost = 0, array $variants = [], ?string $categoryId = null, int $lowStockThreshold = ProductStockSetting::DEFAULT_LOW_STOCK_THRESHOLD, ?string $reference = null): string
    {
        $id = self::getContainer()->get(CreateProductHandler::class)(new CreateProduct($name, $sellingPrice, $variants, $categoryId, $lowStockThreshold, $reference));
        if ($cost > 0) {
            self::getContainer()->get(ProductRepository::class)->get($id)->bought(Money::cents($cost));
            self::getContainer()->get(EntityManagerInterface::class)->flush();
        }

        return (string) $id;
    }

    private function flyer(): string
    {
        return (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Flyer', 0, categoryId: (string) self::getContainer()->get(CreateCategoryHandler::class)('Papeterie')->id(), kind: ProductKind::Supply));
    }
}
