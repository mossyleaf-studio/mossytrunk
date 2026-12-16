<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Application;

use App\Product\Application\OfferedVariants;
use App\Product\Domain\Product;
use App\Product\Domain\ProductType;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class OfferedVariantsTest extends TestCase
{
    public function testAVariantGivenToAProductIsRegisteredOnItsTypeWhoseSpellingWins(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A4']);
        $offered = new OfferedVariants();
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get(), $offered->offer($print, ['a4']));

        $offered->add($product, ' A3 ');

        self::assertSame(['A4', 'A3'], $product->variants());
        self::assertSame(['A4', 'A3'], $print->variants());
    }

    public function testAClassifiedProductOffersItsVariantsToItsNewType(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $poster = ProductType::create(TestWorkspace::get(), 'Affiche', 'AFF');
        $poster->defineVariants(['A3']);
        $offered = new OfferedVariants();
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get(), $offered->offer($print, ['A4', 'A3']));

        $offered->classify($product, $poster);

        self::assertSame($poster, $product->type());
        self::assertSame(['A3', 'A4'], $poster->variants());
        self::assertSame(['A4', 'A3'], $print->variants(), 'the former type keeps its variants');
    }
}
