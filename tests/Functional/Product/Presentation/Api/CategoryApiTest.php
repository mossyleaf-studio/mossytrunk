<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CategoryApiTest extends WebTestCase
{
    use SignsInClient;

    public function testCreateWithAColorThenEditNameAndColor(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print', 'color' => '#4f6d8f']);
        self::assertResponseStatusCodeSame(201);
        $created = Json::decode((string) $client->getResponse()->getContent());
        self::assertSame('#4f6d8f', Json::string($created, 'color'));

        $client->jsonRequest('PUT', '/api/categories/'.Json::string($created, 'id'), ['name' => 'Affiche', 'color' => '#c29a2e']);
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('GET', '/api/categories');
        $category = Json::array(Json::decode((string) $client->getResponse()->getContent()), 0);
        self::assertSame(['Affiche', 'PRI', '#c29a2e'], [$category['name'], $category['code'], $category['color']]);
    }

    public function testCodeIsSuggestedThenChosen(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print']);

        $client->jsonRequest('GET', '/api/categories/code-suggestion?name=Pringles');
        self::assertSame('PRI2', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'code'));

        $client->jsonRequest('POST', '/api/categories', ['name' => 'Pringles', 'code' => 'chips']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('CHIPS', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'code'));

        $client->jsonRequest('POST', '/api/categories', ['name' => 'Affiche', 'code' => 'PRI']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testColorMustBeAHexColor(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print']);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');

        $client->jsonRequest('PUT', '/api/categories/'.$id, ['name' => 'Print', 'color' => 'rouge']);

        self::assertResponseStatusCodeSame(422);
        $paths = array_column(Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations'), 'propertyPath');
        self::assertSame(['color'], $paths);
    }

    public function testCreateWithVariantsAndNamesNotPrefixedThenReorderAndPrefix(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print', 'variants' => ['A4', 'A3'], 'prefixesNames' => false]);
        self::assertResponseStatusCodeSame(201);
        $created = Json::decode((string) $client->getResponse()->getContent());
        self::assertSame([['A4', 'A3'], false], [Json::at($created, 'variants'), Json::at($created, 'prefixesNames')]);

        $client->jsonRequest('PUT', '/api/categories/'.Json::string($created, 'id'), ['name' => 'Print', 'color' => '#5b7f3a', 'variants' => ['A5', 'A3', 'A4'], 'prefixesNames' => true]);
        self::assertResponseStatusCodeSame(204);

        self::assertSame([['A5', 'A3', 'A4'], true], [Json::at(self::categories($client), 0, 'variants'), Json::at(self::categories($client), 0, 'prefixesNames')]);
    }

    public function testACategoryWithoutVariantsPrefixesNamesByDefault(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print']);

        $category = Json::array(self::categories($client), 0);

        self::assertSame([[], true], [$category['variants'], $category['prefixesNames']]);
    }

    public function testAVariantUsedByAProductCannotBeDropped(): void
    {
        $client = self::signedInClient();
        $print = CategoriesApi::create($client, 'Print', ['A4', 'A3']);
        $client->jsonRequest('POST', '/api/products', ['name' => 'Forêt', 'sellingPrice' => 1_500, 'categoryId' => $print, 'variants' => ['A4']]);

        $client->jsonRequest('PUT', "/api/categories/$print", ['name' => 'Print', 'color' => '#5b7f3a', 'variants' => ['A3']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('The variant “A4” is still used by products, designs or discounts: remove it from them first.', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
        self::assertSame(['A4', 'A3'], Json::at(self::categories($client), 0, 'variants'));
    }

    public function testVariantsMustNotBeBlank(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print', 'variants' => ['A4', '']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['variants[1]'], array_column(Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations'), 'propertyPath'));

        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print', 'variants' => ['A4', ' ']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('A variant cannot be empty.', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
    }

    public function testRenameAVariantOfTheCategoryAndItsProducts(): void
    {
        $client = self::signedInClient();
        $print = CategoriesApi::create($client, 'Print', ['A4', 'A3']);
        $client->jsonRequest('POST', '/api/products', ['name' => 'Forêt', 'sellingPrice' => 1_500, 'categoryId' => $print, 'variants' => ['A4', 'A3']]);

        $client->jsonRequest('POST', "/api/categories/$print/variant-renaming", ['from' => 'A4', 'to' => 'Grand']);
        self::assertResponseStatusCodeSame(204);

        self::assertSame(['Grand', 'A3'], Json::at(self::categories($client), 0, 'variants'));
        $client->jsonRequest('GET', '/api/products');
        self::assertSame(['Grand', 'A3'], Json::at(Json::decode((string) $client->getResponse()->getContent()), 0, 'variants'));
    }

    public function testAVariantCannotBeRenamedAsAnotherOne(): void
    {
        $client = self::signedInClient();
        $print = CategoriesApi::create($client, 'Print', ['A4', 'A3']);

        $client->jsonRequest('POST', "/api/categories/$print/variant-renaming", ['from' => 'A4', 'to' => 'a3'], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('La variante « a3 » existe déjà pour cette catégorie.', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
    }

    public function testAFormatWithAHiddenCharacterIsRefusedAndTheDashboardStillAnswers(): void
    {
        $client = self::signedInClient();
        $print = CategoriesApi::create($client, 'Print', ['A4']);
        $client->jsonRequest('POST', '/api/products', ['name' => 'Forêt', 'sellingPrice' => 1_500, 'categoryId' => $print, 'variants' => ['A4']]);

        $client->jsonRequest('POST', "/api/categories/$print/variant-renaming", ['from' => 'A4', 'to' => "n\0ul"], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Une variante ne peut pas contenir de caractère invisible (tabulation, saut de ligne…).', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
        $client->jsonRequest('GET', '/api/dashboard');
        self::assertResponseIsSuccessful();
    }

    public function testRenamingNeedsBothVariants(): void
    {
        $client = self::signedInClient();
        $print = CategoriesApi::create($client, 'Print', ['A4']);

        $client->jsonRequest('POST', "/api/categories/$print/variant-renaming", ['from' => '', 'to' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['from', 'to'], array_column(Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations'), 'propertyPath'));
    }

    /**
     * @return array<mixed>
     */
    private static function categories(KernelBrowser $client): array
    {
        $client->jsonRequest('GET', '/api/categories');

        return Json::decode((string) $client->getResponse()->getContent());
    }
}
