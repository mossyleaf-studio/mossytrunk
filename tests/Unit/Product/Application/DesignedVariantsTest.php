<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Application;

use App\Design\Application\ProductDesigns;
use App\Design\Domain\Design;
use App\Design\Domain\DesignRepository;
use App\Design\Domain\Format;
use App\Discount\Application\DiscountTargetUpkeep;
use App\Discount\Domain\DiscountRuleRepository;
use App\Order\Domain\OrderRepository;
use App\Product\Application\OfferedVariants;
use App\Product\Application\Variants\VariantHistory;
use App\Product\Application\Variants\WithdrawProductsVariant;
use App\Product\Domain\Exception\VariantNotInDesign;
use App\Product\Domain\Exception\VariantSoldOrStocked;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\Money;
use App\Stock\Application\MovedTakings;
use App\Stock\Application\VariantStock;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockRepository;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class DesignedVariantsTest extends TestCase
{
    public function testADesignedProductOnlyTicksWhatItHasOrItsDesignOffers(): void
    {
        $product = $this->product();
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->adopt(Format::create(TestWorkspace::get(), 'Carte', TestCategory::get(), Money::cents(300)), $product->id(), 'Forêt', Money::cents(300), ['Or'], TestMoment::get());
        $designs = self::createStub(DesignRepository::class);
        $designs->method('declinedInto')->willReturn([$design]);
        $offered = new OfferedVariants(new ProductDesigns($designs));

        $offered->assertTickable([$product], ['vert', ' or ']);

        DomainExceptions::assertThrown(new VariantNotInDesign('Bleu', 'Forêt'), static fn () => $offered->assertTickable([$product], [' Bleu ']));
    }

    public function testAVariantWithAHistoryIsNotWithdrawn(): void
    {
        $product = $this->product();
        $products = self::createStub(ProductRepository::class);
        $products->method('findByIds')->willReturn([(string) $product->id() => $product]);
        $history = self::createStub(VariantHistory::class);
        $history->method('holds')->willReturn(true);
        $stock = self::createStub(StockRepository::class);
        $checks = self::createStub(StockCheckRepository::class);
        $withdraw = new WithdrawProductsVariant(
            $products,
            $history,
            new DiscountTargetUpkeep(self::createStub(DiscountRuleRepository::class)),
            new VariantStock($stock, $checks, new MovedTakings($stock, self::createStub(OrderRepository::class))),
        );

        DomainExceptions::assertThrown(new VariantSoldOrStocked('vert'), static fn () => $withdraw([$product->id()], 'vert'));

        self::assertSame(['Vert'], $product->variants());
    }

    private function product(): Product
    {
        return Product::create(TestWorkspace::get(), 'CAR-FOR', 'Forêt', Money::cents(300), TestCategory::get(), TestMoment::get(), ['Vert']);
    }
}
