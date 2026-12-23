<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Application;

use App\Product\Application\CategoryFormats;
use App\Product\Application\OfferedVariants;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class OfferedVariantsTest extends TestCase
{
    public function testAVariantGivenToAProductIsRegisteredOnItsCategoryWhoseSpellingWins(): void
    {
        $print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A4']);
        $offered = $this->offered();
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get(), $print->spellSold(['a4']));

        $offered->add($product, ' A3 ');

        self::assertSame(['A4', 'A3'], $product->variants());
        self::assertSame(['A4', 'A3'], $print->variants());
    }

    public function testAnImportedCombinationStaysOffTheCategory(): void
    {
        $print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A4']);
        $offered = $this->offered();
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get());

        self::assertSame('A4 · vert', $offered->add($product, 'a4 · vert'));
        self::assertSame('Z9 - vert', $offered->add($product, 'Z9 · vert'));
        self::assertSame(['A4'], $print->variants());
    }

    public function testAnImportedLabelWithSeveralSeparatorsIsKeptAsOneVariant(): void
    {
        $print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['Mat']);
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get());

        self::assertSame('Mat · Rouge - 10cm', $this->offered()->add($product, 'mat · Rouge · 10cm'));
    }

    public function testAnImportedLabelAlreadyKeptIsFoundAgain(): void
    {
        $print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $offered = $this->offered();
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get());

        $offered->add($product, 'Mat · Rouge');

        self::assertSame('Mat - Rouge', $offered->add($product, 'Mat · Rouge'));
        self::assertSame(['Mat - Rouge'], $product->variants());
    }

    public function testAMovedFormatIsOfferedToTheTargetCategoryButNotATypedVariant(): void
    {
        $print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A4']);
        $poster = Category::create(TestWorkspace::get(), 'Affiche', 'AFF');
        $offered = $this->offered();
        $product = Product::create(TestWorkspace::get(), 'AFF-FOR', 'Forêt', Money::cents(1_500), $poster, TestMoment::get());

        $offered->carry($print, $product, 'A4');
        $offered->carry($print, $product, 'vert');

        self::assertSame(['A4', 'vert'], $product->variants());
        self::assertSame(['A4'], $poster->variants());
    }

    public function testAClassifiedProductOffersItsFormatsToItsNewCategory(): void
    {
        $print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $poster = Category::create(TestWorkspace::get(), 'Affiche', 'AFF');
        $poster->defineVariants(['A3']);
        $print->defineVariants(['A4', 'A3']);
        $offered = $this->offered();
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get(), ['A4 · vert', 'A3', 'bleu']);

        $offered->classify($product, $poster);

        self::assertSame($poster, $product->category());
        self::assertSame(['A3', 'A4'], $poster->variants());
        self::assertSame(['A4', 'A3'], $print->variants(), 'the former type keeps its variants');
    }

    private function offered(): OfferedVariants
    {
        return new OfferedVariants(new CategoryFormats(self::createStub(ProductRepository::class), new MockClock()));
    }
}
