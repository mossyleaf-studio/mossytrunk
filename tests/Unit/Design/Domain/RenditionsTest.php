<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Domain;

use App\Design\Domain\Design;
use App\Design\Domain\Format;
use App\Design\Domain\Rendition;
use App\Design\Domain\Renditions;
use App\Product\Domain\Category;
use App\Product\Domain\Exception\DuplicateVariant;
use App\Shared\Domain\Exception\EmptyVariant;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;

final class RenditionsTest extends TestCase
{
    private Design $design;
    private Format $print;

    protected function setUp(): void
    {
        $this->design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $this->print = Format::create(TestWorkspace::get(), 'Tirage', Category::create(TestWorkspace::get(), 'Print', 'PRI'), Money::cents(1_200));
    }

    public function testNoRenditionIsNeverComplete(): void
    {
        self::assertFalse(Renditions::of(new ArrayCollection())->isComplete());
    }

    public function testAPendingRenditionKeepsTheSetIncomplete(): void
    {
        $renditions = Renditions::of(new ArrayCollection([new Rendition($this->design, $this->print, TestMoment::get())]));

        self::assertFalse($renditions->isComplete());
        self::assertFalse($renditions->hasProducts());
    }

    public function testRenamingAVariantRefusesAnEmptyLabelAndAnExistingOne(): void
    {
        $rendition = new Rendition($this->design, $this->print, TestMoment::get());
        $rendition->adjust('Print Forêt', Money::cents(1_200), ['Blue', 'Red']);

        $rendition->renameVariant('Blue', 'blue');
        $rendition->renameVariant('Red', ' Navy ');
        self::assertSame(['blue', 'Navy'], $rendition->variants());
        $this->expectException(DuplicateVariant::class);
        $rendition->renameVariant('Navy', ' BLUE ');
    }

    public function testAdjustingCleansVariantsAndRefusesDuplicatesAndEmptyOnes(): void
    {
        $rendition = new Rendition($this->design, $this->print, TestMoment::get());
        $rendition->adjust('Print Forêt', Money::cents(1_200), [' Blue ', 'Red']);
        self::assertSame(['Blue', 'Red'], $rendition->variants());

        try {
            $rendition->adjust('Print Forêt', Money::cents(1_200), ['Blue', 'blue']);
            self::fail('a duplicate label was accepted');
        } catch (DuplicateVariant) {
            self::assertSame(['Blue', 'Red'], $rendition->variants());
        }
        $this->expectException(EmptyVariant::class);
        $rendition->adjust('Print Forêt', Money::cents(1_200), ['Blue', ' ']);
    }
}
