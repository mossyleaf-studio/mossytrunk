<?php

declare(strict_types=1);

namespace App\Tests\Functional\Reference\Presentation\Api;

use App\Tests\Support\CategoriesApi;
use App\Tests\Support\CountsQueries;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ProductReferenceQueryCountTest extends WebTestCase
{
    use CountsQueries;
    use SignsInClient;

    public function testProductReferencesDoNotQueryOncePerProductOfTheSameName(): void
    {
        $client = self::signedInClient();
        $category = CategoriesApi::create($client);
        $product = ['name' => 'Forêt', 'sellingPrice' => 400, 'categoryId' => $category];
        $suggestion = '/api/products/reference-suggestion?'.http_build_query(['categoryId' => $category, 'name' => 'Forêt']);
        $this->create($client, $product);

        $suggested = $this->queriesOf($client, $suggestion);
        $created = $this->queriesOfCreation($client, $product);

        for ($i = 3; $i <= 25; ++$i) {
            $this->create($client, $product);
        }

        self::assertSame($suggested, $this->queriesOf($client, $suggestion));
        self::assertSame('DIV-FOR-26', $this->suggested($client, $suggestion));
        self::assertSame('DIV-FOR-26', $this->suggested($client, $suggestion));
        self::assertSame($created, $this->queriesOfCreation($client, $product));
    }

    private function suggested(KernelBrowser $client, string $url): string
    {
        $client->jsonRequest('GET', $url);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'reference');
    }

    /**
     * @param array<string, mixed> $product
     */
    private function create(KernelBrowser $client, array $product): void
    {
        $client->jsonRequest('POST', '/api/products', $product);
        self::assertResponseStatusCodeSame(201);
    }

    /**
     * @param array<string, mixed> $product
     */
    private function queriesOfCreation(KernelBrowser $client, array $product): int
    {
        $client->enableProfiler();
        $this->create($client, $product);

        return $this->databaseProfile($client)->getQueryCount();
    }
}
