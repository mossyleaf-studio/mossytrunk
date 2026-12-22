<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Application;

use App\Design\Application\UndesignedProducts;
use App\Design\Domain\Design;
use App\Design\Domain\DesignRepository;
use App\Design\Domain\Exception\ProductAlreadyDesigned;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class UndesignedProductsTest extends TestCase
{
    public function testAProductBelongsToOneDesign(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $products = self::createStub(ProductRepository::class);
        $products->method('get')->willReturn($product);
        $designs = self::createStub(DesignRepository::class);
        $designs->method('findByProduct')->willReturn(Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get()));

        $this->expectExceptionObject(new ProductAlreadyDesigned('Sticker', 'Forêt'));

        new UndesignedProducts($products, $designs)->get((string) $product->id());
    }
}
