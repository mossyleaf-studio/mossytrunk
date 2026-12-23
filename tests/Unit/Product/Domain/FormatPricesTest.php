<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\Category;
use App\Product\Domain\Exception\PriceFormatRequired;
use App\Product\Domain\Product;
use App\Product\Domain\SellingPriceChange;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantSide;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class FormatPricesTest extends TestCase
{
    public function testEachFormatIsSoldAtItsOwnPriceAndTheVariantsNeverChangeIt(): void
    {
        $print = $this->print();

        self::assertSame(500, $print->sellable('15x15 · vert')->sellingPrice->amount());
        self::assertSame(300, $print->sellable('8x8 · rouge')->sellingPrice->amount());
        self::assertSame(300, $print->sellingPrice()->amount(), 'the headline is the lowest');
    }

    public function testRepricingOneFormatIsDatedAndLeavesTheOtherAlone(): void
    {
        $print = $this->print();
        $later = TestMoment::get()->modify('+1 day');

        $print->prices()->reprice(Money::cents(600), $later, '15x15');

        self::assertSame([600, 300], [$print->prices()->current('15x15')->amount(), $print->prices()->current('8x8')->amount()]);
        self::assertSame(500, $print->prices()->at(TestMoment::get(), '15x15 · vert')->amount());
        self::assertSame([500, 600], $this->amounts($print, '15x15'));
        self::assertSame([300], $this->amounts($print, '8x8'));
    }

    public function testAChannelPriceAppliesToItsFormatOnly(): void
    {
        $print = $this->print();
        $etsy = new Ulid();

        $print->prices()->setOn($etsy, Money::cents(700), TestMoment::get(), '15x15');

        self::assertSame(700, $print->prices()->sellableOn($etsy, '15x15 · rouge')->sellingPrice->amount());
        self::assertSame(300, $print->prices()->sellableOn($etsy, '8x8 · rouge')->sellingPrice->amount());
        self::assertSame(500, $print->prices()->sellableOn(null, '15x15 · rouge')->sellingPrice->amount());
    }

    public function testAProductWithFormatsNeedsTheFormatToBeRepriced(): void
    {
        $this->expectException(PriceFormatRequired::class);

        $this->print()->prices()->reprice(Money::cents(100), TestMoment::get());
    }

    public function testRenamingAFormatCarriesItsPricesAndLosingEveryFormatKeepsTheLowest(): void
    {
        $print = $this->print();
        $etsy = new Ulid();
        $print->prices()->setOn($etsy, Money::cents(350), TestMoment::get(), '8x8');

        $print->category()->renameVariant('8x8', '9x9');
        $print->renameVariant('8x8', '9x9', VariantSide::Format);
        $print->prices()->byFormat()->rename('8x8', '9x9');

        self::assertSame(350, $print->prices()->sellableOn($etsy, '9x9 · vert')->sellingPrice->amount());

        $print->replaceVariants([]);
        $print->prices()->byFormat()->align([], TestMoment::get());

        self::assertSame(300, $print->sellingPrice()->amount());
        self::assertSame(350, $print->prices()->on($etsy)->amount());
        self::assertSame([300], $this->amounts($print, ''));
        self::assertCount(1, $print->prices()->history());
    }

    public function testMovingToACategoryWithoutItsFormatsKeepsTheCheapestOnesPrices(): void
    {
        $print = $this->print();
        $etsy = new Ulid();
        $print->prices()->setOn($etsy, Money::cents(350), TestMoment::get(), '8x8');

        $print->replaceVariants([]);
        $print->classify(Category::create(TestWorkspace::get(), 'Carte', 'CAR'));
        $print->prices()->byFormat()->align([], TestMoment::get());

        self::assertSame([300], $this->amounts($print, ''));
        self::assertSame(350, $print->prices()->on($etsy)->amount());
    }

    public function testAFirstFormatInheritsTheHistoryAndAFurtherOneTakesItsUsualPrice(): void
    {
        $category = $this->category();
        $category->priceUsually(['A3' => 900]);
        $print = Product::create(TestWorkspace::get(), 'PRT-2', 'Fougère', Money::cents(400), $category, TestMoment::get());

        $print->replaceVariants(['8x8']);
        $print->prices()->byFormat()->align([], TestMoment::get());
        $print->replaceVariants(['8x8', 'A3']);
        $print->prices()->byFormat()->align([], TestMoment::get()->modify('+1 day'));

        self::assertSame([400, 900], [$print->prices()->current('8x8')->amount(), $print->prices()->current('A3')->amount()]);
        self::assertSame([400], $this->amounts($print, '8x8'));
    }

    public function testAUsualPriceFollowsItsFormat(): void
    {
        $category = $this->category();
        $category->priceUsually(['15x15' => 500, '8x8' => 300, 'A6' => 100]);

        $category->renameVariant('8x8', '9x9');
        $category->defineVariants(['9x9', 'A3']);

        self::assertSame(['9x9' => 300], $category->usualPrices());
        self::assertSame(300, $category->usualPrice('9X9')?->amount());
    }

    private function category(): Category
    {
        $category = Category::create(TestWorkspace::get(), 'Print', 'PRT');
        $category->defineVariants(['15x15', '8x8', 'A3']);

        return $category;
    }

    private function print(): Product
    {
        $print = Product::create(TestWorkspace::get(), 'PRT-1', 'Forêt', Money::cents(500), $this->category(), TestMoment::get(), ['15x15 · vert', '15x15 · rouge', '8x8 · vert', '8x8 · rouge']);
        $print->prices()->byFormat()->start(['8x8' => 300]);

        return $print;
    }

    /**
     * @return list<int>
     */
    private function amounts(Product $product, string $format): array
    {
        return array_map(static fn (SellingPriceChange $change): int => $change->price()->amount(), $product->prices()->dated()->of($format));
    }
}
