<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Domain;

use App\Design\Domain\Design;
use App\Design\Domain\DesignVariants;
use App\Design\Domain\Exception\DuplicateDesignVariant;
use App\Design\Domain\Exception\UnknownDesignVariant;
use App\Design\Domain\Format;
use App\Product\Domain\Category;
use App\Shared\Domain\Exception\EmptyVariant;
use App\Shared\Domain\Money;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class DesignVariantsTest extends TestCase
{
    private Format $glossy;

    protected function setUp(): void
    {
        $this->glossy = Format::create(TestWorkspace::get(), 'Sticker brillant', Category::create(TestWorkspace::get(), 'Sticker', 'STI'), Money::cents(400));
    }

    public function testDeclaredVariantsAreUniqueIgnoringCaseAndNotEmpty(): void
    {
        $variants = DesignVariants::none()->with(' Vert ');

        DomainExceptions::assertThrown(new DuplicateDesignVariant('VERT'), static fn () => $variants->with('VERT'));
        DomainExceptions::assertThrown(new EmptyVariant(), static fn () => $variants->with('  '));

        self::assertSame(['Vert'], $variants->labels());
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

    public function testAnAdoptedProductAddsOnlyItsNewVariants(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->declareVariants(DesignVariants::none()->with('Vert'));
        $productId = new Ulid();

        $design->adopt($this->glossy, $productId, 'Forêt', Money::cents(450), ['vert', 'Or'], new \DateTimeImmutable());

        self::assertSame(['Vert', 'Or'], $design->variants()->labels());
        self::assertSame('Or', $design->variants()->find('OR'));
        self::assertSame([$productId], $design->productIds());
    }
}
