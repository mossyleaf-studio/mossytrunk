<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stock\Domain;

use App\Stock\Domain\Exception\NegativeLowStockThreshold;
use App\Stock\Domain\ProductStockSetting;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class ProductStockSettingTest extends TestCase
{
    public function testASettingHoldsTheThresholdOfOneProduct(): void
    {
        $product = new Ulid();
        $setting = ProductStockSetting::for(TestWorkspace::get(), $product, 3);

        self::assertSame(3, $setting->lowStockThreshold());
        self::assertTrue($setting->productId()->equals($product));
    }

    public function testTheThresholdCanChangeToZero(): void
    {
        $setting = ProductStockSetting::for(TestWorkspace::get(), new Ulid(), 3);

        $setting->alertBelow(0);

        self::assertSame(0, $setting->lowStockThreshold());
    }

    public function testANegativeThresholdIsRefused(): void
    {
        DomainExceptions::assertThrown(new NegativeLowStockThreshold(), static fn () => ProductStockSetting::for(TestWorkspace::get(), new Ulid(), -1));
        $setting = ProductStockSetting::for(TestWorkspace::get(), new Ulid(), 3);
        DomainExceptions::assertThrown(new NegativeLowStockThreshold(), static fn () => $setting->alertBelow(-1));
        self::assertSame(3, $setting->lowStockThreshold());
    }
}
