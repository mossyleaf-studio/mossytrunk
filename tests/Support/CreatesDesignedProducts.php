<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\DesignView;
use App\Design\Application\GetDesign\GetDesignHandler;
use App\Design\Application\ValidateDesign\ValidateDesignHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;

trait CreatesDesignedProducts
{
    /**
     * @param list<string> $variants
     */
    private function sellAs(string $product, string $displayName, string $category, array $variants): void
    {
        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($product, explode(' ', $displayName)[1], 500, $variants, $category));
        $this->clear();
    }

    /**
     * @param list<string> $variants
     */
    private function validated(string $name, string $category, array $variants): string
    {
        $designId = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign($name, null, null, [$category], $variants));
        self::getContainer()->get(ValidateDesignHandler::class)($designId);
        $this->clear();

        return $designId;
    }

    private function product(string $displayName): ProductView
    {
        return array_column(self::getContainer()->get(ListProductsHandler::class)(), null, 'displayName')[$displayName];
    }

    private function view(string $designId): DesignView
    {
        return self::getContainer()->get(GetDesignHandler::class)($designId);
    }

    private function clear(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}
