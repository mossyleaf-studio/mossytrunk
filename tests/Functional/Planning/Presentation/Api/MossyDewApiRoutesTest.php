<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Presentation\Api;

use App\Planning\Application\MossyDew\RemoteTask;
use App\Planning\Infrastructure\MossyDew\FakeMossyDew;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MossyDewApiRoutesTest extends WebTestCase
{
    use SignsInClient;

    public function testTheTokenIsNeverShownAndEachSavedChangeSyncsAfterTheAnswer(): void
    {
        $client = self::signedInClient();
        $client->disableReboot();

        $client->jsonRequest('POST', '/api/mossydew/projects');
        self::assertSame([], self::body($client));
        $client->jsonRequest('DELETE', '/api/mossydew');
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('PUT', '/api/mossydew/project', ['projectId' => FakeMossyDew::PROJECT]);
        self::assertResponseStatusCodeSame(404);
        $client->jsonRequest('PUT', '/api/mossydew/token', ['token' => ' ']);
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('PUT', '/api/mossydew/token', ['token' => str_repeat('a', 201)]);
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('PUT', '/api/mossydew/token', ['token' => str_repeat('a', 200)]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('PUT', '/api/mossydew/token', ['token' => 'mdp_secret']);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('POST', '/api/mossydew/projects');
        self::assertSame(FakeMossyDew::PROJECT, Json::at(self::body($client), 0, 'id'));

        $client->jsonRequest('POST', '/api/design-collections', ['name' => 'Forêt']);
        $collection = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', "/api/design-collections/$collection/release", ['day' => '2099-06-10', 'eventId' => null, 'steps' => [['label' => 'Croquis', 'days' => 1]]]);
        $client->jsonRequest('PUT', '/api/mossydew/project', ['projectId' => FakeMossyDew::PROJECT]);
        self::assertResponseStatusCodeSame(204);

        self::assertCount(1, self::getContainer()->get(FakeMossyDew::class)->tasksOf('mdp_secret'));
        $client->jsonRequest('GET', '/api/mossydew');
        self::assertSame([true, FakeMossyDew::PROJECT, null], [Json::at(self::body($client), 'linked'), Json::at(self::body($client), 'projectId'), Json::at(self::body($client), 'error')]);
        self::assertStringNotContainsString('mdp_secret', (string) $client->getResponse()->getContent());

        $client->jsonRequest('DELETE', '/api/mossydew');
        $client->jsonRequest('GET', '/api/mossydew');
        self::assertFalse(Json::at(self::body($client), 'linked'));
    }

    #[TestWith(['/planning'])]
    #[TestWith(['/api/planning'])]
    public function testOpeningThePlanningSyncsWhatFailedBefore(string $page): void
    {
        $client = self::signedInClient();
        $client->disableReboot();
        $client->jsonRequest('PUT', '/api/mossydew/token', ['token' => 'mdp_secret']);
        $client->jsonRequest('PUT', '/api/mossydew/project', ['projectId' => FakeMossyDew::PROJECT]);
        $fake = self::getContainer()->get(FakeMossyDew::class);
        $fake->goDown();
        $client->jsonRequest('POST', '/api/design-collections', ['name' => 'Forêt']);
        $collection = Json::string(self::body($client), 'id');
        $client->jsonRequest('POST', "/api/design-collections/$collection/release", ['day' => '2099-06-10', 'eventId' => null, 'steps' => [['label' => 'Croquis', 'days' => 1]]]);
        self::assertResponseStatusCodeSame(201);
        $fake->goDown(false);

        $client->jsonRequest('GET', '/api/mossydew');
        self::assertSame('unreachable', Json::at(self::body($client), 'error'));
        $client->jsonRequest('POST', '/api/design-collections', ['name' => '']);
        self::assertResponseStatusCodeSame(422);
        $client->jsonRequest('POST', '/api/mossydew/projects');
        self::assertResponseIsSuccessful();
        self::assertSame([], $fake->tasksOf('mdp_secret'));

        $client->request('GET', $page);

        self::assertSame(['Croquis · Collection Forêt'], array_map(static fn (RemoteTask $task): string => $task->content->title, $fake->tasksOf('mdp_secret')));
    }

    /**
     * @return array<mixed>
     */
    private static function body(KernelBrowser $client): array
    {
        return Json::decode((string) $client->getResponse()->getContent());
    }
}
