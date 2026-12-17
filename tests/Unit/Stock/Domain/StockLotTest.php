<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stock\Domain;

use App\Product\Domain\Product;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Stock\Domain\Exception\InvalidStock;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockLot;
use App\Tests\Support\Costs;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class StockLotTest extends TestCase
{
    private StockItem $item;

    protected function setUp(): void
    {
        $sticker = Costs::bought(Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get()), 90);
        $this->item = StockItem::open($sticker, null);
    }

    public function testALotCannotHoldMoreUnitsThanItReceived(): void
    {
        $this->expectException(InvalidStock::class);

        $this->lot(5, 6);
    }

    public function testALotCannotHoldANegativeNumberOfUnits(): void
    {
        $this->expectException(InvalidStock::class);

        $this->lot(5, -1);
    }

    public function testALotCannotCostLessThanNothing(): void
    {
        $this->expectException(NegativeAmount::class);

        StockLot::received($this->item, 1, 1, Money::cents(-1), new \DateTimeImmutable('2026-01-01'), LotOrigin::Purchase, null);
    }

    public function testALotMayBeEmptyOrFull(): void
    {
        self::assertSame(0, $this->lot(5, 0)->remaining());
        self::assertSame(5, $this->lot(5, 5)->remaining());
    }

    private function lot(int $quantity, int $remaining): StockLot
    {
        return StockLot::received($this->item, $quantity, $remaining, Money::cents(500), new \DateTimeImmutable('2026-01-01'), LotOrigin::Purchase, null);
    }
}
