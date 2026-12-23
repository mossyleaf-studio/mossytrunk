<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Product\Application\CreateCategory\CreateCategoryHandler;
use Doctrine\ORM\EntityManagerInterface;

trait CreatesCategories
{
    /**
     * @param array<string, int> $usualPrices
     */
    protected static function createCategory(string $name, array $usualPrices): string
    {
        $category = self::getContainer()->get(CreateCategoryHandler::class)($name);
        $category->defineVariants(array_values(array_filter(array_map(strval(...), array_keys($usualPrices)))));
        $category->priceUsually($usualPrices);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return (string) $category->id();
    }
}
