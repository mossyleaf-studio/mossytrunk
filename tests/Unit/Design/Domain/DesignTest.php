<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Domain;

use App\Design\Domain\Design;
use App\Design\Domain\DesignStatus;
use App\Design\Domain\DesignVariants;
use App\Design\Domain\Exception\AlreadyDeclined;
use App\Design\Domain\Exception\DesignVariantIsAFormat;
use App\Design\Domain\Exception\EmptyDesignName;
use App\Design\Domain\Exception\NothingToValidate;
use App\Design\Domain\Exception\RenditionAlreadyProduced;
use App\Design\Domain\Exception\SameProductTwice;
use App\Product\Domain\Category;
use App\Shared\Domain\Exception\NotFound;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class DesignTest extends TestCase
{
    private Category $print;
    private Category $sticker;

    protected function setUp(): void
    {
        $this->print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $this->print->defineVariants(['15x15', '8x8', 'A4']);
        $this->print->priceUsually(['15x15' => 500, '8x8' => 300]);
        $this->print->archiveVariants(['A4']);
        $this->sticker = Category::create(TestWorkspace::get(), 'Sticker', 'STI');
        $this->sticker->priceUsually(['' => 400]);
    }

    public function testARenditionStartsWithEveryActiveFormatOfItsCategoryAtItsUsualPrice(): void
    {
        $design = $this->design();

        $rendition = $design->decline($this->print, TestMoment::get());

        self::assertSame('Print Forêt', $rendition->displayName());
        self::assertSame(['15x15' => 500, '8x8' => 300], $rendition->prices());
        self::assertSame(['15x15', '8x8'], $rendition->formats());
        self::assertSame(['' => 400], $design->decline($this->sticker, TestMoment::get())->prices());
        self::assertTrue($design->isCurrent());
    }

    public function testADesignIsDeclinedOncePerCategory(): void
    {
        $design = $this->design();
        $design->decline($this->print, TestMoment::get());

        $this->expectExceptionObject(new AlreadyDeclined('Print'));

        $design->decline($this->print, TestMoment::get());
    }

    public function testARenditionIsSoldInItsFormatsCombinedWithTheVariants(): void
    {
        $design = $this->design();
        $print = $design->decline($this->print, TestMoment::get());
        $sticker = $design->decline($this->sticker, TestMoment::get());

        self::assertSame(['15x15 · Vert', '15x15 · Rouge', '8x8 · Vert', '8x8 · Rouge'], $print->soldAs(['Vert', 'Rouge']));
        self::assertSame(['15x15', '8x8'], $print->soldAs([]));
        self::assertSame(['Vert'], $sticker->soldAs(['Vert']));
        self::assertSame([], $sticker->soldAs([]));
    }

    public function testARenditionPicksItsFormatsAndKeepsAtLeastOne(): void
    {
        $design = $this->design();
        $rendition = $design->decline($this->print, TestMoment::get());

        $design->adjust($rendition->id(), 'Renard', ['8X8' => 250, 'poster' => 900]);
        self::assertSame(['8x8' => 250], $rendition->prices());
        self::assertSame('Print Renard', $rendition->displayName());
    }

    public function testADesignIsReadyOnceItIsDeclinedUnderDistinctNames(): void
    {
        $design = $this->design();
        self::assertFalse($design->isReadyToValidate());

        $design->decline($this->sticker, TestMoment::get());

        self::assertTrue($design->isReadyToValidate());
        $this->produceAll($design);
        self::assertFalse($design->isReadyToValidate());
    }

    public function testTwoRenditionsCannotMakeTheSameProduct(): void
    {
        $this->print->prefixNames(false);
        $this->sticker->prefixNames(false);
        $design = $this->design();
        $design->decline($this->print, TestMoment::get());
        $design->decline($this->sticker, TestMoment::get());

        self::assertFalse($design->isReadyToValidate());
        $this->expectException(SameProductTwice::class);

        $design->validate(TestMoment::get());
    }

    public function testARenditionIsProducedOnlyOnce(): void
    {
        $design = $this->design();
        $rendition = $design->decline($this->print, TestMoment::get());
        $productId = new Ulid();
        $design->produced($rendition->id(), $productId);

        self::assertSame($productId, $rendition->productId());
        self::assertSame([$productId], $design->productIds());
        $this->expectException(RenditionAlreadyProduced::class);
        $design->produced($rendition->id(), new Ulid());
    }

    public function testOnlyARenditionOfTheDesignIsProduced(): void
    {
        $this->expectException(NotFound::class);

        $this->design()->produced(new Ulid(), new Ulid());
    }

    public function testValidationNeedsARendition(): void
    {
        $this->expectException(NothingToValidate::class);

        $this->design()->validate(TestMoment::get());
    }

    public function testValidationFreezesTheProducedRenditionsAndLeavesTheBench(): void
    {
        $design = $this->design();
        $design->decline($this->print, TestMoment::get());
        $design->decline($this->sticker, TestMoment::get());

        $renditions = $this->produceAll($design);

        self::assertCount(2, $renditions);
        self::assertSame(DesignStatus::Validated, $design->status());
        self::assertFalse($design->isCurrent());
        $this->expectException(RenditionAlreadyProduced::class);
        $design->adjust($renditions[0]->id(), 'Forêt', ['15x15' => 1]);
    }

    public function testAValidatedDesignCanBeDeclinedAgainAndOnlyTheNewRenditionIsProduced(): void
    {
        $design = $this->design();
        $design->decline($this->print, TestMoment::get());
        $this->produceAll($design);

        $sticker = $design->decline($this->sticker, TestMoment::get());

        self::assertSame(DesignStatus::InProgress, $design->status());
        self::assertTrue($design->isCurrent());
        self::assertSame([$sticker], $design->validate(TestMoment::get()));
    }

    public function testWithdrawingTheLastPendingRenditionValidatesTheDesignAndLeavesTheBench(): void
    {
        $design = $this->design();
        $design->adopt($this->sticker, new Ulid(), 'Forêt', ['' => 450], new \DateTimeImmutable('2026-01-01'));
        $pending = $design->decline($this->print, TestMoment::get());
        $now = new \DateTimeImmutable('2026-02-01');

        $design->withdraw($pending->id(), $now);

        self::assertTrue($design->isValidated());
        self::assertFalse($design->isCurrent());
        self::assertEquals($now, $design->validatedAt());
    }

    public function testWithdrawingAProducedRenditionOfAValidatedDesignKeepsItsValidationDate(): void
    {
        $design = $this->design();
        $design->adopt($this->sticker, new Ulid(), 'Forêt', ['' => 450], new \DateTimeImmutable('2026-01-01'));
        $second = $design->adopt($this->print, new Ulid(), 'Forêt', ['8x8' => 300], new \DateTimeImmutable('2026-01-02'));

        $design->withdraw($second->id(), new \DateTimeImmutable('2026-02-01'));

        self::assertTrue($design->isValidated());
        self::assertEquals(new \DateTimeImmutable('2026-01-02'), $design->validatedAt());
    }

    public function testADesignNeedsAName(): void
    {
        $design = $this->design();

        $this->expectException(EmptyDesignName::class);

        $design->describe('  ', null, null);
    }

    public function testAnExistingProductBecomesAFinishedDesign(): void
    {
        $design = $this->design();
        $productId = new Ulid();

        $rendition = $design->adopt($this->sticker, $productId, 'Forêt', ['' => 450], TestMoment::get());

        self::assertSame(DesignStatus::Validated, $design->status());
        self::assertFalse($design->isCurrent());
        self::assertEquals($productId, $rendition->productId());
        self::assertSame(['' => 450], $rendition->prices());
        self::assertTrue($design->hasProducts());
    }

    public function testAdoptingOnACategoryAlreadyDeclinedIsRefused(): void
    {
        $design = $this->design();
        $design->decline($this->sticker, TestMoment::get());

        try {
            $design->adopt($this->sticker, new Ulid(), 'Forêt', ['' => 450], TestMoment::get());
            self::fail('Expected AlreadyDeclined.');
        } catch (AlreadyDeclined) {
            self::assertCount(1, $design->renditions());
        }
    }

    public function testADesignDeclaresItsVariants(): void
    {
        $design = $this->design();

        $design->declareVariants(DesignVariants::none()->with('Vert'));

        self::assertSame(['Vert'], $design->variants()->labels());
    }

    public function testRenamingAFormatRenamesItOnTheRenditionsOfItsCategory(): void
    {
        $design = $this->design();
        $print = $design->decline($this->print, TestMoment::get());
        self::assertTrue($design->usesVariant($this->print, '8X8'));
        self::assertFalse($design->usesVariant($this->sticker, '8x8'));

        $design->renameVariant($this->print, '8x8', 'Carré');

        self::assertSame(['15x15' => 500, 'Carré' => 300], $print->prices());
        $this->produceAll($design);
        self::assertFalse($design->usesVariant($this->print, 'Carré'));
    }

    public function testAVariantIsNeverSpelledLikeAFormatOfADeclinedCategory(): void
    {
        $declined = $this->design();
        $declined->decline($this->print, TestMoment::get());
        DomainExceptions::assertThrown(new DesignVariantIsAFormat('8X8', 'Print'), static fn () => $declined->declareVariants($declined->variants()->with('8X8')));

        $declared = $this->design();
        $declared->declareVariants($declared->variants()->with('15x15'));
        DomainExceptions::assertThrown(new DesignVariantIsAFormat('15x15', 'Print'), fn () => $declared->decline($this->print, TestMoment::get()));
        DomainExceptions::assertThrown(new DesignVariantIsAFormat('15x15', 'Print'), fn () => $declared->adopt($this->print, new Ulid(), 'Forêt', ['8x8' => 300], TestMoment::get()));
    }

    private function design(): Design
    {
        return Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
    }

    /**
     * @return list<\App\Design\Domain\Rendition>
     */
    private function produceAll(Design $design): array
    {
        $renditions = $design->validate(TestMoment::get());
        foreach ($renditions as $rendition) {
            $design->produced($rendition->id(), new Ulid());
        }

        return $renditions;
    }
}
