<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Connector;

use App\Integration\Application\Credentials;
use App\Integration\Application\ExternalSale;
use App\Integration\Infrastructure\Connector\Etsy\EtsyConnector;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class EtsyConnectorSalesTest extends KernelTestCase
{
    public function testSalesCarryTheFeesOfTheLedgerAndTheMappedReceipts(): void
    {
        $sales = $this->sales(null);

        self::assertSame(['ETSY-3100000001', 'ETSY-3100000002'], array_map(static fn (ExternalSale $sale): string => $sale->reference, $sales));
        self::assertSame([351, null], array_map(static fn (ExternalSale $sale): ?int => $sale->fee?->amount(), $sales));
        self::assertSame([2_500, 250], [$sales[0]->charged->amount(), $sales[0]->shipping->amount()]);
        self::assertSame(['1500000001', '1500000002'], array_map(static fn ($line): string => $line->externalRef, $sales[0]->lines));
    }

    public function testASinceDateLeavesOutOlderReceiptsWithoutChangingTheFeesOfTheOthers(): void
    {
        $sales = $this->sales(new \DateTimeImmutable('@1893500000'));

        self::assertSame(['ETSY-3100000002'], array_map(static fn (ExternalSale $sale): string => $sale->reference, $sales));
        self::assertNull($sales[0]->fee);
    }

    /**
     * @return list<ExternalSale>
     */
    private function sales(?\DateTimeImmutable $since): array
    {
        $credentials = new Credentials(['keystring' => 'keystring123', 'shared_secret' => 'shared-secret'], 'token', null, '42');

        return array_values([...self::getContainer()->get(EtsyConnector::class)->sales($credentials, $since)]);
    }
}
