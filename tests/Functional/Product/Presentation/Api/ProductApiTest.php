<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Presentation\Api;

use App\Product\Domain\CategoryRepository;
use App\Product\Domain\ProductRepository;
use App\Tests\Support\CategoriesApi;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Ulid;

final class ProductApiTest extends WebTestCase
{
    use SignsInClient;

    public function testCreateAndListProducts(): void
    {
        $client = self::signedInClient();
        $tshirt = CategoriesApi::create($client, 'T-shirt', ['M', 'L'], prefixesNames: true);

        $client->jsonRequest('POST', '/api/products', ['name' => 'Mousse', 'sellingPrice' => 2_000, 'variants' => ['S', 'm'], 'categoryId' => $tshirt]);
        self::assertResponseStatusCodeSame(201);

        $client->jsonRequest('GET', '/api/products');
        self::assertResponseIsSuccessful();
        $products = Json::decode((string) $client->getResponse()->getContent());
        self::assertSame('Mousse', Json::at($products, 0, 'name'));
        self::assertSame('T-shirt Mousse', Json::at($products, 0, 'displayName'));
        self::assertSame([$tshirt, 'T-shirt'], [Json::at($products, 0, 'categoryId'), Json::at($products, 0, 'categoryName')]);
        self::assertSame(0, Json::at($products, 0, 'buyingPrice'));
        self::assertSame(['S', 'M'], Json::at($products, 0, 'variants'));

        $client->jsonRequest('GET', '/api/categories');
        self::assertSame(['M', 'L'], Json::at(Json::decode((string) $client->getResponse()->getContent()), 0, 'variants'));
    }

    public function testASupplyIsCreatedWithoutPrice(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client);
        $client->jsonRequest('POST', '/api/products', ['name' => 'Pochette', 'sellingPrice' => 500, 'categoryId' => $category, 'kind' => 'supply']);
        self::assertResponseStatusCodeSame(201);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');

        $client->jsonRequest('GET', "/api/products/$id");
        $product = Json::decode((string) $client->getResponse()->getContent());
        self::assertSame(['supply', 0], [Json::at($product, 'product', 'kind'), Json::at($product, 'product', 'sellingPrice')]);

        $client->jsonRequest('POST', '/api/products', ['name' => 'Pochette', 'categoryId' => $category, 'kind' => 'gift']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testReferenceIsSuggestedThenChosen(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print']);
        $print = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $client->jsonRequest('POST', '/api/products', ['name' => 'Forêt', 'sellingPrice' => 1_500, 'categoryId' => $print]);

        $client->jsonRequest('GET', '/api/products/reference-suggestion?'.http_build_query(['name' => 'Fougère', 'categoryId' => $print]));
        self::assertSame('PRI-FOU', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'reference'));
        $client->jsonRequest('GET', '/api/products/reference-suggestion?'.http_build_query(['name' => 'Forêt', 'categoryId' => $print]));
        self::assertSame('PRI-FOR-2', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'reference'));

        $client->jsonRequest('POST', '/api/products', ['name' => 'Fougère', 'sellingPrice' => 1_500, 'categoryId' => $print, 'reference' => 'PRI-FOUGERE']);
        self::assertResponseStatusCodeSame(201);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');

        $client->jsonRequest('PUT', "/api/products/$id", ['name' => 'Fougère', 'sellingPrice' => 1_500, 'categoryId' => $print, 'reference' => 'PRI-FOR']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testDeleteSelectedProducts(): void
    {
        $client = self::signedInClient();
        $categoryId = CategoriesApi::create($client);
        $ids = [];
        foreach (['Sticker', 'Pin', 'Badge'] as $name) {
            $client->jsonRequest('POST', '/api/products', ['name' => $name, 'sellingPrice' => 400, 'categoryId' => $categoryId]);
            $ids[] = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        }

        $client->jsonRequest('POST', '/api/products/deletion', ['productIds' => []]);
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('POST', '/api/products/deletion', ['productIds' => [$ids[0], $ids[1]]]);
        self::assertResponseIsSuccessful();
        self::assertSame(['deleted' => 2], Json::decode((string) $client->getResponse()->getContent()));

        $client->jsonRequest('GET', '/api/products');
        $listed = $client->getResponse();
        $products = Json::decode((string) $listed->getContent());
        self::assertSame([$ids[2]], array_map(static fn (mixed $product): string => Json::string($product, 'id'), $products));
    }

    public function testMoveAProductIntoANewOneAsAVariant(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/products', ['name' => 'Mug Lichen', 'sellingPrice' => 1_200, 'categoryId' => CategoriesApi::create($client)]);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');

        $client->jsonRequest('POST', "/api/products/{$id}/move-variant", ['targetVariant' => 'Lichen']);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('POST', "/api/products/{$id}/move-variant", ['newProductName' => 'Mug', 'targetVariant' => 'Lichen']);
        self::assertResponseIsSuccessful();
        $client->jsonRequest('GET', '/api/products');
        $products = Json::decode((string) $client->getResponse()->getContent());
        self::assertSame([['Mug', ['Lichen']]], array_map(static fn (mixed $product): array => [Json::at($product, 'name'), Json::at($product, 'variants')], $products));
    }

    public function testAMoveWithoutDestinationNamesTheFieldToFill(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/products', ['name' => 'Mug Lichen', 'sellingPrice' => 1_200, 'categoryId' => CategoriesApi::create($client)]);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');

        foreach (['newProductName' => ['newProductName' => '  '], 'targetProductId' => ['targetProductId' => null]] as $field => $payload) {
            $client->jsonRequest('POST', "/api/products/{$id}/move-variant", $payload);
            self::assertResponseStatusCodeSame(422);
            self::assertSame([$field], array_column(Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations'), 'propertyPath'));
        }
    }

    public function testANewVariantLongerThanOneHundredCharactersIsRefused(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client);
        $limit = str_repeat('é', 100);
        $held = $limit.' · '.str_repeat('o', 100);
        $client->jsonRequest('POST', '/api/categories', ['name' => 'Poster', 'variants' => [$limit]]);
        $poster = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $product = ['name' => 'Mousse', 'sellingPrice' => 500, 'categoryId' => $category];

        $client->jsonRequest('POST', '/api/products', [...$product, 'variants' => [$limit.'é']]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('100', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
        $client->jsonRequest('POST', '/api/products', [...$product, 'name' => 'Combo', 'categoryId' => $poster, 'variants' => [$held]]);
        self::assertResponseStatusCodeSame(201);
        $client->jsonRequest('POST', '/api/products', [...$product, 'variants' => [$limit]]);
        self::assertResponseStatusCodeSame(201);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');

        $client->jsonRequest('PUT', "/api/products/$id", [...$product, 'variants' => [$limit, $limit.'x']]);
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$id], 'addVariants' => [$limit.'x']]);
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('GET', "/api/products/$id");
        self::assertSame([$limit], Json::at(Json::decode((string) $client->getResponse()->getContent()), 'product', 'variants'));
    }

    public function testAFormatAndVariantTogetherHoldTwoHundredAndFiftyFiveCharacters(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client, 'Poster', ['A4']);
        $held = str_repeat('o', 200);
        $client->jsonRequest('POST', '/api/products', ['name' => 'Mousse', 'sellingPrice' => 500, 'categoryId' => $category, 'variants' => ['A4']]);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        self::getContainer()->get(ProductRepository::class)->get(Ulid::fromString($id))->replaceVariants([$held]);
        self::getContainer()->get(CategoryRepository::class)->get(Ulid::fromString($category))->defineVariants(['A4', str_repeat('f', 53), str_repeat('f', 52)]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$id], 'addVariants' => [str_repeat('f', 53)]]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('255', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
        $client->jsonRequest('PUT', "/api/products/$id", ['name' => 'Mousse', 'sellingPrice' => 500, 'categoryId' => $category, 'variants' => [str_repeat('f', 53).' · '.$held]]);
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$id], 'addVariants' => [str_repeat('f', 52)]]);
        self::assertResponseIsSuccessful();
    }

    public function testALongFormatTheCategoryAlreadyHoldsCanBeSold(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client, 'Poster', ['A4']);
        $long = str_repeat('f', 150);
        $client->jsonRequest('POST', '/api/products', ['name' => 'Mousse', 'sellingPrice' => 500, 'categoryId' => $category, 'variants' => ['A4']]);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        self::getContainer()->get(CategoryRepository::class)->get(Ulid::fromString($category))->defineVariants(['A4', $long]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->jsonRequest('PUT', "/api/products/$id", ['name' => 'Mousse', 'sellingPrice' => 500, 'categoryId' => $category, 'variants' => ['A4', $long]]);
        self::assertResponseIsSuccessful();
        $client->jsonRequest('POST', '/api/products', ['name' => 'Lichen', 'sellingPrice' => 500, 'categoryId' => $category, 'variants' => ['A4']]);
        $other = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$other], 'addVariants' => [$long]]);
        self::assertResponseIsSuccessful();
    }

    public function testInvalidPayloadReturnsViolationsAndACategoryIsRequired(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/products', ['name' => '', 'sellingPrice' => -5]);

        self::assertResponseStatusCodeSame(422);
        $body = Json::decode((string) $client->getResponse()->getContent());
        self::assertEqualsCanonicalizing(['name', 'sellingPrice', 'categoryId'], array_column(Json::array($body, 'violations'), 'propertyPath'));
    }

    public function testBusinessRuleViolationReturnsDetail(): void
    {
        $client = self::signedInClient();
        $categoryId = CategoriesApi::create($client);
        $client->jsonRequest('POST', '/api/products', ['name' => 'T-shirt', 'sellingPrice' => 2_000, 'categoryId' => $categoryId]);
        $client->jsonRequest('GET', '/api/products');
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 0, 'id');

        $client->jsonRequest('PUT', "/api/products/$id", ['name' => 'T-shirt', 'sellingPrice' => 2_000, 'categoryId' => $categoryId, 'variants' => ['S', 'S ']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('The variant “S” already exists for this product.', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));

        $client->jsonRequest('PUT', "/api/products/$id", ['name' => 'T-shirt', 'sellingPrice' => 2_000, 'categoryId' => $categoryId, 'variants' => ['S', 'S ']], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('La variante « S » existe déjà pour ce produit.', Json::string(Json::decode((string) $client->getResponse()->getContent()), 'detail'));
    }

    public function testChangingTheCategoryInBatchNeedsACategory(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/products', ['name' => 'Mousse', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client)]);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');

        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$id], 'changeCategory' => true]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([['categoryId', 'Choose a category.']], array_map(
            static fn (mixed $violation): array => [Json::at($violation, 'propertyPath'), Json::at($violation, 'title')],
            Json::array(Json::decode((string) $client->getResponse()->getContent()), 'violations'),
        ));

        $sticker = CategoriesApi::create($client, 'Sticker', prefixesNames: true);
        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$id], 'changeCategory' => true, 'categoryId' => $sticker]);
        self::assertResponseIsSuccessful();
        $client->jsonRequest('GET', '/api/products');
        self::assertSame('Sticker Mousse', Json::at(Json::decode((string) $client->getResponse()->getContent()), 0, 'displayName'));
    }

    public function testTheLowStockAlertIsSetInBatch(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/products', ['name' => 'Mousse', 'sellingPrice' => 400, 'categoryId' => CategoriesApi::create($client)]);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');

        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$id], 'lowStockThreshold' => -1]);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$id], 'sellingPrice' => 500, 'priceSince' => 'hier']);
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$id], 'sellingPrice' => 500, 'priceSince' => '2999-01-01']);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('POST', '/api/products/batch', ['productIds' => [$id], 'lowStockThreshold' => 4]);
        self::assertResponseIsSuccessful();
        $client->jsonRequest('GET', '/api/products');
        self::assertSame(4, Json::at(Json::decode((string) $client->getResponse()->getContent()), 0, 'lowStockThreshold'));
    }

    public function testTheListShowsTheStockOfEachVariant(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/products', ['name' => 'Forêt', 'sellingPrice' => 1_500, 'categoryId' => CategoriesApi::create($client, 'Print', ['A4', 'A3']), 'variants' => ['A4', 'A3'], 'lowStockThreshold' => 2]);
        $id = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
        $client->jsonRequest('POST', '/api/stock/restock', ['productId' => $id, 'variant' => 'A4', 'quantity' => 5, 'totalPaid' => 1_000]);

        $client->jsonRequest('GET', '/api/products');

        $product = Json::array(Json::decode((string) $client->getResponse()->getContent()), 0);
        self::assertSame([
            ['variant' => 'A4', 'onHand' => 5, 'low' => false, 'negative' => false],
            ['variant' => 'A3', 'onHand' => 0, 'low' => true, 'negative' => false],
        ], $product['stock']);
        self::assertSame([5, true, false], [$product['onHand'], $product['lowStock'], $product['negativeStock']]);
    }
}
