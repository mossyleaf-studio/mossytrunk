<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Domain;

use App\Integration\Domain\Exception\EmptyItemLink;
use App\Integration\Domain\Exception\ExternalTextTooLong;
use App\Integration\Domain\Exception\NonPositiveLinkedQuantity;
use App\Integration\Domain\ExternalItem;
use App\Integration\Domain\ExternalItemComponent;
use App\Integration\Domain\LinkedComponent;
use App\Product\Domain\Product;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class ExternalItemTest extends TestCase
{
    public function testTheKeyIgnoresTheCaseAndSpacesOfTheVariation(): void
    {
        self::assertSame(ExternalItem::keyOf('7', ' Noir '), ExternalItem::keyOf('7', 'noir'));
        self::assertNotSame(ExternalItem::keyOf('7', 'Noir'), ExternalItem::keyOf('7', null));
    }

    public function testTheKeyIsAStableHashOfTheWholeRefAndVariation(): void
    {
        self::assertSame('548adc11bdfc464de02b921d3cf763c97a1f4abade6eeee94183a3d4b39bb00f', ExternalItem::keyOf('7', ' NOIR '));
        self::assertSame('72b01312050fd25079c3bfc2eba14811d2025826ae83758c38f75f7dc61c8c55', ExternalItem::keyOf('forêt', 'ÉTÉ'));
    }

    public function testTwoLongRefsSharingTheirFirstCharactersKeepDistinctKeys(): void
    {
        $common = str_repeat('a', 400);

        self::assertNotSame(ExternalItem::keyOf($common.'1', null), ExternalItem::keyOf($common.'2', null));
        self::assertSame(64, \strlen(ExternalItem::keyOf($common.'1', null)));
    }

    public function testATextLongerThanItsColumnIsRefused(): void
    {
        $long = str_repeat('é', ExternalItem::TEXT_MAX_LENGTH + 1);
        $fits = str_repeat('é', ExternalItem::TEXT_MAX_LENGTH);

        self::assertSame($fits, self::seen('etsy', $fits, $fits, $fits, new \DateTimeImmutable('2030-01-01'))->label());
        foreach ([[$long, 'Lot', null], ['8', $long, null], ['8', 'Lot', $long]] as [$ref, $label, $variation]) {
            DomainExceptions::assertThrown(new ExternalTextTooLong(255), fn () => self::seen('etsy', $ref, $label, $variation, new \DateTimeImmutable('2030-01-01')));
        }
        $item = self::seen('etsy', '8', 'Lot', null, new \DateTimeImmutable('2030-01-01'));
        DomainExceptions::assertThrown(new ExternalTextTooLong(255), fn () => $item->seenAgain($long, new \DateTimeImmutable('2030-02-01')));
    }

    public function testASeenItemWaitsToBeLinkedThenRemembersItsProduct(): void
    {
        $item = self::seen('etsy', '7', 'Tote bag', 'Noir', new \DateTimeImmutable('2030-01-01'));
        self::assertFalse($item->isLinked());

        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get(), ['Noir', 'Vert']);
        $item->link(new ItemKey($tote->id(), 'Noir'));

        self::assertTrue($item->isLinked());
        self::assertTrue($item->isSingle());
        self::assertEquals([[$tote->id(), 'Noir', 1]], self::components($item));
        self::assertSame(['etsy', '548adc11bdfc464de02b921d3cf763c97a1f4abade6eeee94183a3d4b39bb00f'], [$item->service(), $item->itemKey()]);
    }

    public function testAnItemMarkedOutsideTheCatalogueIsSettledWithoutProducts(): void
    {
        $item = self::seen('etsy', '7', 'Mug', 'Bleu', new \DateTimeImmutable('2030-01-01'));
        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get());
        $item->link(new ItemKey($tote->id(), null));

        $item->markOutsideCatalogue();
        $item->markOutsideCatalogue();

        self::assertSame([true, false, true, []], [$item->isLinked(), $item->isSingle(), $item->isOutsideCatalogue(), self::components($item)]);
    }

    public function testLinkingAnItemOutsideTheCatalogueRemovesTheMark(): void
    {
        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get());
        $single = self::seen('etsy', '7', 'Mug', null, new \DateTimeImmutable('2030-01-01'));
        $bundle = self::seen('etsy', '8', 'Set', null, new \DateTimeImmutable('2030-01-01'));
        $single->markOutsideCatalogue();
        $bundle->markOutsideCatalogue();

        $single->link(new ItemKey($tote->id(), null));
        $bundle->linkAll([new LinkedComponent(new ItemKey($tote->id(), null), 2, 'Tote')]);

        self::assertSame([false, true], [$single->isOutsideCatalogue(), $single->isSingle()]);
        self::assertSame([false, false], [$bundle->isOutsideCatalogue(), $bundle->isSingle()]);
    }

    public function testABundleLinksToSeveralProductsWithTheirQuantities(): void
    {
        $item = self::seen('etsy', '8', 'Lot tote + stickers', null, new \DateTimeImmutable('2030-01-01'));
        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get(), ['Noir', 'Vert']);
        $sticker = Product::create(TestWorkspace::get(), 'STI', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        $item->linkAll([new LinkedComponent(new ItemKey($tote->id(), 'Vert'), 1, 'Tote — Vert'), new LinkedComponent(new ItemKey($sticker->id(), null), 3, 'Sticker')]);

        self::assertFalse($item->isSingle());
        self::assertEquals([[$tote->id(), 'Vert', 1], [$sticker->id(), null, 3]], self::components($item));
    }

    public function testABundleNeedsAProductAndPositiveQuantities(): void
    {
        $item = self::seen('etsy', '8', 'Lot', null, new \DateTimeImmutable('2030-01-01'));
        $sticker = Product::create(TestWorkspace::get(), 'STI', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        try {
            $item->linkAll([]);
            self::fail('An empty link was accepted.');
        } catch (EmptyItemLink) {
        }

        $this->expectException(NonPositiveLinkedQuantity::class);
        $item->linkAll([new LinkedComponent(new ItemKey($sticker->id(), null), 0, 'Sticker')]);
    }

    public function testARefusedLinkKeepsTheLinksTheItemHad(): void
    {
        $item = self::seen('etsy', '8', 'Lot', null, new \DateTimeImmutable('2030-01-01'));
        $sticker = Product::create(TestWorkspace::get(), 'STI', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $item->linkAll([new LinkedComponent(new ItemKey($sticker->id(), null), 2, 'Sticker')]);
        $before = self::components($item);

        DomainExceptions::assertThrown(new NonPositiveLinkedQuantity('Mug — Noir'), static fn () => $item->linkAll([new LinkedComponent(new ItemKey($sticker->id(), null), 1, 'Sticker'), new LinkedComponent(new ItemKey($sticker->id(), null), 0, 'Mug — Noir')]));
        self::assertEquals($before, self::components($item));

        DomainExceptions::assertThrown(new EmptyItemLink(), static fn () => $item->linkAll([]));
        self::assertEquals($before, self::components($item));
    }

    public function testMovingAVariantRelinksOnlyItsComponent(): void
    {
        $item = self::seen('etsy', '8', 'Lot', null, new \DateTimeImmutable('2030-01-01'));
        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get(), ['Noir', 'Vert']);
        $sticker = Product::create(TestWorkspace::get(), 'STI', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $bag = Product::create(TestWorkspace::get(), 'BAG', 'Sac', Money::cents(2_000), TestProductType::get(), TestMoment::get());
        $item->linkAll([new LinkedComponent(new ItemKey($tote->id(), 'Vert'), 1, 'Tote — Vert'), new LinkedComponent(new ItemKey($sticker->id(), null), 2, 'Sticker')]);

        $item->relink(new ItemKey($tote->id(), 'Noir'), new ItemKey($bag->id(), null));
        $item->relink(new ItemKey($tote->id(), 'vert'), new ItemKey($bag->id(), null));

        self::assertEquals([[$sticker->id(), null, 2], [$bag->id(), null, 1]], self::components($item));
    }

    public function testRelinkingAComponentOntoItsTwinAddsTheirQuantities(): void
    {
        $item = self::seen('etsy', '8', 'Lot', null, new \DateTimeImmutable('2030-01-01'));
        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get(), ['Noir', 'Vert']);
        $sticker = Product::create(TestWorkspace::get(), 'STI', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $bag = Product::create(TestWorkspace::get(), 'BAG', 'Sac', Money::cents(2_000), TestProductType::get(), TestMoment::get());
        $item->linkAll([
            new LinkedComponent(new ItemKey($tote->id(), 'Noir'), 1, 'Tote — Noir'),
            new LinkedComponent(new ItemKey($tote->id(), 'Vert'), 2, 'Tote — Vert'),
            new LinkedComponent(new ItemKey($sticker->id(), null), 1, 'Sticker'),
            new LinkedComponent(new ItemKey($bag->id(), null), 3, 'Sac'),
        ]);

        $item->relink(new ItemKey($tote->id(), 'Noir'), new ItemKey($tote->id(), 'vert'));
        $item->relink(new ItemKey($sticker->id(), null), new ItemKey($bag->id(), null));

        self::assertEquals([[$tote->id(), 'Vert', 3], [$bag->id(), null, 4]], self::components($item));
    }

    public function testLinkingTheSameItemTwiceInOneBundleAddsItsQuantities(): void
    {
        $item = self::seen('etsy', '8', 'Lot', null, new \DateTimeImmutable('2030-01-01'));
        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get(), ['Noir']);

        $item->linkAll([new LinkedComponent(new ItemKey($tote->id(), 'Noir'), 1, 'Tote — Noir'), new LinkedComponent(new ItemKey($tote->id(), 'noir'), 2, 'Tote — Noir')]);

        self::assertEquals([[$tote->id(), 'Noir', 3]], self::components($item));
    }

    public function testSeeingItAgainKeepsTheLatestLabel(): void
    {
        $item = self::seen('sumup', 'forêt', 'Forêt', null, new \DateTimeImmutable('2030-01-01'));

        $item->seenAgain('Forêt (nouveau)', new \DateTimeImmutable('2030-02-01'));

        self::assertSame('Forêt (nouveau)', $item->label());
        self::assertEquals(new \DateTimeImmutable('2030-02-01'), $item->seenAt());
    }

    private static function seen(string $service, string $ref, string $label, ?string $variation, \DateTimeImmutable $seenAt): ExternalItem
    {
        return ExternalItem::seen(TestWorkspace::get(), $service, ExternalItem::keyOf($ref, $variation), $ref, $label, $variation, $seenAt);
    }

    /**
     * @return list<array{Ulid, ?string, int}>
     */
    private static function components(ExternalItem $item): array
    {
        return array_map(static fn (ExternalItemComponent $component): array => [$component->productId(), $component->variant(), $component->quantity()], $item->components());
    }
}
