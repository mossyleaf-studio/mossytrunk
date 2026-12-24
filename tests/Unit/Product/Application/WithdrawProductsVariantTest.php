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
use App\Product\Domain\Category;
use App\Product\Domain\Exception\VariantSoldOrStocked;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\Money;
use App\Stock\Application\MovedTakings;
use App\Stock\Application\VariantStock;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockRepository;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class WithdrawProductsVariantTest extends TestCase
{
    public function testAVariantOnceSoldOrStockedStays(): void
    {
        $category = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $products = self::createStub(ProductRepository::class);
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(500), $category, TestMoment::get(), ['Vert']);
        $products->method('getMany')->willReturn([$product]);
        $history = $this->createMock(VariantHistory::class);
        $history->expects(self::once())->method('holds')->with([$product->id()], 'Vert', false)->willReturn(true);
        $stock = new VariantStock(self::createStub(StockRepository::class), self::createStub(StockCheckRepository::class), new MovedTakings(self::createStub(StockRepository::class), self::createStub(OrderRepository::class)));

        $this->expectExceptionObject(new VariantSoldOrStocked('Vert'));

        new WithdrawProductsVariant($products, $history, new DiscountTargetUpkeep(self::createStub(DiscountRuleRepository::class)), new RecombinedProducts(new SoldVariants(new FirstVariantMove(self::createStub(VariantRelabelling::class)), self::createStub(VariantRelabelling::class), $stock), new MockClock()))([], 'Vert');
    }
}
