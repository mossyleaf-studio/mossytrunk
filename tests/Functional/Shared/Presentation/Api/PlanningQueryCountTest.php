<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Api;

use App\Tests\Support\CountsQueries;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PlanningQueryCountTest extends WebTestCase
{
    use CountsQueries;
    use SignsInClient;

    private int $plannedEvents = 0;

    public function testThePlanningPagesDoNotQueryOncePerPlannedItem(): void
    {
        $client = self::signedInClient();
        $anchor = $this->plannedEvent($client, 'Anchor');
        $urls = ['/api/planning', "/api/events/$anchor/preparation"];

        $this->planItems($client, $anchor, 1);
        $before = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        $this->planItems($client, $anchor, 4);
        $after = array_map(fn (string $url): int => $this->queriesOf($client, $url), $urls);

        self::assertSame(array_combine($urls, $before), array_combine($urls, $after));
    }

    public function testThePlanningDoesNotQueryOncePerDesignOfACollection(): void
    {
        $client = self::signedInClient();

        $this->planCollections($client, 1, 1);
        $before = $this->queriesOf($client, '/api/planning');

        $this->planCollections($client, 3, 3);
        $after = $this->queriesOf($client, '/api/planning');

        self::assertSame($before, $after);
    }

    private function planCollections(KernelBrowser $client, int $collections, int $designs): void
    {
        for ($i = 0; $i < $collections; ++$i) {
            $collection = $this->post($client, '/api/design-collections', ['name' => uniqid('Collection ')]);
            for ($j = 0; $j < $designs; ++$j) {
                $this->post($client, '/api/designs', ['name' => uniqid('Design '), 'collectionId' => $collection]);
            }
            $this->post($client, "/api/design-collections/$collection/release", ['day' => '2099-03-01', 'eventId' => null, 'steps' => [['label' => 'Impression', 'days' => 2]]]);
        }
    }

    private function plannedEvent(KernelBrowser $client, string $name): string
    {
        $day = (new \DateTimeImmutable('2099-01-01'))->modify(\sprintf('+%d days', 3 * $this->plannedEvents++))->format('Y-m-d');
        $client->jsonRequest('POST', '/api/events', ['name' => $name, 'location' => 'Lyon', 'startDate' => $day, 'endDate' => $day]);
        self::assertResponseStatusCodeSame(201);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }

    private function planItems(KernelBrowser $client, string $anchor, int $count): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $event = 0 === $i ? $anchor : $this->plannedEvent($client, uniqid('Event '));
            $client->jsonRequest('POST', '/api/designs', ['name' => uniqid('Design ')]);
            $design = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
            $client->jsonRequest('POST', '/api/designs/'.$design.'/release', ['day' => null, 'eventId' => $event, 'steps' => [['label' => 'Impression', 'days' => 2]]]);
            self::assertResponseStatusCodeSame(201);
            $client->jsonRequest('POST', '/api/suppliers', ['name' => uniqid('Supplier ')]);
            $supplier = Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
            $client->jsonRequest('POST', '/api/restocks', ['supplierId' => $supplier, 'note' => null, 'eventId' => $event, 'leadDays' => 5]);
            self::assertResponseStatusCodeSame(201);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(KernelBrowser $client, string $url, array $payload): string
    {
        $client->jsonRequest('POST', $url, $payload);
        self::assertResponseStatusCodeSame(201);

        return Json::string(Json::decode((string) $client->getResponse()->getContent()), 'id');
    }
}
