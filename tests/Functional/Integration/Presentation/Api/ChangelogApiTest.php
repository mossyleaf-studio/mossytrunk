<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Presentation\Api;

use App\Integration\Infrastructure\Github\FakeGithubReleases;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ChangelogApiTest extends WebTestCase
{
    use SignsInClient;

    public function testTheReleasesComeNewestFirstWithTheirParsedNotes(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('GET', '/api/changelog');

        self::assertResponseIsSuccessful();
        $changelog = Json::decode((string) $client->getResponse()->getContent());
        self::assertTrue(Json::at($changelog, 'available'));
        self::assertSame(['v2030.01.15.0900', 'v2030.01.08.1000'], [Json::string($changelog, 'releases', 0, 'tag'), Json::string($changelog, 'releases', 1, 'tag')]);
        self::assertSame('2030-01-15T09:00:00Z', Json::string($changelog, 'releases', 0, 'publishedAt'));
        self::assertSame(['Features', 'Bug Fixes', 'Chores'], array_map(static fn (int $i): string => Json::string($changelog, 'releases', 0, 'sections', $i, 'title'), [0, 1, 2]));
        self::assertSame([['scope' => 'orders', 'subject' => 'Ship the order check', 'pullRequest' => 12], ['scope' => null, 'subject' => 'Show the stock on the product page', 'pullRequest' => 14]], Json::array($changelog, 'releases', 0, 'sections', 0, 'items'));
    }

    public function testUnreachableGithubIsReportedAsUnavailable(): void
    {
        $client = self::signedInClient();
        self::getContainer()->get(FakeGithubReleases::class)->breakDown();

        $client->jsonRequest('GET', '/api/changelog');

        self::assertResponseIsSuccessful();
        self::assertSame(['available' => false, 'releases' => []], Json::decode((string) $client->getResponse()->getContent()));
    }

    public function testTheListIsForSignedInUsersOnly(): void
    {
        $client = self::createClient();

        $client->jsonRequest('GET', '/api/changelog');

        self::assertResponseStatusCodeSame(401);
    }

    public function testThePageIsServedBehindTheSettings(): void
    {
        $client = self::signedInClient();

        $client->request('GET', '/settings/changelog');

        self::assertResponseIsSuccessful();
    }
}
