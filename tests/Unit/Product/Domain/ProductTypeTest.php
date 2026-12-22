<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\Exception\DuplicateTypeVariant;
use App\Product\Domain\Exception\EmptyTypeName;
use App\Product\Domain\Exception\InvalidTypeColor;
use App\Product\Domain\Exception\UnknownTypeVariant;
use App\Product\Domain\Product;
use App\Product\Domain\ProductType;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\EmptyVariant;
use App\Shared\Domain\Money;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductTypeTest extends TestCase
{
    /**
     * @return iterable<array{string, string}>
     */
    public static function codes(): iterable
    {
        yield ['Print', 'PRI'];
        yield ['T-shirt', 'TSH'];
        yield ['Épingle', 'EPI'];
        yield ['A', 'A'];
        yield ['!!', 'TYP'];
    }

    #[DataProvider('codes')]
    public function testCodeIsDerivedFromName(string $name, string $code): void
    {
        self::assertSame($code, ProductType::codeFor($name));
    }

    public function testNameIsRequired(): void
    {
        $this->expectException(EmptyTypeName::class);

        ProductType::create(TestWorkspace::get(), '  ', 'PRI');
    }

    public function testCodeCanBeChangedAndIsUppercased(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');

        $print->recode(' aff2 ');

        self::assertSame('AFF2', $print->code());
    }

    public function testColorIsNormalized(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI', ' #4F6D8F ');
        self::assertSame('#4f6d8f', $print->color());

        $print->recolor('#C29A2E');
        self::assertSame('#c29a2e', $print->color());
    }

    /**
     * @return iterable<array{string}>
     */
    public static function invalidColors(): iterable
    {
        yield [''];
        yield ['red'];
        yield ['#abc'];
        yield ['#12345g'];
    }

    #[DataProvider('invalidColors')]
    public function testColorMustBeHex(string $color): void
    {
        $this->expectException(InvalidTypeColor::class);

        ProductType::create(TestWorkspace::get(), 'Print', 'PRI')->recolor($color);
    }

    public function testPaletteColorsCycle(): void
    {
        self::assertSame(ProductType::PALETTE[0], ProductType::paletteColor(0));
        self::assertSame(ProductType::PALETTE[1], ProductType::paletteColor(\count(ProductType::PALETTE) + 1));
    }

    public function testTypedProductIsDisplayedAsTypeThenName(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $product = Product::create(TestWorkspace::get(), 'PRI-FORET', 'Forêt', Money::cents(1_500), variants: ['A4'], type: $print, now: TestMoment::get());

        self::assertSame('Print Forêt', $product->displayName());
        self::assertSame('Print Forêt', $product->sellable('A4')->productName);
        self::assertSame('Print Forêt — A4', $product->sellable('A4')->label());

        $print->rename('Affiche');
        self::assertSame('Affiche Forêt', $product->displayName());

        $print->prefixNames(false);
        self::assertSame('Forêt', $product->displayName());
    }

    public function testVariantsAreEmptyAndNamesPrefixedByDefault(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');

        self::assertSame([], $print->variants());
        self::assertTrue($print->prefixesNames());
        self::assertSame('Print Forêt', $print->nameProduct('Forêt'));

        $print->prefixNames(false);
        self::assertFalse($print->prefixesNames());
        self::assertSame('Forêt', $print->nameProduct('Forêt'));
    }

    public function testAnOfferedVariantIsReusedCaseInsensitivelyWithTheTypeSpelling(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');

        self::assertSame('A3', $print->offerVariant(' A3 '));
        self::assertSame('A3', $print->offerVariant('a3'));
        self::assertSame(['A3', 'A4'], $print->offerVariants(['a3', 'A4', ' ', 'a4']));
        self::assertSame(['A3', 'A4'], $print->variants());
    }

    /**
     * @return iterable<string, array{list<string>, \Closure(ProductType): mixed, DomainException}>
     */
    public static function refusedVariantChanges(): iterable
    {
        yield 'a duplicate variant' => [['A3', 'A4'], static fn (ProductType $print) => $print->defineVariants(['A4', 'a4']), new DuplicateTypeVariant('a4')];
        yield 'an empty variant' => [[], static fn (ProductType $print) => $print->defineVariants(['A4', '  ']), new EmptyVariant()];
        yield 'a rename onto another variant' => [['A4', 'A3'], static fn (ProductType $print) => $print->renameVariant('A4', ' a3 '), new DuplicateTypeVariant('a3')];
    }

    /**
     * @param list<string>                 $variants
     * @param \Closure(ProductType): mixed $change
     */
    #[DataProvider('refusedVariantChanges')]
    public function testARefusedChangeLeavesTheVariantsAsTheyWere(array $variants, \Closure $change, DomainException $refusal): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants($variants);

        DomainExceptions::assertThrown($refusal, static fn () => $change($print));

        self::assertSame($variants, $print->variants());
    }

    public function testRenamingAVariantKeepsItsPlaceAndReturnsTheFormerSpelling(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A4', 'A3']);

        self::assertSame('A4', $print->renameVariant('a4', ' A4 portrait '));
        self::assertSame(['A4 portrait', 'A3'], $print->variants());

        self::assertSame('A3', $print->renameVariant('A3', 'a3'));
        self::assertSame(['A4 portrait', 'a3'], $print->variants());
    }

    public function testRenamingAnUnknownVariantIsRefused(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A4']);

        DomainExceptions::assertThrown(new UnknownTypeVariant('Print', 'A5'), static fn () => $print->renameVariant('A5', 'A6'));
    }

    public function testVariantsCanBeArchivedAndStayArchivedWhenRenamed(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A5', 'A4', 'A3']);

        $print->archiveVariants([' a5 ', 'A5']);
        $print->renameVariant('A5', 'Petit');

        self::assertSame(['Petit'], $print->archivedVariants());
        self::assertSame(['A4', 'A3'], $print->activeVariants());
        self::assertTrue($print->isVariantArchived('petit'));
    }

    public function testOnlyItsOwnVariantsCanBeArchivedAndRemovedOnesAreForgotten(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A5', 'A4']);
        $print->archiveVariants(['A5']);

        $print->defineVariants(['A4']);
        self::assertSame([], $print->archivedVariants());

        $this->expectException(UnknownTypeVariant::class);
        $print->archiveVariants(['A0']);
    }

    public function testATypeIsArchivedWithItsProductsAndRestored(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), $print, TestMoment::get());

        $print->archive(new \DateTimeImmutable('2026-09-30'));
        self::assertTrue($print->isArchived());
        self::assertTrue($product->isArchived());
        self::assertFalse($product->isArchivedItself());

        $print->restore();
        self::assertFalse($product->isArchived());
    }
}
