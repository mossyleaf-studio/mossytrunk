<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ArchiveApiTest extends WebTestCase
{
    use SignsInClient;

    public function testAProductIsArchivedThenRestored(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/products', ['name' => 'Mousse', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client)]);
        $id = Json::string(self::body($client), 'id');

        $client->jsonRequest('PUT', "/api/products/$id/archive");
        self::assertResponseStatusCodeSame(204);
        self::assertSame([true, true], self::archiveState($client));

        $client->jsonRequest('DELETE', "/api/products/$id/archive");
        self::assertResponseStatusCodeSame(204);
        self::assertSame([false, false], self::archiveState($client));
    }

    public function testArchivingACategoryArchivesItsProductsAndItsVariantsCanBeArchived(): void
    {
        $client = self::signedInClient();
        $print = CategoriesApi::create($client, 'Print', ['A5', 'A4']);
        $client->jsonRequest('POST', '/api/products', ['name' => 'Forêt', 'sellingPrice' => 1_500, 'variants' => ['A5', 'A4'], 'categoryId' => $print]);

        $client->jsonRequest('PUT', "/api/categories/$print", ['name' => 'Print', 'color' => '#4f6d8f', 'archivedVariants' => ['a5']]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/products');
        self::assertSame(['A4'], Json::array(self::body($client), 0, 'activeVariants'));

        $client->jsonRequest('PUT', "/api/categories/$print/archive");
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/categories');
        self::assertSame([true, ['A5']], [Json::at(self::body($client), 0, 'archived'), Json::array(self::body($client), 0, 'archivedVariants')]);
        self::assertSame([true, false], self::archiveState($client));
    }

    public function testACategoryIsDeletedOnlyWhenNothingUsesIt(): void
    {
        $client = self::signedInClient();
        $print = CategoriesApi::create($client, 'Print');
        $sticker = CategoriesApi::create($client, 'Sticker');
        $client->jsonRequest('POST', '/api/products', ['name' => 'Mousse', 'sellingPrice' => 400, 'categoryId' => $sticker]);

        $client->jsonRequest('DELETE', "/api/categories/$sticker");
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('DELETE', "/api/categories/$print");
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/categories');
        self::assertSame(['Sticker'], array_column(self::body($client), 'name'));
    }

    /**
     * @return array{mixed, mixed}
     */
    private static function archiveState(KernelBrowser $client): array
    {
        $client->jsonRequest('GET', '/api/products');

        return [Json::at(self::body($client), 0, 'archived'), Json::at(self::body($client), 0, 'archivedItself')];
    }

    /**
     * @return array<mixed>
     */
    private static function body(KernelBrowser $client): array
    {
        return Json::decode((string) $client->getResponse()->getContent());
    }
}
