<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Shared;

use App\Domain\Shared\VariantLabel;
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

    public function testAnUnknownVariantIsNotOffered(): void
    {
        self::assertFalse(VariantLabel::offers(['A4'], 'A5'));
        self::assertFalse(VariantLabel::offers([], 'A4'));
    }

    public function testALabelIsTrimmedWhenWritten(): void
    {
        self::assertSame('Rouge', VariantLabel::clean('  Rouge '));
    }
}
