<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Domain;

use App\Design\Domain\DesignVariants;
use App\Design\Domain\Exception\DuplicateDesignVariant;
use App\Design\Domain\Exception\UnknownDesignVariant;
use App\Shared\Domain\Exception\EmptyVariant;
use App\Tests\Support\DomainExceptions;
use PHPUnit\Framework\TestCase;

final class DesignVariantsTest extends TestCase
{
    public function testDeclaredVariantsAreUniqueIgnoringCaseAndNotEmpty(): void
    {
        $variants = DesignVariants::none()->with(' Vert ');

        DomainExceptions::assertThrown(new DuplicateDesignVariant('VERT'), static fn () => $variants->with('VERT'));
        DomainExceptions::assertThrown(new EmptyVariant(), static fn () => $variants->with('  '));

        self::assertSame(['Vert'], $variants->labels());
        self::assertSame(['Vert', 'Or'], $variants->joinedBy(['vert', 'Or', 'or'])->labels());
    }

    public function testAVariantIsRenamedArchivedAndRemoved(): void
    {
        $variants = DesignVariants::none()->with('Vert')->with('Rouge')->archiving('rouge', true)->archiving('Or', true);
        self::assertSame([['Vert', 'Rouge'], ['Rouge'], ['Vert']], [$variants->labels(), $variants->archivedLabels(), $variants->activeLabels()]);

        $renamed = $variants->renamed('ROUGE', ' Brique ')->renamed('Vert', 'vert');
        self::assertSame([['vert', 'Brique'], ['Brique']], [$renamed->labels(), $renamed->archivedLabels()]);
        DomainExceptions::assertThrown(new DuplicateDesignVariant('brique'), static fn () => $renamed->renamed('vert', 'brique'));
        self::assertSame([], $renamed->archiving('Brique', false)->archivedLabels());
        self::assertSame([['vert'], []], [$renamed->without('BRIQUE')->labels(), $renamed->without('BRIQUE')->archivedLabels()]);
        self::assertSame('Brique', $renamed->known(' brique ', 'Forêt'));
        DomainExceptions::assertThrown(new UnknownDesignVariant('Forêt', 'Or'), static fn () => $renamed->known(' Or ', 'Forêt'));
    }
}
