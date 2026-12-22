<?php

declare(strict_types=1);

namespace App\Tests\Functional\Purchasing\Presentation\Api;

use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SupplierApiTest extends WebTestCase
{
    use SignsInClient;

    public function testASupplierKeepsItsOptionalLeadTime(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/suppliers', ['name' => 'Imprimerie du Lac']);
        $client->jsonRequest('POST', '/api/suppliers', ['name' => 'Cartonnerie', 'leadDays' => 10]);
        self::assertResponseStatusCodeSame(201);
        $supplierId = Json::string(self::body($client), 'id');

        self::assertSame([10, null], array_column(self::suppliers($client), 'leadDays'));

        $client->jsonRequest('PUT', "/api/suppliers/$supplierId", ['name' => 'Cartonnerie', 'leadDays' => 15]);
        self::assertResponseIsSuccessful();
        self::assertSame(15, Json::at(self::body($client), 'leadDays'));
        self::assertSame(15, Json::at(self::suppliers($client), 0, 'leadDays'));

        $client->jsonRequest('PUT', "/api/suppliers/$supplierId", ['name' => 'Cartonnerie', 'leadDays' => 0]);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('PUT', "/api/suppliers/$supplierId", ['name' => 'Cartonnerie']);
        self::assertNull(Json::at(self::body($client), 'leadDays'));
        self::assertNull(Json::at(self::suppliers($client), 0, 'leadDays'));
    }

    /**
     * @return array<mixed>
     */
    private static function suppliers(KernelBrowser $client): array
    {
        $client->jsonRequest('GET', '/api/suppliers');

        return self::body($client);
    }

    /**
     * @return array<mixed>
     */
    private static function body(KernelBrowser $client): array
    {
        return Json::decode((string) $client->getResponse()->getContent());
    }
}
