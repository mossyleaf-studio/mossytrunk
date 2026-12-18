<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\Exception\SupplyIsNotSold;
use App\Product\Domain\Product;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductType;
use App\Sales\Domain\SalesChannel;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class SupplyTest extends TestCase
{
    public function testASupplyIsStockedButHasNoPrice(): void
    {
        $sleeve = $this->sleeve();

        self::assertSame([ProductKind::Supply, 0], [$sleeve->kind(), $sleeve->sellingPrice()->amount()]);
        self::assertSame('Grande', $sleeve->sellable('Grande')->variant);
        $sleeve->prices()->reprice(Money::zero(), TestMoment::get());

        $this->expectException(SupplyIsNotSold::class);
        $sleeve->prices()->reprice(Money::cents(10), TestMoment::get());
    }

    public function testASupplyIsNeverSold(): void
    {
        $this->expectException(SupplyIsNotSold::class);
        $this->sleeve()->prices()->sellableOn(null, 'Grande');
    }

    public function testASupplyHasNoChannelPrice(): void
    {
        $this->expectException(SupplyIsNotSold::class);
        $this->sleeve()->prices()->setOn(SalesChannel::open(TestWorkspace::get(), 'Etsy', TestMoment::get())->id(), Money::zero(), TestMoment::get());
    }

    public function testAProductIsAnArticleByDefault(): void
    {
        self::assertFalse(Product::create(TestWorkspace::get(), 'P-1', 'Forêt', Money::cents(1_500), TestProductType::get(), TestMoment::get())->isSupply());
    }

    private function sleeve(): Product
    {
        return Product::supply(TestWorkspace::get(), 'F-1', 'Pochette', ProductType::create(TestWorkspace::get(), 'Emballage', 'EMB'), TestMoment::get(), ['Petite', 'Grande']);
    }
}
