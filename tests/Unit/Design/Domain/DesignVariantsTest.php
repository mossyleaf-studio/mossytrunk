<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Domain;

use App\Design\Domain\Design;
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

    public function testADesignDeclaresUniqueVariantsIgnoringCase(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());

        $design->addVariant(' Vert ');
        DomainExceptions::assertThrown(new DuplicateDesignVariant('VERT'), static fn () => $design->addVariant('VERT'));
        DomainExceptions::assertThrown(new EmptyVariant(), static fn () => $design->addVariant('  '));

        self::assertSame(['Vert'], $design->variants()->labels());
    }

    public function testAVariantIsRenamedArchivedAndRemoved(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->addVariant('Vert');
        $design->addVariant('Rouge');

        $design->archiveVariant('rouge', true);
        self::assertSame([['Vert', 'Rouge'], ['Rouge'], ['Vert']], [$design->variants()->labels(), $design->variants()->archivedLabels(), $design->variants()->activeLabels()]);
        $design->renameVariant('ROUGE', ' Brique ');
        self::assertSame([['Vert', 'Brique'], ['Brique']], [$design->variants()->labels(), $design->variants()->archivedLabels()]);
        $design->renameVariant('Vert', 'vert');
        DomainExceptions::assertThrown(new DuplicateDesignVariant('brique'), static fn () => $design->renameVariant('vert', 'brique'));
        $design->archiveVariant('Brique', false);
        self::assertSame([], $design->variants()->archivedLabels());
        $design->archiveVariant('Brique', true);
        $design->removeVariant('BRIQUE');
        self::assertSame([['vert'], []], [$design->variants()->labels(), $design->variants()->archivedLabels()]);
        DomainExceptions::assertThrown(new UnknownDesignVariant('Forêt', 'Brique'), static fn () => $design->removeVariant(' Brique '));
        DomainExceptions::assertThrown(new UnknownDesignVariant('Forêt', 'Or'), static fn () => $design->archiveVariant('Or', true));
        DomainExceptions::assertThrown(new UnknownDesignVariant('Forêt', 'Or'), static fn () => $design->renameVariant('Or', 'Argent'));
    }

    public function testAnAdoptedProductAddsOnlyItsNewVariants(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->addVariant('Vert');
        $productId = new Ulid();

        $design->adopt($this->glossy, $productId, 'Forêt', Money::cents(450), ['vert', 'Or'], new \DateTimeImmutable());

        self::assertSame(['Vert', 'Or'], $design->variants()->labels());
        self::assertSame('Or', $design->variants()->find('OR'));
        self::assertSame([$productId], $design->productIds());
    }
}
