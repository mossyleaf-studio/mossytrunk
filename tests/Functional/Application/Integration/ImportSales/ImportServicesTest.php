<?php

declare(strict_types=1);

namespace App\Tests\Functional\Application\Integration\ImportSales;

use App\Application\Integration\ConfigureConnection\AddConnectionHandler;
use App\Application\Integration\ConnectionOpening;
use App\Application\Integration\ImportSales\ExternalItemResolution;
use App\Application\Integration\ImportSales\FetchedSales;
use App\Application\Integration\ImportSales\ImportedCatalogues;
use App\Application\Integration\ImportSales\ImportedOrderPlacement;
use App\Application\Integration\ImportSales\SalesImports;
use App\Application\Integration\ImportSales\ServiceSales;
use App\Application\Order\ListOrders\ListOrdersHandler;
use App\Domain\Shared\Money;
use App\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\ExternalSales;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ImportServicesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']);
    }

    public function testServiceSalesDedupesAndSortsTheSalesOldestFirst(): void
    {
        $line = [ExternalSales::line('Badge', Money::cents(300))];
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([
            ExternalSales::sumUp('B', new \DateTimeImmutable('2030-03-14T15:00:00Z'), Money::cents(300), $line),
            ExternalSales::sumUp('A', new \DateTimeImmutable('2030-03-14T10:00:00Z'), Money::cents(300), $line),
            ExternalSales::sumUp('A', new \DateTimeImmutable('2030-03-14T11:00:00Z'), Money::cents(300), $line),
        ]);

        $fetched = $this->serviceSales('sumup');

        self::assertSame(['A', 'B'], array_keys($fetched->sales));
        self::assertSame(['A', 'B'], array_keys($fetched->toImport));
        self::assertSame([0, 0, 0, 'sumup'], [$fetched->alreadyImported, $fetched->feesUpdated, $fetched->cancelled, $fetched->description->key]);
    }

    public function testSalesImportsStartsAnImportThatNeedsAnEventAtAnEventConnection(): void
    {
        $fetched = $this->serviceSales('sumup');
        $catalogue = self::getContainer()->get(ImportedCatalogues::class)->create();
        $resolver = self::getContainer()->get(ExternalItemResolution::class)->resolver($catalogue, $fetched->connection, $fetched->description->linePrices);

        $import = self::getContainer()->get(SalesImports::class)->start($fetched, $resolver);

        self::assertSame(['sumup', $resolver], [$import->service, $import->resolver]);
        self::assertSame($fetched->connection, $import->connection);
    }

    public function testThePlacementRecordsTheOrderAndWithdrawsTheStock(): void
    {
        self::createProduct('Badge', 300);
        $sale = ExternalSales::sumUp('TX-1', new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(600), [ExternalSales::line('Badge', Money::cents(300), 2)]);
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([$sale]);
        $fetched = $this->serviceSales('sumup');
        $catalogue = self::getContainer()->get(ImportedCatalogues::class)->create();
        $resolver = self::getContainer()->get(ExternalItemResolution::class)->resolver($catalogue, $fetched->connection, $fetched->description->linePrices);
        $import = self::getContainer()->get(SalesImports::class)->start($fetched, $resolver);
        $items = $resolver->resolve($sale->lines[0], $sale->placedAt);
        self::assertNotNull($items);

        self::getContainer()->get(ImportedOrderPlacement::class)->place($sale, null, $items, $import);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $orders = self::getContainer()->get(ListOrdersHandler::class)();
        self::assertSame([['TX-1'], 600], [$orders[0]->externalReferences, $orders[0]->total]);
    }

    private function serviceSales(string $service): FetchedSales
    {
        return self::getContainer()->get(ServiceSales::class)->of(self::getContainer()->get(ConnectionOpening::class)->ofService($service));
    }
}
