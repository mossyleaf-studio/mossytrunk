<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Domain;

use App\Integration\Domain\Exception\EmptyItemLink;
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

    public function testASeenItemWaitsToBeLinkedThenRemembersItsProduct(): void
    {
        $item = ExternalItem::seen(TestWorkspace::get(), 'etsy', '7', 'Tote bag', 'Noir', new \DateTimeImmutable('2030-01-01'));
        self::assertFalse($item->isLinked());

        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get(), ['Noir', 'Vert']);
        $item->link($tote->id(), 'Noir');

        self::assertTrue($item->isLinked());
        self::assertTrue($item->isSingle());
        self::assertEquals([[$tote->id(), 'Noir', 1]], self::components($item));
        self::assertSame(['etsy', '7|noir'], [$item->service(), $item->itemKey()]);
    }

    public function testABundleLinksToSeveralProductsWithTheirQuantities(): void
    {
        $item = ExternalItem::seen(TestWorkspace::get(), 'etsy', '8', 'Lot tote + stickers', null, new \DateTimeImmutable('2030-01-01'));
        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get(), ['Noir', 'Vert']);
        $sticker = Product::create(TestWorkspace::get(), 'STI', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());

        $item->linkAll([new LinkedComponent(new ItemKey($tote->id(), 'Vert'), 1, 'Tote — Vert'), new LinkedComponent(new ItemKey($sticker->id(), null), 3, 'Sticker')]);

        self::assertFalse($item->isSingle());
        self::assertEquals([[$tote->id(), 'Vert', 1], [$sticker->id(), null, 3]], self::components($item));
    }

    public function testABundleNeedsAProductAndPositiveQuantities(): void
    {
        $item = ExternalItem::seen(TestWorkspace::get(), 'etsy', '8', 'Lot', null, new \DateTimeImmutable('2030-01-01'));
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
        $item = ExternalItem::seen(TestWorkspace::get(), 'etsy', '8', 'Lot', null, new \DateTimeImmutable('2030-01-01'));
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
        $item = ExternalItem::seen(TestWorkspace::get(), 'etsy', '8', 'Lot', null, new \DateTimeImmutable('2030-01-01'));
        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get(), ['Noir', 'Vert']);
        $sticker = Product::create(TestWorkspace::get(), 'STI', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $bag = Product::create(TestWorkspace::get(), 'BAG', 'Sac', Money::cents(2_000), TestProductType::get(), TestMoment::get());
        $item->linkAll([new LinkedComponent(new ItemKey($tote->id(), 'Vert'), 1, 'Tote — Vert'), new LinkedComponent(new ItemKey($sticker->id(), null), 2, 'Sticker')]);

        $item->relink($tote->id(), 'Noir', $bag->id(), null);
        $item->relink($tote->id(), 'vert', $bag->id(), null);

        self::assertEquals([[$sticker->id(), null, 2], [$bag->id(), null, 1]], self::components($item));
    }

    public function testRelinkingAComponentOntoItsTwinAddsTheirQuantities(): void
    {
        $item = ExternalItem::seen(TestWorkspace::get(), 'etsy', '8', 'Lot', null, new \DateTimeImmutable('2030-01-01'));
        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get(), ['Noir', 'Vert']);
        $sticker = Product::create(TestWorkspace::get(), 'STI', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $bag = Product::create(TestWorkspace::get(), 'BAG', 'Sac', Money::cents(2_000), TestProductType::get(), TestMoment::get());
        $item->linkAll([
            new LinkedComponent(new ItemKey($tote->id(), 'Noir'), 1, 'Tote — Noir'),
            new LinkedComponent(new ItemKey($tote->id(), 'Vert'), 2, 'Tote — Vert'),
            new LinkedComponent(new ItemKey($sticker->id(), null), 1, 'Sticker'),
            new LinkedComponent(new ItemKey($bag->id(), null), 3, 'Sac'),
        ]);

        $item->relink($tote->id(), 'Noir', $tote->id(), 'vert');
        $item->relink($sticker->id(), null, $bag->id(), null);

        self::assertEquals([[$tote->id(), 'Vert', 3], [$bag->id(), null, 4]], self::components($item));
    }

    public function testLinkingTheSameItemTwiceInOneBundleAddsItsQuantities(): void
    {
        $item = ExternalItem::seen(TestWorkspace::get(), 'etsy', '8', 'Lot', null, new \DateTimeImmutable('2030-01-01'));
        $tote = Product::create(TestWorkspace::get(), 'TOTE', 'Tote', Money::cents(1_500), TestProductType::get(), TestMoment::get(), ['Noir']);

        $item->linkAll([new LinkedComponent(new ItemKey($tote->id(), 'Noir'), 1, 'Tote — Noir'), new LinkedComponent(new ItemKey($tote->id(), 'noir'), 2, 'Tote — Noir')]);

        self::assertEquals([[$tote->id(), 'Noir', 3]], self::components($item));
    }

    public function testSeeingItAgainKeepsTheLatestLabel(): void
    {
        $item = ExternalItem::seen(TestWorkspace::get(), 'sumup', 'forêt', 'Forêt', null, new \DateTimeImmutable('2030-01-01'));

        $item->seenAgain('Forêt (nouveau)', new \DateTimeImmutable('2030-02-01'));

        self::assertSame('Forêt (nouveau)', $item->label());
        self::assertEquals(new \DateTimeImmutable('2030-02-01'), $item->seenAt());
    }

    /**
     * @return list<array{Ulid, ?string, int}>
     */
    private static function components(ExternalItem $item): array
    {
        return array_map(static fn (ExternalItemComponent $component): array => [$component->productId(), $component->variant(), $component->quantity()], $item->components());
    }
}
