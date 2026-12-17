<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Domain;

use App\Design\Domain\Declination;
use App\Design\Domain\Declinations;
use App\Design\Domain\Design;
use App\Design\Domain\Exception\AlreadyDeclined;
use App\Design\Domain\Gabarit;
use App\Product\Domain\Exception\DuplicateVariant;
use App\Product\Domain\ProductType;
use App\Shared\Domain\Exception\EmptyVariant;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class DeclinationsTest extends TestCase
{
    private Design $design;
    private Gabarit $print;

    protected function setUp(): void
    {
        $this->design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $this->print = Gabarit::create(TestWorkspace::get(), 'Tirage', ProductType::create(TestWorkspace::get(), 'Print', 'PRI'), Money::cents(1_200));
    }

    public function testNoDeclinationIsNeverComplete(): void
    {
        self::assertFalse(Declinations::of(new ArrayCollection())->isComplete());
    }

    public function testAPendingDeclinationKeepsTheSetIncomplete(): void
    {
        $declinations = Declinations::of(new ArrayCollection([new Declination($this->design, $this->print, TestMoment::get())]));

        self::assertFalse($declinations->isComplete());
        self::assertFalse($declinations->hasProducts());
    }

    public function testASetOfProducedDeclinationsIsComplete(): void
    {
        $declination = new Declination($this->design, $this->print, TestMoment::get());
        $declination->adopt(new Ulid(), 'Print Forêt', Money::cents(1_200), []);
        $declinations = Declinations::of(new ArrayCollection([$declination]));

        self::assertTrue($declinations->isComplete());
        self::assertTrue($declinations->hasProducts());
        self::assertSame([], $declinations->pending());
    }

    public function testAGabaritIsDeclinedOnce(): void
    {
        $declinations = Declinations::of(new ArrayCollection([new Declination($this->design, $this->print, TestMoment::get())]));

        $this->expectException(AlreadyDeclined::class);

        $declinations->assertNotDeclinedOn($this->print);
    }

    public function testAnUnknownDeclinationIsNotFound(): void
    {
        $this->expectException(NotFound::class);

        Declinations::of(new ArrayCollection())->remove(new Ulid());
    }

    public function testRemovingADeclinationDropsItFromTheCollection(): void
    {
        $declination = new Declination($this->design, $this->print, TestMoment::get());
        $items = new ArrayCollection([$declination]);

        Declinations::of($items)->remove($declination->id());

        self::assertCount(0, $items);
    }

    public function testRenamingAVariantRefusesAnEmptyLabelAndAnExistingOne(): void
    {
        $declination = new Declination($this->design, $this->print, TestMoment::get());
        $declination->adjust('Print Forêt', Money::cents(1_200), ['Blue', 'Red']);

        $declination->renameVariant('Blue', 'blue');
        $declination->renameVariant('Red', ' Navy ');
        self::assertSame(['blue', 'Navy'], $declination->variants());
        $this->expectException(DuplicateVariant::class);
        $declination->renameVariant('Navy', ' BLUE ');
    }

    public function testRenamingAVariantToAnEmptyLabelIsRefused(): void
    {
        $declination = new Declination($this->design, $this->print, TestMoment::get());
        $declination->adjust('Print Forêt', Money::cents(1_200), ['Blue']);

        $this->expectException(EmptyVariant::class);
        $declination->renameVariant('Blue', ' ');
    }

    public function testAdjustingCleansVariantsAndRefusesDuplicatesAndEmptyOnes(): void
    {
        $declination = new Declination($this->design, $this->print, TestMoment::get());
        $declination->adjust('Print Forêt', Money::cents(1_200), [' Blue ', 'Red']);
        self::assertSame(['Blue', 'Red'], $declination->variants());

        try {
            $declination->adjust('Print Forêt', Money::cents(1_200), ['Blue', 'blue']);
            self::fail('a duplicate label was accepted');
        } catch (DuplicateVariant) {
            self::assertSame(['Blue', 'Red'], $declination->variants());
        }
        $this->expectException(EmptyVariant::class);
        $declination->adjust('Print Forêt', Money::cents(1_200), ['Blue', ' ']);
    }
}
