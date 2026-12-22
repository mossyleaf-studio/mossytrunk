<?php

declare(strict_types=1);

namespace App\Tests\Functional\Accounting\Presentation\Api;

use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ArtistAuthorApiTest extends WebTestCase
{
    use SignsInClient;

    public function testDeclareAndWithdrawAYear(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/customers', ['kind' => 'private', 'name' => 'Camille Roux']);
        $client->jsonRequest('POST', '/api/commissions', ['customerId' => Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id'), 'title' => 'Portrait', 'date' => '2024-03-02', 'lines' => [['name' => 'Portrait', 'quantity' => 1, 'unitPrice' => 4_500]]]);
        $commission = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $client->jsonRequest('POST', "/api/commissions/$commission/payment", ['paidOn' => '2024-04-01']);

        $client->jsonRequest('PUT', '/api/accounting/artist-author/2024/declaration');
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/accounting/artist-author');
        $years = Json::array(Json::decode((string) $client->getResponse()->getContent()), 'years');
        $year = array_column($years, null, 'year')[2024];
        self::assertIsArray($year);
        self::assertSame([4_500, 'declared', 4_500], [$year['income'], $year['status'], $year['declaredIncome']]);
        self::assertSame([['id' => $commission, 'title' => 'Portrait', 'customerName' => 'Camille Roux', 'date' => '2024-03-02', 'paidOn' => '2024-04-01', 'total' => 4_500]], $year['commissions']);

        $client->jsonRequest('DELETE', '/api/accounting/artist-author/2024/declaration');
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('PUT', '/api/accounting/artist-author/9999/declaration');
        self::assertResponseStatusCodeSame(422);
    }
}
