<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DesignApiTest extends WebTestCase
{
    use SignsInClient;

    public function testFromCategoryToProduct(): void
    {
        $client = self::signedInClient();
        $print = CategoriesApi::create($client, 'Print', ['15x15', '8x8']);
        $client->jsonRequest('POST', '/api/designs', ['name' => 'Clairière', 'variants' => ['Vert']]);
        $designId = Json::string(self::body($client), 'id');

        $client->jsonRequest('POST', "/api/designs/$designId/renditions", ['categoryId' => $print]);
        self::assertResponseStatusCodeSame(201);
        $renditionId = Json::string(self::body($client), 'id');
        $client->jsonRequest('PUT', "/api/designs/$designId/renditions/$renditionId", ['productName' => 'Clairière mate', 'formatPrices' => ['8x8' => 350]]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', "/api/designs/$designId");
        self::assertSame(['Clairière mate', 350, [['name' => '8x8', 'price' => 350]]], [
            Json::at(self::body($client), 'renditions', 0, 'productName'),
            Json::at(self::body($client), 'renditions', 0, 'sellingPrice'),
            Json::at(self::body($client), 'renditions', 0, 'formats'),
        ]);

        $client->jsonRequest('POST', "/api/designs/$designId/validation");
        self::assertSame(1, self::body($client)['productsCreated']);
        $client->jsonRequest('GET', '/api/products');
        self::assertSame(['8x8 · Vert'], Json::at(self::body($client), 0, 'variants'));
        $client->jsonRequest('GET', '/api/designs');
        self::assertSame('validated', Json::at(self::body($client), 'standalone', 0, 'status'));
    }

    public function testTheVariantsOfADesignAreAddedRenamedArchivedAndRemoved(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/designs', ['name' => 'Clairière']);
        $designId = Json::string(self::body($client), 'id');

        $client->jsonRequest('POST', "/api/designs/$designId/variants", ['label' => 'Vert']);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('POST', "/api/designs/$designId/variants", ['label' => 'Rouge']);
        $client->jsonRequest('POST', "/api/designs/$designId/variant-renaming", ['from' => 'Vert', 'to' => 'Sapin']);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('PUT', "/api/designs/$designId/variant-archiving", ['label' => 'Sapin', 'archived' => true]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('POST', "/api/designs/$designId/variant-removal", ['label' => 'Rouge']);
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('GET', "/api/designs/$designId");
        self::assertSame([['Sapin'], ['Sapin']], [Json::at(self::body($client), 'variants'), Json::at(self::body($client), 'archivedVariants')]);
    }

    public function testInvalidPayloadsAreRefused(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/designs', ['name' => 'Clairière']);
        $designId = Json::string(self::body($client), 'id');
        $unknown = '01JQ0000000000000000000000';

        foreach ([
            ['POST', "/api/designs/$designId/renditions", [], 'categoryId'],
            ['PUT', "/api/designs/$designId/renditions/$unknown", ['productName' => 'X', 'formatPrices' => ['' => -1]], 'formatPrices[]'],
            ['POST', "/api/designs/$designId/variants", ['label' => ' '], 'label'],
            ['POST', "/api/designs/$designId/variant-renaming", ['from' => 'Vert', 'to' => ''], 'to'],
            ['PUT', "/api/designs/$designId/variant-archiving", ['label' => 'Vert'], 'archived'],
        ] as [$method, $url, $payload, $property]) {
            $client->jsonRequest($method, $url, $payload);
            self::assertResponseStatusCodeSame(422);
            self::assertContains($property, array_column(Json::array(self::body($client), 'violations'), 'propertyPath'), $url);
        }

        $client->jsonRequest('PUT', "/api/designs/$designId/renditions/$unknown", ['productName' => 'X', 'formatPrices' => ['A3' => null]]);
        self::assertSame(['formatPrices[A3]' => 'The selling price is required.'], array_column(Json::array(self::body($client), 'violations'), 'title', 'propertyPath'));
    }

    public function testDeletingACollectionKeepsItsDesignsWithoutCollection(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/design-collections', ['name' => 'Automne']);
        $collectionId = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', '/api/designs', ['name' => 'Clairière', 'collectionId' => $collectionId]);

        $client->jsonRequest('DELETE', "/api/design-collections/$collectionId");
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('GET', '/api/designs');
        self::assertSame([], Json::array(self::body($client), 'collections'));
        self::assertSame('Clairière', Json::string(self::body($client), 'standalone', 0, 'name'));
    }

    public function testValidatingADeletedCollectionIsNotFound(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/design-collections', ['name' => 'Automne']);
        $collectionId = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', "/api/design-collections/$collectionId/validation");
        self::assertSame(0, self::body($client)['productsCreated']);
        $client->jsonRequest('DELETE', "/api/design-collections/$collectionId");

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/validation");

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnExistingProductGetsANewDesignOrJoinsOne(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/design-collections', ['name' => 'Sous-bois']);
        $collectionId = Json::string(self::body($client), 'id');
        [$heron, $loutre, $aigrette] = array_map(static fn (string $name): string => self::product($client, $name), ['Héron', 'Loutre', 'Aigrette']);

        $client->jsonRequest('POST', "/api/products/$heron/design", ['collectionId' => $collectionId]);
        self::assertResponseStatusCodeSame(201);
        $inCollection = Json::string(self::body($client), 'designId');
        $client->jsonRequest('POST', "/api/products/$loutre/design", []);
        $standalone = Json::string(self::body($client), 'designId');
        $client->jsonRequest('POST', "/api/products/$aigrette/attach-design", ['designId' => $inCollection]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame($inCollection, Json::string(self::body($client), 'designId'));

        $client->jsonRequest('GET', '/api/designs');
        self::assertSame([$inCollection, 'Héron'], [Json::at(self::body($client), 'collections', 0, 'designs', 0, 'id'), Json::at(self::body($client), 'collections', 0, 'designs', 0, 'name')]);
        self::assertSame($standalone, Json::at(self::body($client), 'standalone', 0, 'id'));
        $client->jsonRequest('GET', "/api/products/$aigrette");
        self::assertSame(['id' => $inCollection, 'name' => 'Héron'], Json::at(self::body($client), 'design'));
    }

    private static function product(KernelBrowser $client, string $name): string
    {
        $client->jsonRequest('POST', '/api/products', ['name' => $name, 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client, "Type $name")]);

        return Json::string(self::body($client), 'id');
    }

    /**
     * @return array<mixed>
     */
    private static function body(KernelBrowser $client): array
    {
        return Json::decode((string) $client->getResponse()->getContent());
    }
}
