<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Product;

use App\Domain\Product\Exception\DuplicateVariant;
use App\Domain\Product\Exception\InvalidProduct;
use App\Domain\Product\Exception\VariantChoiceMissing;
use App\Domain\Product\Exception\VariantRequired;
use App\Domain\Product\Product;
use App\Domain\Product\ProductType;
use App\Domain\Shared\Exception\EmptyVariant;
use App\Domain\Shared\Exception\InvalidMoney;
use App\Domain\Shared\Money;
use App\Tests\Support\Costs;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class ProductTest extends TestCase
{
    public function testBuyingPriceDefaultsToZero(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        self::assertTrue($product->buyingPrice()->isZero());
        self::assertSame(400, $product->sellingPrice()->amount());
        self::assertFalse($product->hasVariants());
    }

    public function testNameAndReferenceAreTrimmedAndRequired(): void
    {
        $product = Product::create(TestWorkspace::get(), '  STK-01 ', ' Sticker ', Money::cents(400), TestProductType::get(), TestMoment::get());
        self::assertSame('STK-01', $product->reference());
        self::assertSame('Sticker', $product->name());

        $this->expectException(InvalidProduct::class);
        Product::create(TestWorkspace::get(), 'STK-01', '   ', Money::cents(400), TestProductType::get(), TestMoment::get());
    }

    public function testReferenceCanBeChanged(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        $product->changeReference(' STK-MOUSSE ');

        self::assertSame('STK-MOUSSE', $product->reference());
    }

    public function testChangedReferenceIsRequiredAndShort(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        try {
            $product->changeReference('  ');
            self::fail('a blank reference is refused');
        } catch (InvalidProduct) {
        }

        $this->expectException(InvalidProduct::class);
        $product->changeReference(str_repeat('A', Product::REFERENCE_MAX_LENGTH + 1));
    }

    public function testReferenceIsRequired(): void
    {
        $this->expectException(InvalidProduct::class);

        Product::create(TestWorkspace::get(), '', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
    }

    public function testPricesCannotBeNegative(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        $this->expectException(InvalidMoney::class);
        $product->reprice(Money::cents(-1), TestMoment::get());
    }

    public function testVariantsAreUniqueAndNotEmpty(): void
    {
        $product = Product::create(TestWorkspace::get(), 'TS-01', 'T-shirt', Money::cents(2_000), variants: ['S', 'M'], type: TestProductType::get(), now: TestMoment::get());

        try {
            $product->addVariant('M');
            self::fail('Duplicate variant accepted');
        } catch (InvalidProduct) {
        }

        $this->expectException(EmptyVariant::class);
        $product->addVariant('  ');
    }

    public function testReplaceVariantsIsAtomic(): void
    {
        $product = Product::create(TestWorkspace::get(), 'TS-01', 'T-shirt', Money::cents(2_000), variants: ['S', 'M'], type: TestProductType::get(), now: TestMoment::get());

        try {
            $product->replaceVariants(['L', 'L']);
            self::fail('Duplicate variant accepted');
        } catch (InvalidProduct) {
        }

        self::assertSame(['S', 'M'], $product->variants());

        $product->replaceVariants(['M', 'XL']);
        self::assertSame(['M', 'XL'], $product->variants());
    }

    public function testProductWithVariantsRequiresOneOfThem(): void
    {
        $product = Costs::bought(Product::create(TestWorkspace::get(), 'TS-01', 'T-shirt', Money::cents(2_000), TestProductType::get(), TestMoment::get(), ['Mousse', 'Fougère']), 800);

        $item = $product->sellable('Mousse');
        self::assertTrue($product->id()->equals($item->productId));
        self::assertSame('Mousse', $item->variant);
        self::assertSame(2_000, $item->sellingPrice->amount());
        self::assertSame(800, $item->buyingPrice->amount());
        self::assertSame('T-shirt — Mousse', $item->label());

        $this->expectExceptionObject(new VariantRequired('T-shirt'));
        $product->sellable(null);
    }

    public function testUnknownVariantIsRejected(): void
    {
        $product = Product::create(TestWorkspace::get(), 'TS-01', 'T-shirt', Money::cents(2_000), variants: ['Mousse'], type: TestProductType::get(), now: TestMoment::get());

        $this->expectException(InvalidProduct::class);
        $product->sellable('Lichen');
    }

    public function testUniqueProductAcceptsNoVariant(): void
    {
        $product = Product::create(TestWorkspace::get(), 'ART-01', 'Original painting', Money::cents(15_000), TestProductType::get(), TestMoment::get());

        self::assertNull($product->sellable(null)->variant);
        self::assertNull($product->sellable('  ')->variant);
        self::assertSame('Original painting', $product->sellable(null)->label());

        $this->expectException(InvalidProduct::class);
        $product->sellable('Blue');
    }

    public function testSellingPriceChangesAreKeptInTheHistory(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        $product->reprice(Money::cents(400), TestMoment::get());
        $product->reprice(Money::cents(450), TestMoment::get());

        self::assertSame([400, 450], array_map(static fn ($change): int => $change->price()->amount(), $product->priceHistory()));
    }

    public function testBuyingPriceStartsUnknownAndFollowsPurchases(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        self::assertTrue($product->buyingPrice()->isZero());

        $product->bought(Money::cents(90));

        self::assertSame(90, $product->buyingPrice()->amount());
    }

    public function testPastPricesCanBeRecordedAndTheLatestIsTheSellingPrice(): void
    {
        $now = new \DateTimeImmutable('2026-09-29 12:00');
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(500), TestProductType::get(), $now);

        $product->recordPrice(Money::cents(400), new \DateTimeImmutable('2026-07-01'), $now);

        self::assertSame(500, $product->sellingPrice()->amount());
        self::assertSame([400, 500], array_map(static fn ($change): int => $change->price()->amount(), $product->priceHistory()));
    }

    public function testPricesAreStampedWithTheMomentGiven(): void
    {
        $created = new \DateTimeImmutable('2026-03-01 09:00');
        $repriced = new \DateTimeImmutable('2026-04-02 10:00');
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(500), TestProductType::get(), $created);

        $product->reprice(Money::cents(600), $repriced);

        self::assertEquals([$created, $repriced], array_map(static fn ($change): \DateTimeImmutable => $change->since(), $product->priceHistory()));
    }

    public function testThePriceAtAMomentIsTheLatestEntryNotAfterIt(): void
    {
        $now = new \DateTimeImmutable('2026-10-01 12:00');
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(500), TestProductType::get(), $now);
        $product->recordPrice(Money::cents(300), new \DateTimeImmutable('2026-07-08'), $now);
        $product->recordPrice(Money::cents(400), new \DateTimeImmutable('2026-09-24'), $now);

        self::assertSame(300, $product->priceAt(new \DateTimeImmutable('2026-07-01'))->amount(), 'before the history: its first price');
        self::assertSame(300, $product->priceAt(new \DateTimeImmutable('2026-07-10 15:00'))->amount());
        self::assertSame(400, $product->priceAt(new \DateTimeImmutable('2026-09-24 10:00'))->amount());
        self::assertSame(500, $product->priceAt($now)->amount());
        self::assertSame(300, $product->sellableOn(null, null, new \DateTimeImmutable('2026-07-10'))->sellingPrice->amount());
    }

    public function testAmendingTheLatestPriceCorrectsTheSellingPriceWithoutANewEntry(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(9_999), TestProductType::get(), TestMoment::get());
        $now = new \DateTimeImmutable('2026-09-29 12:00');
        $current = $product->priceHistory()[0];

        $product->amendPrice($current->id(), Money::cents(400), new \DateTimeImmutable('2026-09-01'), $now);

        self::assertSame(400, $product->sellingPrice()->amount());
        self::assertCount(1, $product->priceHistory());
        self::assertEquals(new \DateTimeImmutable('2026-09-01'), $product->priceHistory()[0]->since());
    }

    public function testForgettingTheLatestPriceFallsBackToThePreviousOne(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $product->reprice(Money::cents(9_999), TestMoment::get());

        $product->forgetPrice($product->priceHistory()[1]->id());

        self::assertSame(400, $product->sellingPrice()->amount());
        $this->expectException(InvalidProduct::class);
        $product->forgetPrice($product->priceHistory()[0]->id());
    }

    public function testAPriceCannotBeDatedInTheFuture(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        $this->expectException(InvalidProduct::class);

        $product->recordPrice(Money::cents(500), new \DateTimeImmutable('2026-10-01'), new \DateTimeImmutable('2026-09-29'));
    }

    public function testAVariantGivenToAProductIsRegisteredOnItsTypeWhoseSpellingWins(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A4']);
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get(), ['a4']);

        $product->addVariant(' A3 ');

        self::assertSame(['A4', 'A3'], $product->variants());
        self::assertSame(['A4', 'A3'], $print->variants());
    }

    public function testVariantsAreUniqueCaseInsensitively(): void
    {
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), ProductType::create(TestWorkspace::get(), 'Print', 'PRI'), TestMoment::get(), ['A4']);

        $this->expectExceptionObject(new DuplicateVariant('a4'));
        $product->addVariant(' a4 ');
    }

    public function testVariantsAreFoundAndSoldCaseInsensitively(): void
    {
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), ProductType::create(TestWorkspace::get(), 'Print', 'PRI'), TestMoment::get(), ['A4']);

        self::assertTrue($product->hasVariant(' a4 '));
        self::assertSame('A4', $product->variantNamed('a4'));
        self::assertNull($product->variantNamed('A3'));
        self::assertSame('A4', $product->sellable(' a4 ')->variant);
    }

    public function testAClassifiedProductOffersItsVariantsToItsNewType(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $poster = ProductType::create(TestWorkspace::get(), 'Affiche', 'AFF');
        $poster->defineVariants(['A3']);
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get(), ['A4', 'A3']);

        $product->classify($poster);

        self::assertSame($poster, $product->type());
        self::assertSame(['A3', 'A4'], $poster->variants());
        self::assertSame(['A4', 'A3'], $print->variants(), 'the former type keeps its variants');
        self::assertSame('Affiche Forêt', $product->displayName());
    }

    public function testRenamingAVariantKeepsItsPlace(): void
    {
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), ProductType::create(TestWorkspace::get(), 'Print', 'PRI'), TestMoment::get(), ['A4', 'A3']);

        $product->renameVariant('a4', 'A4 portrait');

        self::assertSame(['A4 portrait', 'A3'], $product->variants());
    }

    public function testTheSoldItemCarriesTheProductType(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get());

        self::assertTrue($print->id()->equals($product->sellable(null)->typeId));
    }

    public function testAProductIsArchivedAndRestored(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STK-01', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        $product->archive(new \DateTimeImmutable('2026-09-30'));
        self::assertTrue($product->isArchived());
        self::assertTrue($product->isArchivedItself());

        $product->restore();
        self::assertFalse($product->isArchived());
    }

    public function testAProductOfATypeWithVariantsMustChooseOne(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A5', 'A4']);
        Product::create(TestWorkspace::get(), 'PRI-LAC', 'Lac', Money::cents(1_500), $print, TestMoment::get(), ['A4'])->assertVariantChosen();

        $this->expectException(VariantChoiceMissing::class);
        Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get())->assertVariantChosen();
    }

    public function testArchivedVariantsAreNotActive(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get(), ['A5', 'A4']);

        $print->archiveVariants(['A5']);

        self::assertSame(['A5', 'A4'], $product->variants());
        self::assertSame(['A4'], $product->activeVariants());
    }
}
