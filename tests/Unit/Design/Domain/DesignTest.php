<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Domain;

use App\Design\Domain\Design;
use App\Design\Domain\DesignStatus;
use App\Design\Domain\Exception\AdaptationsPending;
use App\Design\Domain\Exception\AlreadyDeclined;
use App\Design\Domain\Exception\DuplicateAdaptation;
use App\Design\Domain\Exception\EmptyAdaptation;
use App\Design\Domain\Exception\EmptyDesignName;
use App\Design\Domain\Exception\NothingToValidate;
use App\Design\Domain\Exception\RenditionAlreadyProduced;
use App\Design\Domain\Exception\SameProductTwice;
use App\Design\Domain\Exception\UnknownAdaptation;
use App\Design\Domain\Format;
use App\Design\Domain\Rendition;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Money;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class DesignTest extends TestCase
{
    private Format $print;
    private Format $glossy;

    protected function setUp(): void
    {
        $this->print = Format::create(TestWorkspace::get(), 'Tirage 15×15', Category::create(TestWorkspace::get(), 'Print', 'PRI'), Money::cents(1_200), ['Recadrage carré', 'Fond perdu 3 mm']);
        $sticker = Category::create(TestWorkspace::get(), 'Sticker', 'STI');
        $this->glossy = Format::create(TestWorkspace::get(), 'Sticker brillant', $sticker, Money::cents(400), ['Détourage']);
    }

    public function testARenditionStartsFromItsFormat(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());

        $rendition = $design->decline($this->glossy, TestMoment::get());

        self::assertSame('Sticker Forêt', $rendition->displayName());
        self::assertSame(400, $rendition->sellingPrice()->amount());
        self::assertSame(['Détourage'], $rendition->pendingAdaptations());
        self::assertTrue($design->isCurrent());
    }

    public function testADesignIsDeclinedOncePerFormat(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->decline($this->print, TestMoment::get());

        $this->expectException(AlreadyDeclined::class);

        $design->decline($this->print, TestMoment::get());
    }

    public function testValidationNeedsEveryAdaptationDone(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $rendition = $design->decline($this->print, TestMoment::get());
        $design->tick($rendition->id(), 'Recadrage carré', true);

        $this->expectExceptionObject(new AdaptationsPending('Print Forêt', 1));

        $design->validate(new \DateTimeImmutable());
    }

    public function testUntickingAnAdaptationMakesItPendingAgain(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $rendition = $design->decline($this->glossy, TestMoment::get());
        $design->tick($rendition->id(), 'Détourage', true);
        $design->tick($rendition->id(), 'Détourage', false);

        self::assertSame(['Détourage'], $rendition->pendingAdaptations());
    }

    public function testADesignIsReadyToValidateOnceEveryPendingRenditionIsAdapted(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        self::assertFalse($design->isReadyToValidate());
        $rendition = $design->decline($this->glossy, TestMoment::get());
        self::assertFalse($design->isReadyToValidate());

        $design->tick($rendition->id(), 'Détourage', true);

        self::assertTrue($design->isReadyToValidate());
        foreach ($design->validate(new \DateTimeImmutable()) as $produced) {
            $design->produced($produced->id(), new Ulid());
        }
        self::assertFalse($design->isReadyToValidate());
    }

    public function testARenditionIsProducedOnlyOnce(): void
    {
        $design = $this->readyDesign();
        $rendition = $design->validate(new \DateTimeImmutable())[0];
        $productId = new Ulid();
        $design->produced($rendition->id(), $productId);

        self::assertSame($productId, $rendition->productId());
        $this->expectException(RenditionAlreadyProduced::class);
        $design->produced($rendition->id(), new Ulid());
    }

    public function testOnlyARenditionOfTheDesignIsProduced(): void
    {
        $this->expectException(NotFound::class);

        $this->readyDesign()->produced(new Ulid(), new Ulid());
    }

    public function testValidationNeedsARendition(): void
    {
        $this->expectException(NothingToValidate::class);

        Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get())->validate(new \DateTimeImmutable());
    }

    public function testValidationFreezesTheProducedRenditionsAndLeavesTheBench(): void
    {
        $design = $this->readyDesign();

        $renditions = $design->validate(new \DateTimeImmutable());
        foreach ($renditions as $rendition) {
            $design->produced($rendition->id(), new Ulid());
        }

        self::assertCount(2, $renditions);
        self::assertSame(DesignStatus::Validated, $design->status());
        self::assertFalse($design->isCurrent());
        $this->expectException(RenditionAlreadyProduced::class);
        $design->tick($renditions[0]->id(), 'Recadrage carré', false);
    }

    public function testAValidatedDesignCanBeDeclinedAgainAndOnlyTheNewRenditionIsProduced(): void
    {
        $design = $this->readyDesign();
        foreach ($design->validate(new \DateTimeImmutable()) as $rendition) {
            $design->produced($rendition->id(), new Ulid());
        }

        $card = $design->decline(Format::create(TestWorkspace::get(), 'Carte', TestCategory::get(), Money::cents(300)), TestMoment::get());

        self::assertSame(DesignStatus::InProgress, $design->status());
        self::assertTrue($design->isCurrent());
        self::assertSame([$card], $design->validate(new \DateTimeImmutable()));
    }

    public function testWithdrawingTheLastPendingRenditionValidatesTheDesignAndLeavesTheBench(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->adopt($this->glossy, new Ulid(), 'Forêt', Money::cents(450), ['5 cm'], new \DateTimeImmutable('2026-01-01'));
        $pending = $design->decline($this->print, TestMoment::get());
        $now = new \DateTimeImmutable('2026-02-01');

        $design->withdraw($pending->id(), $now);

        self::assertTrue($design->isValidated());
        self::assertFalse($design->isCurrent());
        self::assertEquals($now, $design->validatedAt());
    }

    public function testWithdrawingAProducedRenditionOfAValidatedDesignKeepsItsValidationDate(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $validatedAt = new \DateTimeImmutable('2026-01-01');
        $design->adopt($this->glossy, new Ulid(), 'Forêt', Money::cents(450), ['5 cm'], $validatedAt);
        $second = $design->adopt($this->print, new Ulid(), 'Forêt', Money::cents(450), ['5 cm'], new \DateTimeImmutable('2026-01-02'));

        $design->withdraw($second->id(), new \DateTimeImmutable('2026-02-01'));

        self::assertTrue($design->isValidated());
        self::assertEquals(new \DateTimeImmutable('2026-01-02'), $design->validatedAt());
    }

    public function testADesignNeedsAName(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());

        $this->expectException(EmptyDesignName::class);

        $design->describe('  ', null, null);
    }

    public function testAnExistingProductBecomesAFinishedDesign(): void
    {
        $product = Product::create(TestWorkspace::get(), 'STI-FORET', 'Forêt', Money::cents(450), $this->glossy->category(), TestMoment::get(), ['5 cm']);

        $design = Design::start(TestWorkspace::get(), $product->name(), TestMoment::get());
        $design->adopt($this->glossy, $product->id(), $product->name(), $product->sellingPrice(), $product->variants(), new \DateTimeImmutable());

        self::assertSame('Forêt', $design->name());
        self::assertSame(DesignStatus::Validated, $design->status());
        self::assertFalse($design->isCurrent());
        $rendition = $design->renditions()[0];
        self::assertEquals($product->id(), $rendition->productId());
        self::assertSame(450, $rendition->sellingPrice()->amount());
        self::assertSame([], $rendition->pendingAdaptations());
        self::assertTrue($design->hasProducts());
    }

    public function testAdoptingOnAFormatAlreadyDeclinedIsRefused(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->decline($this->glossy, TestMoment::get());

        try {
            $design->adopt($this->glossy, new Ulid(), 'Forêt', Money::cents(450), ['5 cm'], new \DateTimeImmutable());
            self::fail('Expected AlreadyDeclined.');
        } catch (AlreadyDeclined) {
            self::assertCount(1, $design->renditions());
        }
    }

    public function testAdoptingIntoADesignWithAPendingRenditionKeepsItInProgress(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->decline($this->print, TestMoment::get());
        $productId = new Ulid();

        $rendition = $design->adopt($this->glossy, $productId, 'Forêt', Money::cents(450), ['5 CM'], new \DateTimeImmutable());

        self::assertSame(DesignStatus::InProgress, $design->status());
        self::assertTrue($design->isCurrent());
        self::assertSame(['5 CM'], $design->variants()->labels());
        self::assertSame([], $rendition->pendingAdaptations());
        self::assertTrue($rendition->isProduced());
        self::assertEquals($productId, $rendition->productId());
    }

    public function testTwoRenditionsCannotMakeTheSameProduct(): void
    {
        $mat = Format::create(TestWorkspace::get(), 'Sticker mat', $this->glossy->category(), Money::cents(400));
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->decline($mat, TestMoment::get());
        $glossy = $design->decline($this->glossy, TestMoment::get());
        $design->tick($glossy->id(), 'Détourage', true);
        $design->adjust($design->renditions()[0]->id(), 'forêt', Money::cents(400));
        $design->adjust($glossy->id(), 'Forêt', Money::cents(400));

        $this->expectException(SameProductTwice::class);

        $design->validate(new \DateTimeImmutable());
    }

    public function testFormatsSharingACategoryNameTheirProductsApart(): void
    {
        $mat = Format::create(TestWorkspace::get(), 'Sticker mat', $this->glossy->category(), Money::cents(400));
        $small = Format::create(TestWorkspace::get(), 'Sticker mini', $this->glossy->category(), Money::cents(200));
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());

        $first = $design->decline($this->glossy, TestMoment::get());
        self::assertSame('Forêt', $first->productName());
        $second = $design->decline($mat, TestMoment::get());
        $design->adjust($second->id(), 'Forêt mate', Money::cents(400));
        $design->decline($small, TestMoment::get());

        self::assertSame(['Forêt Sticker brillant', 'Forêt mate', 'Forêt Sticker mini'], array_map(static fn (Rendition $rendition): string => $rendition->productName(), $design->renditions()));
    }

    public function testFormatAdaptationsAreUnique(): void
    {
        $this->expectException(DuplicateAdaptation::class);

        Format::create(TestWorkspace::get(), 'Carte', TestCategory::get(), Money::zero(), ['Recto', 'Recto']);
    }

    public function testAnAdaptationIsNotBlank(): void
    {
        $this->expectException(EmptyAdaptation::class);

        Format::create(TestWorkspace::get(), 'Carte', TestCategory::get(), Money::zero(), ['  ']);
    }

    public function testOnlyAnAdaptationOfTheFormatCanBeTicked(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $rendition = $design->decline($this->print, TestMoment::get());

        $this->expectExceptionObject(new UnknownAdaptation('Vernis'));

        $design->tick($rendition->id(), 'Vernis', true);
    }

    private function readyDesign(): Design
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $print = $design->decline($this->print, TestMoment::get());
        $sticker = $design->decline($this->glossy, TestMoment::get());
        foreach ([[$print, ['Recadrage carré', 'Fond perdu 3 mm']], [$sticker, ['Détourage']]] as [$rendition, $adaptations]) {
            foreach ($adaptations as $adaptation) {
                $design->tick($rendition->id(), $adaptation, true);
            }
        }

        return $design;
    }
}
