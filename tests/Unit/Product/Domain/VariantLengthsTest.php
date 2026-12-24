<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\Exception\VariantTooLong;
use App\Product\Domain\VariantLengths;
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
}
