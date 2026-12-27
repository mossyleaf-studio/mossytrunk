<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\Exception\ServiceLacksCapability;
use App\Integration\Application\Exception\ServiceNotAdded;
use App\Integration\Application\ImportCatalogue\ImportCatalogueHandler;
use App\Integration\Application\ListExternalItems\ExternalItemView;
use App\Integration\Application\ListExternalItems\ListExternalItemsHandler;
use App\Integration\Domain\UnknownItems;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductRepository;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\ExternalSales;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Ulid;

final class ImportSumUpCatalogueTest extends KernelTestCase
{
    use ActsAsUser;
    use ClockSensitiveTrait;
    use CreatesProducts;

    private const string HEADER = "Item name,Variations,Price,Tax rate (%),Track inventory?,Quantity,SKU,Description,Category\r\n";

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testLinksItemsBySkuThenByNameAndRemembersTheRest(): void
    {
        $this->connect(UnknownItems::LinkByHand);
        $print = (string) self::getContainer()->get(CreateCategoryHandler::class)('Print', variants: ['A4', 'A5'])->id();
        $forest = self::createProduct('Forêt', 1_500, variants: ['A4', 'A5'], categoryId: $print);
        $reference = self::getContainer()->get(ProductRepository::class)->get(Ulid::fromString($forest))->reference();
        self::createProduct('Mug Chat', 1_200);

        $report = self::getContainer()->get(ImportCatalogueHandler::class)('sumup', self::HEADER
            ."Affiche forêt,,,,,,,,Print\r\n"
            .",A4,15.00,,No,,$reference-A4,,\r\n"
            .",A5,15.00,,No,,$reference-A5,,\r\n"
            ."Mug Chat,,12.00,,No,,,,Mug\r\n"
            ."Bougie,,8.00,,No,,,,\r\n");

        self::assertSame([4, 3, 0, 1], [$report->itemsRead, $report->itemsLinked, $report->productsCreated, $report->itemsToLink]);
        self::assertSame([
            'affiche forêt|a4' => 'Print Forêt — A4',
            'affiche forêt|a5' => 'Print Forêt — A5',
            'bougie|' => null,
            'mug chat|' => 'Mug Chat',
        ], $this->links());
    }

    public function testSearchesProductsByReferenceNoMoreForALargerFile(): void
    {
        $this->connect(UnknownItems::LinkByHand);
        self::createProduct('Forêt', 1_500, variants: ['A4'], reference: 'FOR-1');

        $small = $this->searchesByReference(['FOR-1', 'FOR-1-A4', 'NOPE-1']);
        $large = $this->searchesByReference(['FOR-1', 'FOR-1-A4', 'NOPE-2-A4', 'NOPE-3-B-A4', 'NOPE-4']);

        self::assertSame($small, $large);
    }

    public function testTheSkuOfASupplyMatchesNothing(): void
    {
        self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Pochette', 0, variants: ['A4'], kind: ProductKind::Supply, reference: 'SUP-1'));
        $this->connect(UnknownItems::LinkByHand);

        $report = self::getContainer()->get(ImportCatalogueHandler::class)('sumup', self::HEADER
            ."Un,,8.00,,No,,SUP-1,,\r\n"
            ."Deux,,8.00,,No,,SUP-1-A4,,\r\n");

        self::assertSame([2, 0, 2], [$report->itemsRead, $report->itemsLinked, $report->itemsToLink]);
    }

    public function testItemsSeenAtTheSameMomentComeLastCreatedFirst(): void
    {
        self::mockTime('2026-07-01 10:00');
        $this->connect(UnknownItems::LinkByHand);

        self::getContainer()->get(ImportCatalogueHandler::class)('sumup', self::HEADER."Bougie,,8.00,,No,,,,\r\nCarnet,,9.00,,No,,,,\r\n");

        self::assertSame(['carnet', 'bougie'], array_map(static fn (ExternalItemView $item): string => mb_strtolower($item->label), self::getContainer()->get(ListExternalItemsHandler::class)('sumup')));
    }

    public function testCreatesTheMissingProductsWhenTheConnectionDoesSo(): void
    {
        $this->connect(UnknownItems::CreateProduct);

        $report = self::getContainer()->get(ImportCatalogueHandler::class)('sumup', self::HEADER."Bougie,,8.00,,No,,,,Déco\r\n");

        self::assertSame([1, 1, 1, 0], [$report->itemsRead, $report->itemsLinked, $report->productsCreated, $report->itemsToLink]);
        self::assertSame([['Bougie', 'Déco', 800]], array_map(static fn (ProductView $product): array => [$product->name, $product->categoryName, $product->sellingPrice], self::getContainer()->get(ListProductsHandler::class)()));
    }

    public function testRequiresTheServiceToBeAddedAndToImportCatalogues(): void
    {
        try {
            self::getContainer()->get(ImportCatalogueHandler::class)('sumup', self::HEADER);
            self::fail('a service not added imported a catalogue');
        } catch (ServiceNotAdded) {
        }

        $this->expectException(ServiceLacksCapability::class);
        self::getContainer()->get(ImportCatalogueHandler::class)('etsy', self::HEADER);
    }

    /**
     * @param list<string> $skus
     */
    private function searchesByReference(array $skus): int
    {
        $queries = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $queries);
        $queries->reset();

        self::getContainer()->get(ImportCatalogueHandler::class)('sumup', self::HEADER.implode('', array_map(static fn (string $sku): string => "Article $sku,,8.00,,No,,$sku,,\r\n", $skus)));

        $sql = array_column($queries->getData()['default'] ?? [], 'sql');
        self::assertNotEmpty($sql);

        return \count(preg_grep('/FROM product .+\.reference = \?/s', $sql) ?: []);
    }

    private function connect(UnknownItems $unknownItems): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test'], unknownItems: $unknownItems);
    }

    /**
     * @return array<string, ?string>
     */
    private function links(): array
    {
        $links = [];
        foreach (self::getContainer()->get(ListExternalItemsHandler::class)('sumup') as $item) {
            $links[$item->externalRef.'|'.mb_strtolower($item->variation ?? '')] = self::linkLabel($item);
        }
        ksort($links);

        return $links;
    }

    private static function linkLabel(ExternalItemView $item): ?string
    {
        $linked = $item->components[0] ?? null;
        if (null === $linked) {
            return null;
        }

        return null === $linked['variant'] ? $linked['name'] : $linked['name'].' — '.$linked['variant'];
    }
}
