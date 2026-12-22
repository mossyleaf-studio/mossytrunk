<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Application;

use App\Product\Application\ReferenceAvailability;
use App\Product\Domain\Exception\ReferenceAlreadyUsed;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class ReferenceAvailabilityTest extends TestCase
{
    public function testAReferenceIsUsedByOneProductOnly(): void
    {
        $holder = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $products = self::createStub(ProductRepository::class);
        $products->method('findByReference')->willReturn($holder);
        $availability = new ReferenceAvailability($products);
        $availability->assertAvailable('STK', $holder);

        $this->expectExceptionObject(new ReferenceAlreadyUsed('STK'));

        $availability->assertAvailable(' STK ');
    }
}
