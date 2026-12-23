<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Application;

use App\Design\Application\ProductDesigns;
use App\Design\Domain\DesignRepository;
use App\Product\Application\OfferedVariants;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class OfferedVariantsTest extends TestCase
{
    public function testAVariantGivenToAProductIsRegisteredOnItsCategoryWhoseSpellingWins(): void
    {
        $print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A4']);
        $offered = new OfferedVariants(new ProductDesigns(self::createStub(DesignRepository::class)));
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get(), $offered->offer($print, ['a4']));

        $offered->add($product, ' A3 ');

        self::assertSame(['A4', 'A3'], $product->variants());
        self::assertSame(['A4', 'A3'], $print->variants());
    }

    public function testAClassifiedProductOffersItsVariantsToItsNewCategory(): void
    {
        $print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $poster = Category::create(TestWorkspace::get(), 'Affiche', 'AFF');
        $poster->defineVariants(['A3']);
        $offered = new OfferedVariants(new ProductDesigns(self::createStub(DesignRepository::class)));
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get(), $offered->offer($print, ['A4', 'A3']));

        $offered->classify($product, $poster);

        self::assertSame($poster, $product->category());
        self::assertSame(['A3', 'A4'], $poster->variants());
        self::assertSame(['A4', 'A3'], $print->variants(), 'the former type keeps its variants');
    }
}
