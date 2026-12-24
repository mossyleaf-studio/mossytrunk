<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Presentation\Api;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PlanningApiTest extends WebTestCase
{
    use SignsInClient;

    public function testPlanningNeedsASession(): void
    {
        $client = self::createClient();

        $client->jsonRequest('GET', '/api/planning');

        self::assertResponseStatusCodeSame(401);
    }

    public function testTheTemplateRoundTrips(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('GET', '/api/planning-settings');
        self::assertSame([], Json::array(self::body($client), 'steps'));
        self::assertSame(3, Json::int(self::body($client), 'readyDaysBefore'));
        self::assertSame(1, Json::int(self::body($client), 'restDay'));

        $client->jsonRequest('PUT', '/api/planning-settings', ['steps' => [['label' => ' Dessins ', 'days' => 3], ['label' => 'Vernis', 'days' => 1]], 'readyDaysBefore' => 5, 'restDay' => 7]);
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('GET', '/api/planning-settings');
        self::assertSame('Dessins', Json::at(self::body($client), 'steps', 0, 'label'));
        self::assertSame(1, Json::at(self::body($client), 'steps', 1, 'days'));
        self::assertSame(5, Json::int(self::body($client), 'readyDaysBefore'));
        self::assertSame(7, Json::int(self::body($client), 'restDay'));

        $client->jsonRequest('PUT', '/api/planning-settings', ['steps' => [], 'readyDaysBefore' => 3, 'restDay' => 8]);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('PUT', '/api/planning-settings', ['steps' => [], 'readyDaysBefore' => -1]);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('GET', '/api/release-template');
        self::assertResponseStatusCodeSame(404);
    }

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

    public function testThePlanningTellsTodayAndTheUpcomingEvents(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/events', ['name' => 'Salon', 'location' => 'Lyon', 'startDate' => '2099-06-10', 'endDate' => '2099-06-11', 'readyDaysBefore' => 2]);
        $client->jsonRequest('GET', '/api/planning');

        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', Json::string(self::body($client), 'today'));
        self::assertSame(['Salon', '2099-06-10', '2099-06-08', 2], [Json::at(self::body($client), 'events', 0, 'name'), Json::at(self::body($client), 'events', 0, 'start'), Json::at(self::body($client), 'events', 0, 'readyBy'), Json::at(self::body($client), 'events', 0, 'readyDaysBefore')]);
    }

    public function testAnEventPreparationIsServedOnlyToItsWorkspace(): void
    {
        $client = self::signedInClient('Atelier');
        $client->jsonRequest('POST', '/api/events', ['name' => 'Salon', 'location' => 'Lyon', 'startDate' => '2099-06-10', 'endDate' => '2099-06-11']);
        $eventId = Json::string(self::body($client), 'id');

        $client->jsonRequest('GET', "/api/events/$eventId/preparation");
        self::assertResponseIsSuccessful();
        self::assertSame('2099-06-07', Json::string(self::body($client), 'readyBy'));
        self::assertSame(3, Json::int(self::body($client), 'readyDaysBefore'));
        self::assertSame([], Json::array(self::body($client), 'releases'));

        $client->loginUser(SecurityUser::fromUser(self::createMember('Autre atelier')));
        $client->jsonRequest('GET', "/api/events/$eventId/preparation");
        self::assertResponseStatusCodeSame(404);
    }

    public function testACollectionReleaseIsPlannedReplannedTickedAndCancelled(): void
    {
        $client = self::signedInClient();
        $collectionId = self::collection($client);

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-06-10', 'steps' => [['label' => 'Dessins', 'days' => 3]]]);
        self::assertResponseStatusCodeSame(201);
        $releaseId = Json::string(self::body($client), 'id');

        $client->jsonRequest('GET', '/api/planning');
        self::assertSame('2099-06-10', Json::at(self::body($client), 'releases', 0, 'day'));
        self::assertSame('Sous-bois', Json::at(self::body($client), 'releases', 0, 'owner', 'name'));

        $client->jsonRequest('PUT', "/api/releases/$releaseId", ['day' => '2099-07-01', 'steps' => [['label' => 'Dessins', 'days' => 2], ['label' => 'Vernis', 'days' => 1]]]);
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('PUT', "/api/releases/$releaseId/steps", ['step' => 'Vernis', 'done' => true]);
        self::assertResponseStatusCodeSame(204);

        $client->jsonRequest('GET', '/api/planning');
        self::assertSame('2099-07-01', Json::at(self::body($client), 'releases', 0, 'day'));
        self::assertTrue(Json::at(self::body($client), 'releases', 0, 'steps', 1, 'done'));

        $client->jsonRequest('DELETE', "/api/releases/$releaseId");
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/planning');
        self::assertSame([], Json::array(self::body($client), 'releases'));
    }

    public function testInvalidReleasesAreRejected(): void
    {
        $client = self::signedInClient();
        $collectionId = self::collection($client);

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-06-10', 'steps' => [['label' => ' ', 'days' => 1]]]);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-06-10', 'steps' => [['label' => 'Dessins', 'days' => 0]]]);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['steps' => []]);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-06-10', 'steps' => [['label' => 'Dessins', 'days' => 1], ['label' => ' Dessins', 'days' => 2]]]);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-06-10', 'steps' => [['label' => 'Dessins', 'days' => 'abc']]]);
        self::assertResponseStatusCodeSame(422);

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['eventId' => 'not-a-ulid', 'steps' => []]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('eventId', Json::at(self::body($client), 'violations', 0, 'propertyPath'));
    }

    public function testAReleaseOfAnotherWorkspaceIsNotFound(): void
    {
        $client = self::signedInClient('Atelier');
        $collectionId = self::collection($client);
        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-06-10', 'steps' => []]);
        $releaseId = Json::string(self::body($client), 'id');

        $client->loginUser(SecurityUser::fromUser(self::createMember('Autre atelier')));
        $client->jsonRequest('DELETE', "/api/releases/$releaseId");

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnOwnerIsPlannedOnce(): void
    {
        $client = self::signedInClient();
        $collectionId = self::collection($client);
        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-06-10', 'steps' => []]);

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-07-10', 'steps' => []]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Sous-bois', Json::string(self::body($client), 'detail'));
    }

    public function testADesignIsPlannedOnItsOwn(): void
    {
        $client = self::signedInClient();
        $client->jsonRequest('POST', '/api/designs', ['name' => 'Héron']);
        $designId = Json::string(self::body($client), 'id');

        $client->jsonRequest('POST', "/api/designs/$designId/release", ['day' => '2099-06-10', 'steps' => [['label' => 'Croquis', 'days' => 2]]]);
        self::assertResponseStatusCodeSame(201);

        $client->jsonRequest('GET', "/api/designs/$designId/release");
        self::assertFalse(self::body($client)['inherited']);
        self::assertSame(['kind' => 'design', 'id' => $designId, 'name' => 'Héron'], Json::at(self::body($client), 'release', 'owner'));
    }

    public function testTickingNeedsAKnownStepAndADoneFlag(): void
    {
        $client = self::signedInClient();
        $collectionId = self::collection($client);
        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-06-10', 'steps' => [['label' => 'Dessins', 'days' => 3]]]);
        $releaseId = Json::string(self::body($client), 'id');

        $client->jsonRequest('PUT', "/api/releases/$releaseId/steps", ['step' => 'Vernis', 'done' => true]);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('detail', self::body($client));

        $client->jsonRequest('PUT', "/api/releases/$releaseId/steps", ['done' => true]);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('violations', self::body($client));

        $client->jsonRequest('PUT', "/api/releases/$releaseId/steps", ['step' => 'Dessins']);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('violations', self::body($client));
    }

    public function testADesignInheritsItsCollectionRelease(): void
    {
        $client = self::signedInClient();
        $collectionId = self::collection($client);
        $client->jsonRequest('POST', '/api/designs', ['name' => 'Clairière', 'collectionId' => $collectionId]);
        $designId = Json::string(self::body($client), 'id');

        $client->jsonRequest('GET', "/api/designs/$designId/release");
        self::assertNull(self::body($client)['release']);

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-06-10', 'steps' => []]);

        $client->jsonRequest('GET', "/api/designs/$designId/release");
        self::assertTrue(self::body($client)['inherited']);
        self::assertSame('2099-06-10', Json::at(self::body($client), 'release', 'day'));
    }

    public function testAStepLastsHalfDaysAndCanCountForEachDesign(): void
    {
        $client = self::signedInClient();
        $collectionId = self::collection($client);
        foreach (['Clairière', 'Mousse', 'Lichen'] as $name) {
            $client->jsonRequest('POST', '/api/designs', ['name' => $name, 'collectionId' => $collectionId]);
        }

        $client->jsonRequest('PUT', '/api/planning-settings', ['steps' => [['label' => 'Croquis', 'days' => 0.5, 'perDesign' => true, 'waiting' => false], ['label' => 'Vernis', 'days' => 1]], 'readyDaysBefore' => 3, 'restDay' => null]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/planning-settings');
        self::assertSame([['label' => 'Croquis', 'days' => 0.5, 'perDesign' => true, 'waiting' => false], ['label' => 'Vernis', 'days' => 1, 'perDesign' => false, 'waiting' => false]], Json::array(self::body($client), 'steps'));

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-06-10', 'steps' => [['label' => 'Croquis', 'days' => 0.5, 'perDesign' => true, 'waiting' => false], ['label' => 'Vernis', 'days' => 1]]]);
        self::assertResponseStatusCodeSame(201);
        $client->jsonRequest('GET', '/api/planning');
        $step = Json::at(self::body($client), 'releases', 0, 'steps', 0);
        self::assertSame([0.5, true, 1.5, '2099-06-07', '2099-06-08'], [Json::at($step, 'days'), Json::at($step, 'perDesign'), Json::at($step, 'duration'), Json::at($step, 'start'), Json::at($step, 'end')]);

        $client->jsonRequest('PUT', '/api/planning-settings', ['steps' => [['label' => 'Croquis', 'days' => 1.3]], 'readyDaysBefore' => 3]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testAWaitingStepRoundTripsAndThePlanningListsTheStepsBeingWaitedFor(): void
    {
        $client = self::signedInClient();
        $collectionId = self::collection($client);

        $client->jsonRequest('PUT', '/api/planning-settings', ['steps' => [['label' => 'Impression', 'days' => 10, 'waiting' => true]], 'readyDaysBefore' => 3]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('GET', '/api/planning-settings');
        self::assertTrue(Json::at(self::body($client), 'steps', 0, 'waiting'));

        $client->jsonRequest('POST', "/api/design-collections/$collectionId/release", ['day' => '2099-06-10', 'steps' => [['label' => 'Impression', 'days' => 10, 'waiting' => true]]]);
        $client->jsonRequest('GET', '/api/planning');
        self::assertTrue(Json::at(self::body($client), 'releases', 0, 'steps', 0, 'waiting'));
        self::assertSame([], Json::array(self::body($client), 'waiting'));
    }

    public function testThePlanningPageRenders(): void
    {
        $client = self::signedInClient();

        $client->request('GET', '/planning');

        self::assertResponseIsSuccessful();
    }

    private static function collection(KernelBrowser $client): string
    {
        $client->jsonRequest('POST', '/api/design-collections', ['name' => 'Sous-bois']);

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
