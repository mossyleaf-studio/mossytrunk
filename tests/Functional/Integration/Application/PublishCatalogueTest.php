<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Event\Application\UpdateEvent\UpdateEvent;
use App\Event\Application\UpdateEvent\UpdateEventHandler;
use App\Event\Domain\EventStatus;
use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Design\Application\DesignProduct\DesignProductHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Integration\Application\CompleteAuthorization\CompleteAuthorizationHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\Exception\EmptyCatalogue;
use App\Integration\Application\Exception\ServiceLacksCapability;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Application\PublishCatalogue\PublishCatalogueHandler;
use App\Integration\Application\PublishCatalogue\PublishedCatalogue;
use App\Integration\Application\StockedItem;
use App\Integration\Application\StockedProduct;
use App\Integration\Application\UpcomingEvent;
use App\Integration\Infrastructure\Connector\Etsy\FakeEtsyGateway;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Product\Application\ArchiveProduct\ArchiveProductHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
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
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Uid\Ulid;

final class PublishCatalogueTest extends KernelTestCase
{
    use ActsAsUser;
    use ClockSensitiveTrait;
    use CreatesProducts;

    private string $sticker;
    private string $print;
    private string $stickerCategory;
    private string $printCategory;

    protected function setUp(): void
    {
        self::getContainer()->get(LocaleSwitcher::class)->setLocale('en');
        self::actAsMemberOf();
        $categories = self::getContainer()->get(CreateCategoryHandler::class);
        $this->stickerCategory = (string) $categories('Sticker')->id();
        $this->printCategory = (string) $categories('Print', variants: ['A4', 'A3'])->id();
        $this->sticker = self::createProduct('Mousse', 400, categoryId: $this->stickerCategory, reference: 'WEB-STICKER');
        $this->print = self::createProduct('Forêt', 1_800, variants: ['A4', 'A3'], categoryId: $this->printCategory, reference: 'WEB-PRINT');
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
                [$this->print, 'WEB-PRINT', 'Forêt', [$this->printCategory, 'Print'], 'Print Forêt', 1_800, [['A4', 'WEB-PRINT-A4', 0], ['A3', 'WEB-PRINT-A3', 4]]],
                [$this->sticker, 'WEB-STICKER', 'Mousse', [$this->stickerCategory, 'Sticker'], 'Sticker Mousse', 400, [[null, 'WEB-STICKER', 12]]],
            ],
            $this->sent(),
        );
    }

    public function testThePriceIsTheOneOfTheChannelLinkedToTheService(): void
    {
        $channel = (string) self::getContainer()->get(CreateChannelHandler::class)('Boutique du site', ChannelKind::Online, 'website');
        foreach (['A4' => 2_000, 'A3' => 2_200] as $format => $price) {
            self::getContainer()->get(SetChannelPriceHandler::class)($this->print, $channel, $price, $format);
        }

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
        $card = self::createProduct('Carte', 300, variants: ['Mat'], categoryId: (string) self::getContainer()->get(CreateCategoryHandler::class)('Carte', variants: ['Mat'])->id(), reference: 'WEB-CARD');
        self::getContainer()->get(ProductRepository::class)->get(Ulid::fromString($card))->category()->archiveVariants(['Mat']);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $published = $this->publish();

        self::assertSame(1, $published->products);
        self::assertSame(['WEB-PRINT'], array_column($this->sent(), 1));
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
        self::getContainer()->get(DesignProductHandler::class)($this->sticker, $collection);
        $loose = self::createProduct('Lichen', 400, categoryId: $this->stickerCategory(), reference: 'WEB-LICHEN');
        self::getContainer()->get(DesignProductHandler::class)($loose);

        $this->publish();

        self::assertSame(
            ['WEB-LICHEN' => null, 'WEB-PRINT' => null, 'WEB-STICKER' => [Ulid::fromString($collection)->toBase32(), 'Forêt de mousse']],
            $this->collections(),
        );
    }

    public function testPublishingMakesNoCallToAConnectedEtsyShop(): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'etsy', ['keystring' => 'keystring123', 'shared_secret' => 'shared-secret']);
        self::getContainer()->get(CompleteAuthorizationHandler::class)('etsy', 'code', 'verifier', 'https://app.test/settings/etsy/callback');
        $etsy = self::getContainer()->get(FakeEtsyGateway::class);
        $calls = $etsy->calls();

        $this->publish();

        self::assertSame($calls, $etsy->calls());
    }

    public function testTheEventsNotOverInParisAreSentSoonestFirst(): void
    {
        self::mockTime('2030-03-13 23:30:00 UTC');
        self::schedule('Fini hier', 'Arras', '2030-03-12', '2030-03-13');
        $later = self::schedule('Japan Expo', 'Villepinte', '2030-07-04', '2030-07-07');
        $today = self::schedule('Salon du jour', 'Lyon', '2030-03-14', '2030-03-14');

        $this->publish();

        self::assertEquals(
            [new UpcomingEvent($today, 'Salon du jour', 'Lyon', '2030-03-14', '2030-03-14'), new UpcomingEvent($later, 'Japan Expo', 'Villepinte', '2030-07-04', '2030-07-07')],
            self::getContainer()->get(FakeWebsiteGateway::class)->events(),
        );
    }

    public function testAnEventNoLongerConfirmedIsAbsentFromTheNextPublication(): void
    {
        $id = self::schedule('Japan Expo', 'Villepinte', '2099-07-04', '2099-07-07');
        $this->publish();

        self::getContainer()->get(UpdateEventHandler::class)(new UpdateEvent($id, 'Japan Expo', 'Villepinte', new \DateTimeImmutable('2099-07-04'), new \DateTimeImmutable('2099-07-07'), status: EventStatus::Dropped));
        $this->publish();

        self::assertSame([], self::getContainer()->get(FakeWebsiteGateway::class)->events());
    }

    public function testAnEventOfAnotherWorkspaceIsNeverSent(): void
    {
        self::actAsMemberOf('Autre atelier');
        self::schedule('Chez les autres', 'Gand', '2099-05-01', '2099-05-02');
        self::actAsMemberOf();

        $this->publish();

        self::assertSame([], self::getContainer()->get(FakeWebsiteGateway::class)->events());
    }

    public function testOnlyAServiceThatPublishesCataloguesCanBeAsked(): void
    {
        DomainExceptions::assertThrown(new ServiceLacksCapability('SumUp', 'catalogue_publishing'), static fn (): PublishedCatalogue => self::getContainer()->get(PublishCatalogueHandler::class)('sumup', []));
    }

    private static function schedule(string $name, string $location, string $start, string $end): string
    {
        return (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent($name, $location, new \DateTimeImmutable($start), new \DateTimeImmutable($end)));
    }

    private function publish(): PublishedCatalogue
    {
        return self::getContainer()->get(PublishCatalogueHandler::class)('website', []);
    }

    private function stickerCategory(): string
    {
        return (string) self::getContainer()->get(ProductRepository::class)->get(Ulid::fromString($this->sticker))->category()->id();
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
     * @return list<array{string, string, string, array{string, string}, string, int, list<array{?string, string, int}>}>
     */
    private function sent(): array
    {
        $sent = array_map(
            static fn (StockedProduct $product): array => [
                $product->id,
                $product->reference,
                $product->name,
                [$product->category->id, $product->category->name],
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
