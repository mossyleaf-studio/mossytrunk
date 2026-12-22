<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Application;

use App\Design\Application\TypeDesigns;
use App\Design\Domain\DesignRepository;
use App\Design\Domain\GabaritRepository;
use App\Discount\Application\DiscountTargetUpkeep;
use App\Discount\Domain\DiscountRuleRepository;
use App\Product\Application\Variants\VariantUsage;
use App\Product\Domain\Exception\VariantInUse;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class VariantUsageTest extends TestCase
{
    public function testAVariantSoldByAProductStays(): void
    {
        $products = self::createStub(ProductRepository::class);
        $products->method('ofType')->willReturn([Product::create(TestWorkspace::get(), 'TS', 'T-shirt', Money::cents(2_000), TestProductType::get(), TestMoment::get(), ['S'])]);
        $usage = new VariantUsage(
            $products,
            new TypeDesigns(self::createStub(GabaritRepository::class), self::createStub(DesignRepository::class)),
            new DiscountTargetUpkeep(self::createStub(DiscountRuleRepository::class)),
        );

        $this->expectExceptionObject(new VariantInUse('S'));

        $usage->assertUnused(TestProductType::get(), 'S');
    }
}
