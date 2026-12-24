<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Presentation\Api;

use App\Integration\Application\ExternalSale;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Shared\Domain\Money;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ImportRefusedSaleApiTest extends WebTestCase
{
    use SignsInClient;

    public function testARefusedSaleIsListedWithItsReason(): void
    {
        $client = self::signedInClient();
        $client->disableReboot();
        $client->jsonRequest('POST', '/api/services', ['service' => 'sumup', 'fields' => ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']]);
        $client->jsonRequest('POST', '/api/events', ['name' => 'Salon', 'location' => 'Lyon', 'startDate' => '2030-03-14', 'endDate' => '2030-03-15']);
        $line = [ExternalSales::line('Badge', Money::cents(300))];
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([new ExternalSale('BAD', 'BAD', new \DateTimeImmutable('2030-03-14T10:00:00+00:00'), $line, Money::cents(300), Money::cents(-1))]);

        $client->jsonRequest('POST', '/api/services/sumup/import');

        self::assertResponseIsSuccessful();
        $report = Json::decode((string) $client->getResponse()->getContent());
        self::assertSame(['BAD', '2030-03-14T10:00:00+00:00'], [Json::at($report, 'refused', 0, 'reference'), Json::at($report, 'refused', 0, 'placedAt')]);
        self::assertStringNotContainsString('order.', Json::string($report, 'refused', 0, 'reason'));
    }
}
