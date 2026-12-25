<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application\ImportSales;

use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\ImportSales\FetchedSales;
use App\Integration\Application\ImportSales\SaleAttempts;
use App\Integration\Application\ImportSales\ServiceSales;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Shared\Application\IsolatedChange;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\ExternalSales;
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

    private function serviceSales(string $service): FetchedSales
    {
        $opened = self::getContainer()->get(ConnectionOpening::class)->ofService($service);
        $serviceSales = self::getContainer()->get(ServiceSales::class);

        return $serviceSales->settle($opened, $serviceSales->read($opened), new SaleAttempts(self::getContainer()->get(IsolatedChange::class)));
    }
}
