<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Application;

use App\Discount\Application\DiscountTargetUpkeep;
use App\Discount\Domain\DiscountRuleRepository;
use App\Order\Domain\OrderRepository;
use App\Product\Application\Variants\FirstVariantMove;
use App\Product\Application\Variants\RecombinedProducts;
use App\Product\Application\Variants\SoldVariants;
use App\Product\Application\Variants\VariantHistory;
use App\Product\Application\Variants\VariantRelabelling;
use App\Product\Application\Variants\WithdrawProductsVariant;
use App\Product\Domain\Exception\VariantSoldOrStocked;
use App\Product\Domain\ProductRepository;
use App\Stock\Application\MovedTakings;
use App\Stock\Application\VariantStock;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class WithdrawProductsVariantTest extends TestCase
{
    public function testAVariantOnceSoldOrStockedStays(): void
    {
        $history = self::createStub(VariantHistory::class);
        $history->method('holds')->willReturn(true);
        $products = $this->createMock(ProductRepository::class);
        $products->expects(self::never())->method('getMany');
        $stock = new VariantStock(self::createStub(StockRepository::class), self::createStub(StockCheckRepository::class), new MovedTakings(self::createStub(StockRepository::class), self::createStub(OrderRepository::class)));

        $this->expectExceptionObject(new VariantSoldOrStocked('Vert'));

        new WithdrawProductsVariant($products, $history, new DiscountTargetUpkeep(self::createStub(DiscountRuleRepository::class)), new RecombinedProducts(new SoldVariants(new FirstVariantMove(self::createStub(VariantRelabelling::class)), self::createStub(VariantRelabelling::class), $stock), new MockClock()))([], 'Vert');
    }
}
