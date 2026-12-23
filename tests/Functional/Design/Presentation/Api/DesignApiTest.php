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

    public function testFromFormatToProduct(): void
    {
        $client = self::signedInClient();
        $postcard = CategoriesApi::create($client, 'Carte postale');
        $client->jsonRequest('POST', '/api/formats', ['name' => 'Carte postale', 'categoryId' => $postcard, 'sellingPrice' => 250, 'adaptations' => ['Marges 5 mm']]);
        self::assertResponseStatusCodeSame(201);
        $formatId = Json::string(self::body($client), 'id');

        $client->jsonRequest('POST', '/api/designs', ['name' => 'Clairière']);
        $designId = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', "/api/designs/$designId/renditions", ['formatId' => $formatId]);
        $renditionId = Json::string(self::body($client), 'id');

        $client->jsonRequest('POST', "/api/designs/$designId/validation");
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('PUT', "/api/designs/$designId/renditions/$renditionId/adaptations", ['adaptation' => 'Marges 5 mm', 'done' => true]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('POST', "/api/designs/$designId/validation");
        self::assertSame(1, self::body($client)['productsCreated']);

        $client->jsonRequest('GET', '/api/products');
        self::assertSame('Clairière', Json::at(self::body($client), 0, 'name'));

        $client->jsonRequest('GET', '/api/designs');
        self::assertSame('validated', Json::at(self::body($client), 'standalone', 0, 'status'));
    }

    public function testAFormatIsDeletedOnceNoDesignIsDeclinedOnIt(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/formats', ['name' => 'Carte postale', 'categoryId' => CategoriesApi::create($client, 'Carte postale'), 'sellingPrice' => 250]);
        $formatId = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', '/api/designs', ['name' => 'Clairière']);
        $designId = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', "/api/designs/$designId/renditions", ['formatId' => $formatId]);
        $renditionId = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', "/api/designs/$designId/validation");

        $client->jsonRequest('DELETE', "/api/formats/$formatId");
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('DELETE', "/api/designs/$designId/renditions/$renditionId");
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('DELETE', "/api/formats/$formatId");
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('GET', '/api/formats');
        self::assertSame([], self::body($client));
        $client->jsonRequest('GET', '/api/products');
        self::assertSame('Clairière', Json::at(self::body($client), 0, 'name'));
    }

    public function testAFormatAndARenditionAreAdjusted(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client, 'Carte postale');
        $client->jsonRequest('POST', '/api/formats', ['name' => 'Carte', 'categoryId' => $category, 'sellingPrice' => 250]);
        $formatId = Json::string(self::body($client), 'id');

        $client->jsonRequest('PUT', "/api/formats/$formatId", ['name' => 'Carte double', 'categoryId' => $category, 'sellingPrice' => 400, 'adaptations' => ['Pli']]);
        self::assertResponseIsSuccessful();
        $client->jsonRequest('GET', '/api/formats');
        self::assertSame(['Carte double', 400, ['Pli']], [Json::at(self::body($client), 0, 'name'), Json::at(self::body($client), 0, 'sellingPrice'), Json::at(self::body($client), 0, 'adaptations')]);

        $client->jsonRequest('POST', '/api/designs', ['name' => 'Clairière']);
        $designId = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', "/api/designs/$designId/renditions", ['formatId' => $formatId]);
        $renditionId = Json::string(self::body($client), 'id');
        $client->jsonRequest('PUT', "/api/designs/$designId/renditions/$renditionId", ['productName' => 'Sous-bois', 'sellingPrice' => 500]);
        self::assertResponseIsSuccessful();
        $client->jsonRequest('GET', "/api/designs/$designId");
        self::assertSame(['Sous-bois', 500], [Json::at(self::body($client), 'renditions', 0, 'productName'), Json::at(self::body($client), 'renditions', 0, 'sellingPrice')]);
    }

    public function testFormatNeedsANameAndACategory(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/formats', ['name' => '', 'sellingPrice' => -1]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['name', 'categoryId', 'sellingPrice'], array_column(Json::array(self::body($client), 'violations'), 'propertyPath'));
    }

    public function testADesignDeclaresRenamesArchivesAndRemovesItsVariants(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/designs', ['name' => 'Clairière', 'variants' => ['Vert']]);
        $designId = Json::string(self::body($client), 'id');

        $client->jsonRequest('POST', "/api/designs/$designId/variants", ['label' => 'Rouge']);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('POST', "/api/designs/$designId/variant-renaming", ['from' => 'Rouge', 'to' => 'Brique']);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('PUT', "/api/designs/$designId/variant-archiving", ['label' => 'Vert', 'archived' => true]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', "/api/designs/$designId");
        self::assertSame([['Vert', 'Brique'], ['Vert']], [Json::at(self::body($client), 'variants'), Json::at(self::body($client), 'archivedVariants')]);

        $client->jsonRequest('POST', "/api/designs/$designId/variant-removal", ['label' => 'Vert']);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', "/api/designs/$designId");
        self::assertSame(['Brique'], Json::at(self::body($client), 'variants'));
        $client->jsonRequest('POST', "/api/designs/$designId/variants", ['label' => 'brique']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testAVariantRequestNamesItsVariant(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/designs', ['name' => 'Clairière']);
        $designId = Json::string(self::body($client), 'id');

        foreach ([
            ['POST', 'variants', [], ['label']],
            ['POST', 'variant-renaming', [], ['from', 'to']],
            ['PUT', 'variant-archiving', [], ['label', 'archived']],
            ['POST', 'variant-removal', ['label' => str_repeat('a', 101)], ['label']],
        ] as [$method, $path, $body, $refused]) {
            $client->jsonRequest($method, "/api/designs/$designId/$path", $body);
            self::assertResponseStatusCodeSame(422);
            self::assertSame($refused, array_column(Json::array(self::body($client), 'violations'), 'propertyPath'));
        }
        $client->jsonRequest('POST', '/api/designs', ['name' => 'Lichen', 'variants' => [' ']]);
        self::assertResponseStatusCodeSame(422);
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

    public function testAnExistingProductGetsANewDesignOrJoinsOne(): void
    {
        $client = self::signedInClient();
        $sticker = self::format($client, 'Sticker');
        $print = self::format($client, 'Print');
        $client->jsonRequest('POST', '/api/design-collections', ['name' => 'Sous-bois']);
        $collectionId = Json::string(self::body($client), 'id');
        [$heron, $loutre, $aigrette] = array_map(static fn (string $name): string => self::product($client, $name), ['Héron', 'Loutre', 'Aigrette']);

        $client->jsonRequest('POST', "/api/products/$heron/design", ['formatId' => $sticker, 'collectionId' => $collectionId]);
        self::assertResponseStatusCodeSame(201);
        $inCollection = Json::string(self::body($client), 'designId');
        $client->jsonRequest('POST', "/api/products/$loutre/design", ['formatId' => $sticker]);
        $standalone = Json::string(self::body($client), 'designId');
        $client->jsonRequest('POST', "/api/products/$aigrette/attach-design", ['formatId' => $print, 'designId' => $inCollection]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame($inCollection, Json::string(self::body($client), 'designId'));

        $client->jsonRequest('GET', '/api/designs');
        self::assertSame([$inCollection, 'Héron'], [Json::at(self::body($client), 'collections', 0, 'designs', 0, 'id'), Json::at(self::body($client), 'collections', 0, 'designs', 0, 'name')]);
        self::assertSame($standalone, Json::at(self::body($client), 'standalone', 0, 'id'));
        $client->jsonRequest('GET', "/api/products/$aigrette");
        self::assertSame(['id' => $inCollection, 'name' => 'Héron'], Json::at(self::body($client), 'design'));
    }

    private static function format(KernelBrowser $client, string $name): string
    {
        $client->jsonRequest('POST', '/api/formats', ['name' => $name, 'categoryId' => CategoriesApi::create($client, $name), 'sellingPrice' => 400]);

        return Json::string(self::body($client), 'id');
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
