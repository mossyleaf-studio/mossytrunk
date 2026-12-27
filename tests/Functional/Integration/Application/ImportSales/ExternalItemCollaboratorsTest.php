<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application\ImportSales;

use App\Identity\Domain\Workspace;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ExternalLine;
use App\Integration\Application\ImportSales\ExternalItemCreator;
use App\Integration\Application\ImportSales\ExternalItemLinkLookup;
use App\Integration\Application\ImportSales\ExternalItemMatcher;
use App\Integration\Application\ImportSales\ExternalItemMemory;
use App\Integration\Application\ImportSales\ExternalItemResolutionContext;
use App\Integration\Application\ImportSales\ExternalItemVariantResolver;
use App\Integration\Application\ImportSales\ImportedCatalogue;
use App\Integration\Application\ImportSales\ImportedCatalogues;
use App\Integration\Application\LinePrices;
use App\Integration\Domain\ExternalItem;
use App\Integration\Domain\ExternalItemRepository;
use App\Integration\Domain\ServiceConnectionRepository;
use App\Product\Application\CategoryFormats;
use App\Product\Application\OfferedVariants;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Domain\ChannelKind;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\ExternalSales;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;

final class ExternalItemCollaboratorsTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private ImportedCatalogue $catalogue;

    private Workspace $workspace;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->catalogue = self::getContainer()->get(ImportedCatalogues::class)->create();
        $this->connect();
        $this->workspace = self::getContainer()->get(ServiceConnectionRepository::class)->get('sumup')->workspace();
    }

    public function testTheMatcherPrefersTheSkuToTheName(): void
    {
        $badge = self::createProduct('Badge', 300, reference: 'BDG');
        self::createProduct('Aimant', 500);

        $item = $this->matcher()->match($this->context(), 'Aimant', null, $this->line('Aimant', 500, sku: 'BDG'));

        self::assertSame($badge, (string) $item?->productId);
    }

    public function testTheMatcherReadsTheVariantOfTheProductNamedByIdAndNeverOfTheOneNowHoldingTheSku(): void
    {
        $badge = self::createProduct('Badge', 300, variants: ['Bleu', 'Rouge'], reference: 'NEW');
        self::createProduct('Aimant', 300, variants: ['Bleu', 'Rouge'], reference: 'BDG');

        $bySku = $this->matcher()->match($this->context(), 'Old', 'Ancien', new ExternalLine('NEW-Rouge', 'Old', Money::cents(300), 1, 'Ancien', sku: 'NEW-Rouge', productId: $badge));
        $byName = $this->matcher()->match($this->context(), 'Aimant', 'Bleu', new ExternalLine('BDG-Rouge', 'Aimant', Money::cents(300), 1, 'Bleu', sku: 'BDG-Rouge', productId: $badge));

        self::assertSame([$badge, 'Rouge', $badge, 'Bleu'], [(string) $bySku?->productId, $bySku?->variant, (string) $byName?->productId, $byName?->variant]);
    }

    public function testTheMatcherReadsAVariantFromTheSku(): void
    {
        $badge = self::createProduct('Badge', 300, variants: ['Bleu', 'Rouge'], reference: 'BDG');

        $item = $this->matcher()->match($this->context(), 'Whatever', null, $this->line('Whatever', 300, sku: 'BDG-Rouge'));

        self::assertSame([$badge, 'Rouge'], [(string) $item?->productId, $item?->variant]);
    }

    public function testTheMatcherFindsAProductByNameAndAVariantWrittenInTheName(): void
    {
        $badge = self::createProduct('Badge', 300, variants: ['Bleu', 'Rouge']);

        $byVariant = $this->matcher()->match($this->context(), 'Badge', 'Bleu', $this->line('Badge', 300, 'Bleu'));
        $byName = $this->matcher()->match($this->context(), 'Badge - Rouge', null, $this->line('Badge - Rouge', 300));

        self::assertSame([$badge, 'Bleu', $badge, 'Rouge'], [(string) $byVariant?->productId, $byVariant?->variant, (string) $byName?->productId, $byName?->variant]);
    }

    public function testTheMatcherLeavesAnUnknownNameOrAnAmbiguousProductUnmatched(): void
    {
        self::createProduct('Badge', 300, variants: ['Bleu', 'Rouge']);

        self::assertNull($this->matcher()->match($this->context(), 'Inconnu', null, $this->line('Inconnu', 100)));
        self::assertNull($this->matcher()->match($this->context(), 'Badge', null, $this->line('Badge', 300)));
    }

    public function testTheVariantResolverPicksTheOnlyVariantAndRefusesWhenSeveralRemain(): void
    {
        $single = self::createProduct('Carnet', 800, variants: ['A5']);
        self::createProduct('Badge', 300, variants: ['Bleu', 'Rouge']);
        $variants = new ExternalItemVariantResolver(new MockClock());

        $one = $variants->withoutVariant($this->context(), $this->product($single), $this->line('Carnet', 800));
        $several = $variants->withoutVariant($this->context(), $this->catalogue->index->named('Badge') ?? self::fail(), $this->line('Badge', 300));

        self::assertSame('A5', $one?->variant);
        self::assertNull($several);
    }

    public function testTheVariantResolverRefusesAVariantTheProductDoesNotHave(): void
    {
        $badge = $this->product(self::createProduct('Badge', 300, variants: ['Bleu']));

        self::assertNull((new ExternalItemVariantResolver(new MockClock()))->forProduct($this->context(), $badge, 'Vert', $this->line('Badge', 300, 'Vert')));
    }

    public function testTheVariantResolverPricesAtTheHigherOfTheCatalogueAndLinePricesOrAtTheListedLinePrice(): void
    {
        $badge = $this->product(self::createProduct('Badge', 300));
        $variants = new ExternalItemVariantResolver(new MockClock());

        $discounted = $variants->sold($this->context(), $badge, null, $this->line('Badge', 250));
        $higher = $variants->sold($this->context(), $badge, null, $this->line('Badge', 350));
        $listed = $variants->sold($this->context(linePrices: LinePrices::Listed), $badge, null, $this->line('Badge', 250));

        self::assertSame([300, 350, 250], [$discounted?->sellingPrice->amount(), $higher?->sellingPrice->amount(), $listed?->sellingPrice->amount()]);
    }

    public function testTheVariantResolverUsesTheChannelPrice(): void
    {
        $channel = self::getContainer()->get(CreateChannelHandler::class)('Stand', ChannelKind::Market, 'sumup');
        $badge = self::createProduct('Badge', 300);
        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($badge, 'Badge', 300, [], channelPrices: ['' => [(string) $channel => 250]]));

        $item = (new ExternalItemVariantResolver(new MockClock()))->listed($this->context(channelId: $channel), $this->product($badge), null, null);

        self::assertSame(250, $item?->sellingPrice->amount());
    }

    public function testTheCreatorCreatesTheMissingProductAndVariantButNeverDuplicatesAKnownProduct(): void
    {
        self::createProduct('Badge', 300);
        $creator = new ExternalItemCreator(new ExternalItemVariantResolver(new MockClock()), new OfferedVariants(new CategoryFormats(self::createStub(ProductRepository::class), new MockClock())), new MockClock());
        $context = $this->context();

        $created = $creator->create($context, 'Aimant', null, $this->line('Aimant', 500));
        $withVariant = $creator->create($context, 'Magnet', 'Vert', $this->line('Magnet', 400, 'Vert'));
        $known = $creator->create($context, 'Badge', null, $this->line('Badge', 300));

        self::assertSame([500, 'Vert', null, 2], [$created?->sellingPrice->amount(), $withVariant?->variant, $known, $this->catalogue->growth->createdCount()]);
    }

    public function testTheLinkLookupFollowsASingleLinkAndAnAbsentOneIsNotResolved(): void
    {
        $badge = self::createProduct('Badge', 300, variants: ['Bleu']);
        $lookup = new ExternalItemLinkLookup(new ExternalItemVariantResolver(new MockClock()));
        $context = $this->context();

        $items = $lookup->resolve($context, $this->rememberedLinkedTo($badge, 'Bleu'), $this->line('Etsy Badge', 300));

        self::assertNotNull($items);
        self::assertSame([$badge, 'Bleu', 2], [(string) $items[0]->item->productId, $items[0]->item->variant, $items[0]->quantity]);
        self::assertNull($lookup->resolve($context, null, $this->line('Etsy Badge', 300)));
        self::assertNull($lookup->resolve($context, ExternalItem::seen($this->workspace, 'sumup', ExternalItem::keyOf('x', null), 'x', 'X', null, new \DateTimeImmutable()), $this->line('X', 100)));
    }

    public function testAnItemOutsideTheCatalogueKeepsAVariantCutToItsColumnByCharacters(): void
    {
        $item = ExternalItem::seen($this->workspace, 'sumup', ExternalItem::keyOf('x', null), 'x', 'X', null, new \DateTimeImmutable());
        $item->markOutsideCatalogue();
        $lookup = new ExternalItemLinkLookup(new ExternalItemVariantResolver(new MockClock()));

        $items = $lookup->resolve($this->context(), $item, $this->line('X', 100, str_repeat('é', 300)));

        self::assertSame(str_repeat('é', 255), $items[0]->item->variant ?? null);
    }

    public function testTheMemoryRemembersASeenItemOnceAndCountsTheOnesStillToLink(): void
    {
        $now = new \DateTimeImmutable('2030-01-01');
        $line = $this->line('Mousse', 400);
        $memory = new ExternalItemMemory(self::getContainer()->get(ExternalItemRepository::class), self::getContainer()->get(ServiceConnectionRepository::class)->get('sumup'), $now);

        self::assertNull($memory->find($line->externalRef, null));
        $first = $memory->remember(null, 'Mousse', null, $line);
        $again = $memory->remember($memory->find($line->externalRef, null), 'Mousse v2', null, $line);

        self::assertSame([$first, 'Mousse v2', 1], [$again, $again->label(), $memory->itemsToLink()]);
        $first->link(new ItemKey(new Ulid(), null));
        self::assertSame(0, $memory->itemsToLink());
    }

    private function matcher(): ExternalItemMatcher
    {
        return new ExternalItemMatcher(new ExternalItemVariantResolver(new MockClock()));
    }

    private function context(LinePrices $linePrices = LinePrices::MayBeDiscounted, ?Ulid $channelId = null): ExternalItemResolutionContext
    {
        return new ExternalItemResolutionContext($this->catalogue, $linePrices, $channelId, null);
    }

    private function line(string $name, int $price, ?string $variant = null, ?string $sku = null): ExternalLine
    {
        return new ExternalLine(mb_strtolower($name), $name, Money::cents($price), 2, $variant, sku: $sku);
    }

    private function product(string $id): Product
    {
        return self::getContainer()->get(ProductRepository::class)->get(new Ulid($id));
    }

    private function connect(): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']);
    }

    private function rememberedLinkedTo(string $productId, ?string $variant): ExternalItem
    {
        $item = ExternalItem::seen($this->workspace, 'sumup', ExternalItem::keyOf('etsy badge', null), 'etsy badge', 'Etsy Badge', null, new \DateTimeImmutable());
        $item->link(new ItemKey(new Ulid($productId), $variant));

        return $item;
    }
}
