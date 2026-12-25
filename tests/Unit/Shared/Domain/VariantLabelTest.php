<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Exception\VariantControlCharacter;
use App\Shared\Domain\Exception\VariantSeparatorRefused;
use App\Shared\Domain\VariantLabel;
use App\Shared\Domain\VariantRenaming;
use App\Shared\Domain\VariantSide;
use PHPUnit\Framework\TestCase;

final class VariantLabelTest extends TestCase
{
    public function testWithoutVariantAProductIsOfferedOnlyWhenItHasNone(): void
    {
        self::assertTrue(VariantLabel::offers([], null));
        self::assertFalse(VariantLabel::offers(['A4'], null));
    }

    public function testAVariantIsOfferedIgnoringCaseAndOuterSpaces(): void
    {
        self::assertTrue(VariantLabel::offers(['A4', 'A3'], 'A4'));
        self::assertTrue(VariantLabel::offers(['A4', 'A3'], 'a4'));
        self::assertTrue(VariantLabel::offers(['A4', 'A3'], '  A3 '));
    }

    public function testAnAccentedVariantIsOfferedIgnoringCase(): void
    {
        self::assertTrue(VariantLabel::offers(['Édition dorée'], 'édition DORÉE'));
        self::assertTrue(VariantLabel::offers(['édition DORÉE'], 'Édition dorée'));
    }

    public function testAnUnknownVariantIsNotOffered(): void
    {
        self::assertFalse(VariantLabel::offers(['A4'], 'A5'));
        self::assertFalse(VariantLabel::offers([], 'A4'));
    }

    public function testALabelIsTrimmedWhenWritten(): void
    {
        self::assertSame('Rouge', VariantLabel::clean('  Rouge '));
    }

    public function testALabelHoldsNoControlCharacterInsideIt(): void
    {
        self::assertSame('Été 👩‍🎨', VariantLabel::clean(" \t\n\0Été 👩‍🎨\r\n\0 "));
        foreach (["n\0ul", "a\tb", "a\nb", "a\x7Fb", "a\u{85}b"] as $label) {
            try {
                VariantLabel::part($label);
                self::fail(sprintf('%s was accepted', json_encode($label)));
            } catch (VariantControlCharacter) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testACombinationIsOneLabelComposedAndSplit(): void
    {
        self::assertSame('15x15 · vert', VariantLabel::compose(' 15x15 ', 'vert'));
        self::assertSame(['15x15', 'vert'], VariantLabel::split('15x15 · vert', []));
        self::assertSame(['A4', null], VariantLabel::split('A4', ['a4']));
        self::assertSame([null, 'vert'], VariantLabel::split('vert', ['A4']));
        self::assertSame('A4 - mat', VariantLabel::plain('A4 · mat'));
        self::assertSame(['A4'], VariantLabel::formatsOf(['A4 · vert', 'A4 · rouge', 'bleu'], ['A4']));
    }

    public function testANewPartCannotHoldTheSeparator(): void
    {
        $this->expectExceptionObject(new VariantSeparatorRefused('a · b'));
        VariantLabel::part(' a · b ');
    }

    public function testASoldLabelTakesTheSpellingOfItsFormat(): void
    {
        self::assertSame('A4 · vert', VariantLabel::sold('a4 · vert ', ['A4']));
        self::assertSame('A4', VariantLabel::sold('a4', ['A4']));
        self::assertSame('bleu', VariantLabel::sold(' bleu ', ['A4']));
        foreach (['Z9 · vert', 'A4 · vert · mat'] as $refused) {
            try {
                VariantLabel::sold($refused, ['A4']);
                self::fail($refused.' was accepted');
            } catch (VariantSeparatorRefused) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAFormatAndAPartAreFoundInACombination(): void
    {
        self::assertTrue(VariantLabel::hasFormat('15x15 · Vert', '15X15'));
        self::assertFalse(VariantLabel::hasFormat('15x15 · vert', '15x1'));
        self::assertFalse(VariantLabel::hasFormat('15x15 · vert', 'vert'));
        self::assertTrue(VariantLabel::contains('15x15 · vert', 'Vert', []));
        self::assertSame('15x15', VariantLabel::held(['15x15 · vert'], '15X15'));
        self::assertNull(VariantLabel::held(['15x15 · vert'], 'vert'));
        self::assertSame(['Carré · vert', 'Carré', '8x8 · 15x15'], VariantRenaming::renamed(['15x15 · vert', '15x15', '8x8 · 15x15'], '15X15', 'Carré', VariantSide::Format));
    }

    public function testRenamingOneSideLeavesTheOtherAlone(): void
    {
        self::assertSame(['petit · mat', 'satin · brillant'], VariantRenaming::renamed(['petit · mat', 'mat · brillant'], 'mat', 'satin', VariantSide::Format));
        self::assertSame(['petit · satin', 'mat · brillant'], VariantRenaming::renamed(['petit · mat', 'mat · brillant'], 'mat', 'satin', VariantSide::Option));
    }

    public function testRenamingAPartRenamesItInCombinations(): void
    {
        self::assertSame(['brique', '15x15 · brique', '8x8 · vert'], VariantRenaming::renamed(['Rouge', '15x15 · rouge', '8x8 · vert'], 'rouge', 'brique', VariantSide::Option));
    }

    public function testALabelAnswersToEachFormatThatOpensItWhateverItsCaseAccentsOrSpaces(): void
    {
        self::assertSame(['écru', 'écru · mat', 'écru · mat · 2'], VariantLabel::formatKeys('Écru · MAT · 2'));
        self::assertSame('écru', VariantLabel::formatKey(' ÉCRU '));
    }
}
