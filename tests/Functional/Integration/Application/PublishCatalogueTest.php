<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Design\Application\CreateGabarit\CreateGabarit;
use App\Design\Application\CreateGabarit\CreateGabaritHandler;
use App\Design\Application\DesignProduct\DesignProductHandler;
use App\Design\Domain\DesignCollectionRepository;
use App\Identity\Domain\User;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\Exception\EmptyCatalogue;
use App\Integration\Application\Exception\ServiceLacksCapability;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Application\PublishCatalogue\PublishCatalogueHandler;
use App\Integration\Application\PublishCatalogue\PublishedCatalogue;
use App\Integration\Application\StockedItem;
use App\Integration\Application\StockedProduct;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Product\Application\ArchiveProduct\ArchiveProductHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\SetChannelPrice\SetChannelPriceHandler;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductRepository;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Domain\ChannelKind;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\ExternalSales;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Uid\Ulid;

final class PublishCatalogueTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private User $member;
    private string $sticker;
    private string $print;

    protected function setUp(): void
    {
        self::getContainer()->get(LocaleSwitcher::class)->setLocale('en');
        $this->member = self::actAsMemberOf();
        $types = self::getContainer()->get(CreateProductTypeHandler::class);
        $this->sticker = self::createProduct('Mousse', 400, typeId: (string) $types('Sticker')->id(), reference: 'WEB-STICKER');
        $this->print = self::createProduct('Forêt', 1_800, variants: ['A4', 'A3'], typeId: (string) $types('Print', variants: ['A4', 'A3'])->id(), reference: 'WEB-PRINT');
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'website', ['address' => 'https://shop.example', 'token' => 'integration-token-0123456789abcdef']);
    }

    public function testEachProductIsSentWithItsIdItsNamesAndItsStockPerVariant(): void
    {
        self::restock($this->sticker, null, 12);
        self::restock($this->print, 'A3', 4);

        $published = $this->publish();

        self::assertSame(['Website', 2, 2, 0, 0], [$published->label, $published->products, $published->created, $published->updated, $published->retired]);
        self::assertSame(
            [
                [$this->print, 'WEB-PRINT', 'Forêt', 'Print', 'Print Forêt', 1_800, [['A4', 'WEB-PRINT-A4', 0], ['A3', 'WEB-PRINT-A3', 4]]],
                [$this->sticker, 'WEB-STICKER', 'Mousse', 'Sticker', 'Sticker Mousse', 400, [[null, 'WEB-STICKER', 12]]],
            ],
            $this->sent(),
        );
    }

    public function testThePriceIsTheOneOfTheChannelLinkedToTheService(): void
    {
        $channel = (string) self::getContainer()->get(CreateChannelHandler::class)('Boutique du site', ChannelKind::Online, 'website');
        self::getContainer()->get(SetChannelPriceHandler::class)($this->print, $channel, 2_000);

        $this->publish();

        self::assertSame(['WEB-PRINT' => 2_000, 'WEB-STICKER' => 400], array_column($this->sent(), 5, 1));
    }

    public function testANegativeOnHandIsSentAsZero(): void
    {
        self::getContainer()->get(ImportSalesHandler::class)('website');

        $this->publish();

        self::assertSame(
            ['WEB-PRINT' => [['A4', 'WEB-PRINT-A4', 0], ['A3', 'WEB-PRINT-A3', 0]], 'WEB-STICKER' => [[null, 'WEB-STICKER', 0]]],
            array_column($this->sent(), 6, 1),
        );
    }

    public function testAnArchivedProductASupplyAndAProductWithoutActiveVariantAreLeftOut(): void
    {
        self::getContainer()->get(ArchiveProductHandler::class)($this->sticker);
        self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Pochette', 0, kind: ProductKind::Supply));
        $card = self::createProduct('Carte', 300, variants: ['Mat'], typeId: (string) self::getContainer()->get(CreateProductTypeHandler::class)('Carte', variants: ['Mat'])->id(), reference: 'WEB-CARD');
        self::getContainer()->get(ProductRepository::class)->get(Ulid::fromString($card))->type()->archiveVariants(['Mat']);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $published = $this->publish();

        self::assertSame(1, $published->products);
        self::assertSame(['WEB-PRINT'], array_column($this->sent(), 1));
    }

    public function testAnArchivedVariantIsNotSent(): void
    {
        self::getContainer()->get(ProductRepository::class)->get(Ulid::fromString($this->print))->type()->archiveVariants(['A3']);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->publish();

        self::assertSame([['A4', 'WEB-PRINT-A4', 0]], array_column($this->sent(), 6, 1)['WEB-PRINT']);
    }

    public function testAProductGoneFromTheCatalogueIsRetiredByTheNextPublication(): void
    {
        $this->publish();
        self::getContainer()->get(ArchiveProductHandler::class)($this->sticker);

        $second = $this->publish();

        self::assertSame([1, 0, 1, 1], [$second->products, $second->created, $second->updated, $second->retired]);
    }

    public function testAnEmptyCatalogueIsRefusedAndNothingIsSent(): void
    {
        self::getContainer()->get(ArchiveProductHandler::class)($this->sticker);
        self::getContainer()->get(ArchiveProductHandler::class)($this->print);

        DomainExceptions::assertThrown(new EmptyCatalogue('Website'), fn (): PublishedCatalogue => $this->publish());

        self::assertSame([], self::getContainer()->get(FakeWebsiteGateway::class)->published());
    }

    public function testAProductWhoseDesignIsInACollectionIsSentWithItAndTheOthersWithNone(): void
    {
        $collection = (string) self::getContainer()->get(CreateCollectionHandler::class)('Forêt de mousse', null);
        $gabarit = $this->gabarit();
        self::getContainer()->get(DesignProductHandler::class)($this->sticker, $gabarit, $collection);
        $loose = self::createProduct('Lichen', 400, typeId: $this->stickerType(), reference: 'WEB-LICHEN');
        self::getContainer()->get(DesignProductHandler::class)($loose, $gabarit);

        $this->publish();

        self::assertSame(
            ['WEB-LICHEN' => null, 'WEB-PRINT' => null, 'WEB-STICKER' => [Ulid::fromString($collection)->toBase32(), 'Forêt de mousse']],
            $this->collections(),
        );
    }

    public function testTheCollectionsReadForAPublicationAreOnlyThoseOfTheWorkspace(): void
    {
        self::actAsMemberOf('Autre atelier');
        $type = (string) self::getContainer()->get(CreateProductTypeHandler::class)('Sticker')->id();
        $elsewhere = (string) Ulid::fromString(self::createProduct('Ailleurs', 400, typeId: $type, reference: 'WEB-STICKER'));
        self::getContainer()->get(DesignProductHandler::class)($elsewhere, $this->gabarit($type), (string) self::getContainer()->get(CreateCollectionHandler::class)('Ailleurs', null));
        self::assertArrayHasKey($elsewhere, self::getContainer()->get(DesignCollectionRepository::class)->byProduct());
        self::actAs($this->member);

        self::assertArrayNotHasKey($elsewhere, self::getContainer()->get(DesignCollectionRepository::class)->byProduct());
    }

    public function testTheQueriesOfAPublicationDoNotGrowWithTheProductsOfACollection(): void
    {
        $collection = (string) self::getContainer()->get(CreateCollectionHandler::class)('Forêt de mousse', null);
        $gabarit = $this->gabarit();
        self::getContainer()->get(DesignProductHandler::class)($this->sticker, $gabarit, $collection);
        $before = $this->queriesOfAPublication();

        foreach (['A', 'B', 'C'] as $letter) {
            $product = self::createProduct('Mousse '.$letter, 400, typeId: $this->stickerType(), reference: 'WEB-STICKER-'.$letter);
            self::getContainer()->get(DesignProductHandler::class)($product, $gabarit, $collection);
        }
        $after = $this->queriesOfAPublication();

        self::assertGreaterThan(0, $before);
        self::assertCount(5, $this->collections());
        self::assertSame($before, $after);
    }

    public function testOnlyAServiceThatPublishesCataloguesCanBeAsked(): void
    {
        DomainExceptions::assertThrown(new ServiceLacksCapability('SumUp', 'catalogue_publishing'), static fn (): PublishedCatalogue => self::getContainer()->get(PublishCatalogueHandler::class)('sumup'));
    }

    private function publish(): PublishedCatalogue
    {
        return self::getContainer()->get(PublishCatalogueHandler::class)('website');
    }

    private function stickerType(): string
    {
        return (string) self::getContainer()->get(ProductRepository::class)->get(Ulid::fromString($this->sticker))->type()->id();
    }

    private function gabarit(?string $typeId = null): string
    {
        return (string) self::getContainer()->get(CreateGabaritHandler::class)(new CreateGabarit('Sticker 5 cm', $typeId ?? $this->stickerType(), 400, [], []))->id();
    }

    private function queriesOfAPublication(): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $holder->reset();
        $this->publish();

        return \count($holder->getData()['default'] ?? []);
    }

    /**
     * @return array<string, array{string, string}|null>
     */
    private function collections(): array
    {
        $collections = [];
        foreach (self::getContainer()->get(FakeWebsiteGateway::class)->published() as $product) {
            $collections[$product->reference] = null === $product->collection ? null : [$product->collection->id, $product->collection->name];
        }
        ksort($collections);

        return $collections;
    }

    private static function restock(string $productId, ?string $variant, int $quantity): void
    {
        self::getContainer()->get(RestockHandler::class)(new Restock($productId, $variant, $quantity, $quantity * 100));
    }

    /**
     * @return list<array{string, string, string, string, string, int, list<array{?string, string, int}>}>
     */
    private function sent(): array
    {
        $sent = array_map(
            static fn (StockedProduct $product): array => [
                $product->id,
                $product->reference,
                $product->name,
                $product->category,
                $product->displayName,
                $product->price->amount(),
                array_map(static fn (StockedItem $item): array => [$item->variant, $item->sku, $item->available], $product->items),
            ],
            self::getContainer()->get(FakeWebsiteGateway::class)->published(),
        );
        usort($sent, static fn (array $a, array $b): int => $a[1] <=> $b[1]);

        return $sent;
    }
}
