<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Tests\Support\Json;
use App\Tests\Support\ProductTypesApi;
use App\Tests\Support\SignsInClient;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Profiler\Profile;

final class CrossContextQueryCountTest extends WebTestCase
{
    use SignsInClient;

    public function testRenamingAVariantDoesNotQueryOncePerUnrelatedRuleOrDesign(): void
    {
        $client = self::signedInClient();
        $print = ProductTypesApi::create($client, 'Print', ['A4']);
        $other = ProductTypesApi::create($client, 'Sticker', ['5 cm']);
        $this->post($client, '/api/products', ['name' => 'Print', 'sellingPrice' => 1_500, 'variants' => ['A4'], 'typeId' => $print]);

        $this->unrelatedUpkeep($client, $other, 1);
        $few = $this->queriesOf($client, 'POST', "/api/product-types/$print/variant-renaming", ['from' => 'A4', 'to' => 'A5']);
        $this->unrelatedUpkeep($client, $other, 3);
        $many = $this->queriesOf($client, 'POST', "/api/product-types/$print/variant-renaming", ['from' => 'A5', 'to' => 'A6']);

        self::assertSame($few, $many);
    }

    public function testDeletingATypeAndAGabaritDoesNotQueryOncePerUnrelatedRuleOrDesign(): void
    {
        $client = self::signedInClient();
        $other = ProductTypesApi::create($client, 'Sticker');
        $unusedTypes = [ProductTypesApi::create($client, 'Print'), ProductTypesApi::create($client, 'Card')];
        $gabarits = array_map(fn (int $i): string => $this->post($client, '/api/gabarits', ['name' => "Tirage $i", 'typeId' => $other, 'sellingPrice' => 400]), [1, 2]);

        $this->unrelatedUpkeep($client, $other, 1);
        $few = [$this->queriesOf($client, 'DELETE', "/api/product-types/$unusedTypes[0]"), $this->queriesOf($client, 'DELETE', "/api/gabarits/$gabarits[0]")];
        $this->unrelatedUpkeep($client, $other, 3);
        $many = [$this->queriesOf($client, 'DELETE', "/api/product-types/$unusedTypes[1]"), $this->queriesOf($client, 'DELETE', "/api/gabarits/$gabarits[1]")];

        self::assertSame($few, $many);
    }

    private function unrelatedUpkeep(KernelBrowser $client, string $type, int $count): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $name = uniqid('Other ');
            $product = $this->post($client, '/api/products', ['name' => $name, 'sellingPrice' => 400, 'variants' => ['5 cm'], 'typeId' => $type]);
            $this->post($client, '/api/discount-rules', ['name' => $name, 'conditions' => [['quantity' => 1, 'targets' => [['kind' => 'product', 'id' => $product]]]], 'action' => ['kind' => 'amountOff', 'value' => 100]]);
            $gabarit = $this->post($client, '/api/gabarits', ['name' => $name, 'typeId' => $type, 'sellingPrice' => 400]);
            $this->post($client, '/api/designs', ['name' => $name, 'gabaritIds' => [$gabarit]]);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(KernelBrowser $client, string $url, array $payload): string
    {
        $client->jsonRequest('POST', $url, $payload);
        self::assertResponseStatusCodeSame(201, (string) $client->getResponse()->getContent());

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function queriesOf(KernelBrowser $client, string $method, string $url, array $payload = []): int
    {
        $client->enableProfiler();
        $client->jsonRequest($method, $url, $payload);
        self::assertResponseIsSuccessful();
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collector);

        return $collector->getQueryCount();
    }
}
