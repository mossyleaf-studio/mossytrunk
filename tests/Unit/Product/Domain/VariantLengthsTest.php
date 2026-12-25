<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\Exception\VariantLabelTooLong;
use App\Product\Domain\Exception\VariantTooLong;
use App\Product\Domain\Product;
use App\Product\Domain\VariantLengths;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantSide;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class VariantLengthsTest extends TestCase
{
    public function testEachNewPartHoldsOneHundredCharactersUnlessAlreadyKept(): void
    {
        $part = str_repeat('é', 100);
        $long = str_repeat('é', 101);
        VariantLengths::assertFit([$part.' · '.$part, '  '.$part.'  ', 'A4 · '.$long, $long], ['A4 · '.$long]);

        $this->expectException(VariantTooLong::class);
        VariantLengths::assertFit(['A4 · '.$long], ['A4']);
    }

    public function testAWholeLabelHoldsTwoHundredAndFiftyFiveCharactersEvenWhenKept(): void
    {
        VariantLengths::assertStorable([str_repeat('é', 255)]);
        $long = str_repeat('é', 256);

        $this->expectException(VariantLabelTooLong::class);
        VariantLengths::assertFit([$long], [$long]);
    }

    public function testAProductNeitherAddsNorWritesByARenameALabelLongerThan255Characters(): void
    {
        $product = Product::create(TestWorkspace::get(), 'TS-01', 'T-shirt', Money::cents(2_000), TestCategory::get(), TestMoment::get(), ['A4 · '.str_repeat('x', 250)]);

        DomainExceptions::assertThrown(new VariantLabelTooLong(), static fn () => $product->addVariant(str_repeat('y', 256)));
        DomainExceptions::assertThrown(new VariantLabelTooLong(), static fn () => $product->renameVariant('A4', 'A4x', VariantSide::Format));
    }
}
