<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Domain;

use App\Design\Domain\Design;
use App\Design\Domain\DesignStatus;
use App\Design\Domain\Exception\AdaptationsPending;
use App\Design\Domain\Exception\AlreadyDeclined;
use App\Design\Domain\Exception\DeclinationAlreadyProduced;
use App\Design\Domain\Exception\DuplicateAdaptation;
use App\Design\Domain\Exception\EmptyAdaptation;
use App\Design\Domain\Exception\EmptyDesignName;
use App\Design\Domain\Exception\NothingToValidate;
use App\Design\Domain\Exception\SameProductTwice;
use App\Design\Domain\Exception\UnknownAdaptation;
use App\Design\Domain\Gabarit;
use App\Product\Domain\Product;
use App\Product\Domain\ProductType;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class DesignTest extends TestCase
{
    private Gabarit $print;
    private Gabarit $glossy;

    protected function setUp(): void
    {
        $this->print = Gabarit::create(TestWorkspace::get(), 'Tirage 15×15', ProductType::create(TestWorkspace::get(), 'Print', 'PRI'), Money::cents(1_200), [], ['Recadrage carré', 'Fond perdu 3 mm']);
        $sticker = ProductType::create(TestWorkspace::get(), 'Sticker', 'STI');
        $this->glossy = Gabarit::create(TestWorkspace::get(), 'Sticker brillant', $sticker, Money::cents(400), $sticker->offerVariants(['5 cm', '8 cm']), ['Détourage']);
    }

    public function testADeclinationStartsFromItsGabarit(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());

        $declination = $design->decline($this->glossy, TestMoment::get());

        self::assertSame('Sticker Forêt', $declination->displayName());
        self::assertSame(400, $declination->sellingPrice()->amount());
        self::assertSame(['5 cm', '8 cm'], $declination->variants());
        self::assertSame(['Détourage'], $declination->pendingAdaptations());
        self::assertTrue($design->isCurrent());
    }

    public function testADesignIsDeclinedOncePerGabarit(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->decline($this->print, TestMoment::get());

        $this->expectException(AlreadyDeclined::class);

        $design->decline($this->print, TestMoment::get());
    }

    public function testValidationNeedsEveryAdaptationDone(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $declination = $design->decline($this->print, TestMoment::get());
        $design->tick($declination->id(), 'Recadrage carré', true);

        $this->expectExceptionObject(new AdaptationsPending('Print Forêt', 1));

        $design->validate(new \DateTimeImmutable());
    }

    public function testUntickingAnAdaptationMakesItPendingAgain(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $declination = $design->decline($this->glossy, TestMoment::get());
        $design->tick($declination->id(), 'Détourage', true);
        $design->tick($declination->id(), 'Détourage', false);

        self::assertSame(['Détourage'], $declination->pendingAdaptations());
    }

    public function testADesignIsReadyToValidateOnceEveryPendingDeclinationIsAdapted(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        self::assertFalse($design->isReadyToValidate());
        $declination = $design->decline($this->glossy, TestMoment::get());
        self::assertFalse($design->isReadyToValidate());

        $design->tick($declination->id(), 'Détourage', true);

        self::assertTrue($design->isReadyToValidate());
        foreach ($design->validate(new \DateTimeImmutable()) as $produced) {
            $design->produced($produced->id(), new Ulid());
        }
        self::assertFalse($design->isReadyToValidate());
    }

    public function testADeclinationIsProducedOnlyOnce(): void
    {
        $design = $this->readyDesign();
        $declination = $design->validate(new \DateTimeImmutable())[0];
        $productId = new Ulid();
        $design->produced($declination->id(), $productId);

        self::assertSame($productId, $declination->productId());
        $this->expectException(DeclinationAlreadyProduced::class);
        $design->produced($declination->id(), new Ulid());
    }

    public function testOnlyADeclinationOfTheDesignIsProduced(): void
    {
        $this->expectException(NotFound::class);

        $this->readyDesign()->produced(new Ulid(), new Ulid());
    }

    public function testValidationNeedsADeclination(): void
    {
        $this->expectException(NothingToValidate::class);

        Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get())->validate(new \DateTimeImmutable());
    }

    public function testValidationFreezesTheProducedDeclinationsAndLeavesTheBench(): void
    {
        $design = $this->readyDesign();

        $declinations = $design->validate(new \DateTimeImmutable());
        foreach ($declinations as $declination) {
            $design->produced($declination->id(), new Ulid());
        }

        self::assertCount(2, $declinations);
        self::assertSame(DesignStatus::Validated, $design->status());
        self::assertFalse($design->isCurrent());
        $this->expectException(DeclinationAlreadyProduced::class);
        $design->tick($declinations[0]->id(), 'Recadrage carré', false);
    }

    public function testAValidatedDesignCanBeDeclinedAgainAndOnlyTheNewDeclinationIsProduced(): void
    {
        $design = $this->readyDesign();
        foreach ($design->validate(new \DateTimeImmutable()) as $declination) {
            $design->produced($declination->id(), new Ulid());
        }

        $card = $design->decline(Gabarit::create(TestWorkspace::get(), 'Carte', TestProductType::get(), Money::cents(300)), TestMoment::get());

        self::assertSame(DesignStatus::InProgress, $design->status());
        self::assertTrue($design->isCurrent());
        self::assertSame([$card], $design->validate(new \DateTimeImmutable()));
    }

    public function testWithdrawingTheLastPendingDeclinationValidatesTheDesignAndLeavesTheBench(): void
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

    public function testWithdrawingAProducedDeclinationOfAValidatedDesignKeepsItsValidationDate(): void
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
        $product = Product::create(TestWorkspace::get(), 'STI-FORET', 'Forêt', Money::cents(450), $this->glossy->type(), TestMoment::get(), ['5 cm']);

        $design = Design::start(TestWorkspace::get(), $product->name(), TestMoment::get());
        $design->adopt($this->glossy, $product->id(), $product->name(), $product->sellingPrice(), $product->variants(), new \DateTimeImmutable());

        self::assertSame('Forêt', $design->name());
        self::assertSame(DesignStatus::Validated, $design->status());
        self::assertFalse($design->isCurrent());
        $declination = $design->declinations()[0];
        self::assertEquals($product->id(), $declination->productId());
        self::assertSame(450, $declination->sellingPrice()->amount());
        self::assertSame([], $declination->pendingAdaptations());
        self::assertTrue($design->hasProducts());
    }

    public function testAdoptingOnAGabaritAlreadyDeclinedIsRefused(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->decline($this->glossy, TestMoment::get());

        try {
            $design->adopt($this->glossy, new Ulid(), 'Forêt', Money::cents(450), ['5 cm'], new \DateTimeImmutable());
            self::fail('Expected AlreadyDeclined.');
        } catch (AlreadyDeclined) {
            self::assertCount(1, $design->declinations());
        }
    }

    public function testAdoptingIntoADesignWithAPendingDeclinationKeepsItInProgress(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->decline($this->print, TestMoment::get());
        $productId = new Ulid();

        $declination = $design->adopt($this->glossy, $productId, 'Forêt', Money::cents(450), $this->glossy->type()->offerVariants(['5 CM']), new \DateTimeImmutable());

        self::assertSame(DesignStatus::InProgress, $design->status());
        self::assertTrue($design->isCurrent());
        self::assertSame(['5 cm'], $declination->variants());
        self::assertSame([], $declination->pendingAdaptations());
        self::assertTrue($declination->isProduced());
        self::assertEquals($productId, $declination->productId());
    }

    public function testTwoDeclinationsCannotMakeTheSameProduct(): void
    {
        $mat = Gabarit::create(TestWorkspace::get(), 'Sticker mat', $this->glossy->type(), Money::cents(400));
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->decline($mat, TestMoment::get());
        $glossy = $design->decline($this->glossy, TestMoment::get());
        $design->tick($glossy->id(), 'Détourage', true);

        $this->expectException(SameProductTwice::class);

        $design->validate(new \DateTimeImmutable());
    }

    public function testGabaritAdaptationsAreUnique(): void
    {
        $this->expectException(DuplicateAdaptation::class);

        Gabarit::create(TestWorkspace::get(), 'Carte', TestProductType::get(), Money::zero(), [], ['Recto', 'Recto']);
    }

    public function testGabaritVariantsAreRegisteredOnItsTypeWhoseSpellingWins(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $print->defineVariants(['A4']);

        $gabarit = Gabarit::create(TestWorkspace::get(), 'Tirage', $print, Money::cents(1_500), $print->offerVariants(['a4', ' A3 ', 'A3']));

        self::assertSame(['A4', 'A3'], $gabarit->variants());
        self::assertSame(['A4', 'A3'], $print->variants());
        self::assertTrue($gabarit->usesVariant('a3'));
        self::assertFalse($gabarit->usesVariant('A5'));
    }

    public function testADeclinationCanDropVariantsOfItsGabaritAndItsNewOnesJoinTheType(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $declination = $design->decline($this->glossy, TestMoment::get());

        $design->adjust($declination->id(), 'Forêt', Money::cents(400), $this->glossy->type()->offerVariants(['8 CM', '10 cm']));

        self::assertSame(['8 cm', '10 cm'], $declination->variants());
        self::assertSame(['5 cm', '8 cm', '10 cm'], $this->glossy->type()->variants());
        self::assertSame(['5 cm', '8 cm'], $this->glossy->variants());
    }

    public function testRenamingAVariantRenamesTheGabaritAndTheDeclinationsOfItsType(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $sticker = $design->decline($this->glossy, TestMoment::get());
        $mat = Gabarit::create(TestWorkspace::get(), 'Sticker mat', TestProductType::get(), Money::cents(400), ['5 cm']);
        $other = $design->decline($mat, TestMoment::get());

        $this->glossy->renameVariant('5 CM', 'Petit');
        $design->renameVariant($this->glossy->type(), '5 CM', 'Petit');

        self::assertSame(['Petit', '8 cm'], $this->glossy->variants());
        self::assertSame(['Petit', '8 cm'], $sticker->variants());
        self::assertSame(['5 cm'], $other->variants(), 'a gabarit of another type keeps its variants');
    }

    public function testOnlyDeclinationsNotProducedYetUseAVariant(): void
    {
        $design = $this->readyDesign();
        $sticker = $this->glossy->type();
        self::assertTrue($design->usesVariant($sticker, '8 CM'));
        self::assertFalse($design->usesVariant($this->print->type(), '8 cm'));

        foreach ($design->validate(new \DateTimeImmutable()) as $declination) {
            $design->produced($declination->id(), new Ulid());
        }

        self::assertFalse($design->usesVariant($sticker, '8 cm'));
    }

    public function testAnAdaptationIsNotBlank(): void
    {
        $this->expectException(EmptyAdaptation::class);

        Gabarit::create(TestWorkspace::get(), 'Carte', TestProductType::get(), Money::zero(), [], ['  ']);
    }

    public function testOnlyAnAdaptationOfTheGabaritCanBeTicked(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $declination = $design->decline($this->print, TestMoment::get());

        $this->expectExceptionObject(new UnknownAdaptation('Vernis'));

        $design->tick($declination->id(), 'Vernis', true);
    }

    private function readyDesign(): Design
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $print = $design->decline($this->print, TestMoment::get());
        $sticker = $design->decline($this->glossy, TestMoment::get());
        foreach ([[$print, ['Recadrage carré', 'Fond perdu 3 mm']], [$sticker, ['Détourage']]] as [$declination, $adaptations]) {
            foreach ($adaptations as $adaptation) {
                $design->tick($declination->id(), $adaptation, true);
            }
        }

        return $design;
    }
}
