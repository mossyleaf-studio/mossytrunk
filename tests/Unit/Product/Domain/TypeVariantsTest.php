<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\Exception\DuplicateTypeVariant;
use App\Product\Domain\Exception\UnknownTypeVariant;
use App\Product\Domain\TypeVariants;
use App\Shared\Domain\Exception\EmptyVariant;
use App\Tests\Support\DomainExceptions;
use PHPUnit\Framework\TestCase;

final class TypeVariantsTest extends TestCase
{
    public function testOfferingAddsAMissingLabelAndKeepsTheOriginalUntouched(): void
    {
        $variants = TypeVariants::of(['A4'], []);

        self::assertSame(['A4', 'A3'], $variants->offering(' A3 ')->labels());
        self::assertSame(['A4'], $variants->labels());
    }

    public function testOfferingAnExistingLabelChangesNothingAndSpellingFollowsTheType(): void
    {
        $variants = TypeVariants::of(['A4'], []);

        self::assertSame(['A4'], $variants->offering(' a4 ')->labels());
        self::assertSame('A4', $variants->spellingOf(' a4 '));
        self::assertSame('A3', $variants->spellingOf(' A3 '));
    }

    public function testAnEmptyLabelIsRefused(): void
    {
        $this->expectException(EmptyVariant::class);
        TypeVariants::of([], [])->offering('  ');
    }

    public function testDefiningReplacesTheLabelsInOrderAndForgetsRemovedArchivedOnes(): void
    {
        $defined = TypeVariants::of(['A5', 'A4'], ['A5'])->defining(['A3', ' A4 ']);

        self::assertSame(['A3', 'A4'], $defined->labels());
        self::assertSame([], $defined->archivedLabels());
        self::assertSame(['A5'], TypeVariants::of(['A5', 'A4'], ['A5'])->defining(['A5'])->archivedLabels());
    }

    public function testDefiningRefusesDuplicatesAndEmptyLabels(): void
    {
        $variants = TypeVariants::of([], []);

        DomainExceptions::assertThrown(new DuplicateTypeVariant('a4'), static fn () => $variants->defining(['A4', 'a4']));
        DomainExceptions::assertThrown(new EmptyVariant(), static fn () => $variants->defining(['A4', ' ']));
    }

    public function testArchivingKeepsTheTypeSpellingAndIgnoresRepeats(): void
    {
        $archived = TypeVariants::of(['A5', 'A4', 'A3'], ['A3'])->archiving([' a5 ', 'A5'], 'Print');

        self::assertSame(['A5'], $archived->archivedLabels());
        self::assertSame(['A4', 'A3'], $archived->activeLabels());
        self::assertTrue($archived->isArchived('a5'));
        self::assertFalse($archived->isArchived('A4'));
    }

    public function testOnlyKnownLabelsCanBeArchived(): void
    {
        $variants = TypeVariants::of(['A4'], []);

        DomainExceptions::assertThrown(new UnknownTypeVariant('Print', 'A5'), static fn () => $variants->archiving([' A5 '], 'Print'));
    }

    public function testRenamingKeepsThePlaceAndTheArchivedState(): void
    {
        $renamed = TypeVariants::of(['A5', 'A4'], ['A5'])->renaming('A5', ' Petit ');

        self::assertSame(['Petit', 'A4'], $renamed->labels());
        self::assertSame(['Petit'], $renamed->archivedLabels());
    }

    public function testRenamingOntoAnotherLabelIsRefusedButOntoItselfIsAllowed(): void
    {
        $variants = TypeVariants::of(['A4', 'A3'], []);

        self::assertSame(['a4', 'A3'], $variants->renaming('A4', 'a4')->labels());
        DomainExceptions::assertThrown(new DuplicateTypeVariant('a3'), static fn () => $variants->renaming('A4', ' a3 '));
    }

    public function testNamedFindsALabelIgnoringCase(): void
    {
        self::assertSame('A4', TypeVariants::of(['A4'], [])->named(' a4 '));
        self::assertNull(TypeVariants::of(['A4'], [])->named('A3'));
    }
}
