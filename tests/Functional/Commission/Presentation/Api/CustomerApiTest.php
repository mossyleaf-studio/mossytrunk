<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commission\Presentation\Api;

use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CustomerApiTest extends WebTestCase
{
    use SignsInClient;

    public function testCreateEditAndDelete(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/customers', [
            'kind' => 'business',
            'name' => 'Maison Lune',
            'contact' => ['email' => 'bonjour@maison-lune.test', 'phone' => '06 00 00 00 00'],
            'address' => ['street' => '3 rue des Lilas', 'postcode' => '69001', 'city' => 'Lyon', 'country' => 'France'],
            'business' => ['contactName' => 'Alex Martin', 'siret' => '123 456 789 00012', 'vatNumber' => 'FR00123456789'],
        ]);
        self::assertResponseStatusCodeSame(201);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');

        $client->jsonRequest('GET', '/api/customers');
        $customer = Json::at(Json::decode((string) $client->getResponse()->getContent()), 0);
        self::assertSame('12345678900012', Json::at($customer, 'business', 'siret'));
        self::assertSame('Lyon', Json::at($customer, 'address', 'city'));

        $client->jsonRequest('PUT', "/api/customers/$id", ['kind' => 'private', 'name' => 'Alex Martin']);
        self::assertResponseIsSuccessful();
        $customer = Json::decode((string) $client->getResponse()->getContent());
        self::assertSame('private', Json::at($customer, 'kind'));
        self::assertNull(Json::at($customer, 'business', 'siret'));
        self::assertNull(Json::at($customer, 'address', 'city'));

        $client->jsonRequest('DELETE', "/api/customers/$id");
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/customers');
        self::assertSame([], Json::decode((string) $client->getResponse()->getContent()));
    }

    public function testAnUnknownCustomerIsNamedInTheNotFoundMessage(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('DELETE', '/api/customers/01ARZ3NDEKTSV4RRFFQ69G5FAV');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('Customer not found (01ARZ3NDEKTSV4RRFFQ69G5FAV).', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
    }

    public function testAWrongSiretOrEmailIsRefusedOnItsField(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/customers', ['kind' => 'business', 'name' => 'Maison Lune', 'contact' => ['email' => 'lune'], 'business' => ['siret' => '123']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['contact.email', 'business.siret'], array_column(Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations'), 'propertyPath'));
    }
}
