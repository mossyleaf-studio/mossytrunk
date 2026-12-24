<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Presentation\Api;

use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LateReleaseApiTest extends WebTestCase
{
    use SignsInClient;

    public function testLateReleasesArePreviewedThenPlannedAgain(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/design-collections', ['name' => 'Sous-bois']);
        $collectionId = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2020-01-10', 'steps' => [['label' => 'Dessins', 'days' => 1]]]);
        $releaseId = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', '/api/design-collections', ['name' => 'Rivière']);
        $otherCollectionId = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', "/api/design-collections/$otherCollectionId/release", ['day' => '2020-02-10', 'steps' => [['label' => 'Dessins', 'days' => 1]]]);
        $otherId = Json::string(self::body($client), 'id');

        $client->jsonRequest('GET', '/api/planning');
        self::assertSame($releaseId, Json::at(self::body($client), 'overdue', 0, 'id'));

        $client->jsonRequest('POST', '/api/late-releases/preview', ['releases' => [['id' => $releaseId]]]);
        self::assertResponseIsSuccessful();
        $to = Json::string(self::body($client), 'releases', 0, 'to');

        $client->jsonRequest('POST', '/api/late-releases', ['releases' => [['id' => $releaseId], ['id' => $otherId]]]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/planning');
        self::assertSame([$to, $to, []], [Json::at(self::body($client), 'releases', 0, 'day'), Json::at(self::body($client), 'releases', 1, 'day'), Json::at(self::body($client), 'overdue')]);

        $client->jsonRequest('POST', '/api/late-releases', ['releases' => [['id' => '']]]);
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @return array<mixed>
     */
    private static function body(KernelBrowser $client): array
    {
        return Json::decode((string) $client->getResponse()->getContent());
    }
}
