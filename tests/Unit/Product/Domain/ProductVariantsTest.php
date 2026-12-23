<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\Category;
use App\Product\Domain\Exception\DuplicateVariant;
use App\Product\Domain\Exception\ProductHasNoVariants;
use App\Product\Domain\Exception\UnknownVariant;
use App\Product\Domain\Exception\VariantChoiceMissing;
use App\Product\Domain\Exception\VariantRequired;
use App\Product\Domain\ProductVariants;
use App\Shared\Domain\Exception\EmptyVariant;
use App\Shared\Domain\VariantSide;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class ProductVariantsTest extends TestCase
{
    public function testAddingKeepsTheOriginalUntouchedAndRefusesDuplicates(): void
    {
        $variants = ProductVariants::of(['A4']);

        self::assertSame(['A4', 'A3'], $variants->with(' A3 ')->labels());
        self::assertSame(['A4'], $variants->labels());
        $this->expectExceptionObject(new DuplicateVariant('a4'));
        $variants->with(' a4 ');
    }

    public function testAnEmptyLabelIsRefused(): void
    {
        $this->expectException(EmptyVariant::class);
        ProductVariants::of([])->with('  ');
    }

    public function testRemovingAndRenamingIgnoreCaseAndKeepThePlace(): void
    {
        $variants = ProductVariants::of(['A4', 'A3', 'A2']);

        self::assertSame(['A4', 'A2'], $variants->without(' a3 ')->labels());
        self::assertSame(['A4 portrait', 'A3', 'A2'], $variants->renamed('a4', 'A4 portrait', VariantSide::Option)->labels());
    }

    public function testRenamingRefusesAnEmptyLabelAndAnExistingOne(): void
    {
        $variants = ProductVariants::of(['Blue', 'Red']);

        self::assertSame(['blue', 'Red'], $variants->renamed('Blue', 'blue', VariantSide::Option)->labels());
        self::assertSame(['Blue', 'Red'], $variants->renamed('Blue', 'Blue', VariantSide::Option)->labels());
        self::assertSame(['Blue', 'Red'], $variants->renamed('Green', 'blue', VariantSide::Option)->labels());
        self::assertSame(['Navy', 'Red'], $variants->renamed('Blue', ' Navy ', VariantSide::Option)->labels());
        try {
            $variants->renamed('Red', ' blue ', VariantSide::Option);
            self::fail('a duplicate label was accepted');
        } catch (DuplicateVariant $refused) {
            self::assertSame((new DuplicateVariant('blue'))->getMessage(), $refused->getMessage());
        }
        $this->expectException(EmptyVariant::class);
        $variants->renamed('Red', '  ', VariantSide::Option);
    }

    public function testReplacingStartsOverAndRefusesDuplicates(): void
    {
        $variants = ProductVariants::of(['S', 'M']);

        self::assertSame(['M', 'XL'], $variants->replacedBy(['M', 'XL'])->labels());
        $this->expectException(DuplicateVariant::class);
        $variants->replacedBy(['L', 'l']);
    }

    public function testReading(): void
    {
        $variants = ProductVariants::of(['A4']);

        self::assertTrue($variants->any());
        self::assertFalse(ProductVariants::of([])->any());
        self::assertSame('A4', $variants->named('a4'));
        self::assertNull($variants->named('A3'));
        self::assertTrue($variants->offers(' a4 '));
        self::assertFalse($variants->offers(null));
        self::assertTrue(ProductVariants::of([])->offers(null));
    }

    public function testActiveVariantsLeaveOutTheOnesArchivedOnTheCategory(): void
    {
        $category = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $category->defineVariants(['A4', 'A3']);
        $category->archiveVariants(['A3']);

        self::assertSame(['A4'], ProductVariants::of(['A4', 'A3'])->activeIn($category));
    }

    public function testChoosingAVariant(): void
    {
        $variants = ProductVariants::of(['A4']);

        self::assertSame('A4', $variants->chosen(' a4 ', 'Forêt'));
        self::assertNull(ProductVariants::of([])->chosen(null, 'Forêt'));
        foreach ([[$variants, null, VariantRequired::class], [$variants, 'A3', UnknownVariant::class], [ProductVariants::of([]), 'A4', ProductHasNoVariants::class]] as [$set, $choice, $exception]) {
            try {
                $set->chosen($choice, 'Forêt');
                self::fail('Choice accepted');
            } catch (\Throwable $thrown) {
                self::assertInstanceOf($exception, $thrown);
            }
        }
    }

    public function testACategoryWithVariantsNeedsOneChosen(): void
    {
        $category = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        ProductVariants::of([])->assertChosenAmong($category, 'Forêt');
        $category->defineVariants(['A4']);
        ProductVariants::of(['A4'])->assertChosenAmong($category, 'Forêt');

        $this->expectException(VariantChoiceMissing::class);
        ProductVariants::of([])->assertChosenAmong($category, 'Forêt');
    }
}
