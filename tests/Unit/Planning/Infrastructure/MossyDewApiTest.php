<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Infrastructure;

use App\Planning\Application\MossyDew\Exception\MossyDewFailure;
use App\Planning\Application\MossyDew\RemoteProject;
use App\Planning\Application\MossyDew\RemoteTask;
use App\Planning\Domain\SyncFailure;
use App\Planning\Domain\TaskContent;
use App\Planning\Infrastructure\MossyDew\MossyDewApi;
use App\Tests\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class MossyDewApiTest extends TestCase
{
    private const array TASK = ['id' => 't1', 'title' => 'Croquis', 'notes' => 'Mat', 'projectId' => 'p1', 'plannedOn' => '2026-11-17', 'dueOn' => '2026-11-18', 'done' => true, 'externalId' => 'mossytrunk:1'];

    /** @var list<array{string, string, string, string}> */
    private array $sent = [];

    public function testProjectsAndChangesAreReadWithTheToken(): void
    {
        $api = $this->api(
            [['id' => 'p1', 'name' => 'Atelier', 'color' => '#000000']],
            ['changed' => [self::TASK], 'deleted' => [['id' => 't2', 'externalId' => null]], 'cursor' => '2026-11-09T10:00:00+00:00'],
            ['changed' => [], 'deleted' => [], 'cursor' => 'next'],
        );

        self::assertEquals([new RemoteProject('p1', 'Atelier', '#000000')], $api->projects('mdp_x'));
        $changes = $api->changes('mdp_x', null);
        self::assertEquals(['t1' => new RemoteTask('t1', 'Mat', new TaskContent('Croquis', '2026-11-17', '2026-11-18', 'p1', true), 'mossytrunk:1')], $changes->changed);
        self::assertSame([['t2'], '2026-11-09T10:00:00+00:00'], [$changes->deleted, $changes->cursor]);
        $api->changes('mdp_x', $changes->cursor);

        self::assertSame([
            ['GET', 'https://dew.test/api/v1/projects', 'Authorization: Bearer mdp_x', ''],
            ['GET', 'https://dew.test/api/v1/tasks/changes', 'Authorization: Bearer mdp_x', ''],
            ['GET', 'https://dew.test/api/v1/tasks/changes?since=2026-11-09T10:00:00%2B00:00', 'Authorization: Bearer mdp_x', ''],
        ], $this->sent);
    }

    public function testATaskIsCreatedEditedCompletedReopenedAndDeleted(): void
    {
        $api = $this->api(self::TASK, self::TASK, self::TASK, self::TASK, self::TASK, new MockResponse('', ['http_code' => 204]));
        $content = new TaskContent('Croquis', '2026-11-17', null, 'p1', false);

        self::assertSame('t1', $api->create('mdp_x', 'mossytrunk:1', $content)->id);
        self::assertSame('Mat', $api->find('mdp_x', 't1')?->notes);
        $api->update('mdp_x', new RemoteTask('t1', 'Mat', $content));
        $api->setDone('mdp_x', 't1', true);
        $api->setDone('mdp_x', 't1', false);
        $api->delete('mdp_x', 't1');

        self::assertSame([
            'POST https://dew.test/api/v1/tasks',
            'GET https://dew.test/api/v1/tasks/t1',
            'PUT https://dew.test/api/v1/tasks/t1',
            'POST https://dew.test/api/v1/tasks/t1/complete',
            'POST https://dew.test/api/v1/tasks/t1/reopen',
            'DELETE https://dew.test/api/v1/tasks/t1',
        ], array_map(static fn (array $request): string => $request[0].' '.$request[1], $this->sent));
        self::assertSame(['title' => 'Croquis', 'projectId' => 'p1', 'plannedOn' => '2026-11-17', 'dueOn' => null, 'externalId' => 'mossytrunk:1'], Json::decode($this->sent[0][3]));
        self::assertSame(['title' => 'Croquis', 'notes' => 'Mat', 'projectId' => 'p1', 'plannedOn' => '2026-11-17', 'dueOn' => null], Json::decode($this->sent[2][3]));
    }

    public function testATaskThatIsGoneIsNotAFailure(): void
    {
        $api = $this->api(new MockResponse('', ['http_code' => 404]), new MockResponse('', ['http_code' => 404]));

        self::assertNull($api->find('mdp_x', 't1'));
        $api->delete('mdp_x', 't1');
    }

    /**
     * @return iterable<string, array{int, string, SyncFailure}>
     */
    public static function failures(): iterable
    {
        yield 'revoked token' => [401, '', SyncFailure::Refused];
        yield 'forbidden' => [403, '', SyncFailure::Refused];
        yield 'unknown project' => [422, '', SyncFailure::Rejected];
        yield 'missing endpoint' => [404, '', SyncFailure::Rejected];
        yield 'multiple choices' => [300, '', SyncFailure::Rejected];
        yield 'redirect' => [302, '', SyncFailure::Rejected];
        yield 'server error' => [500, '', SyncFailure::Unreachable];
        yield 'not JSON' => [200, '<html>', SyncFailure::Unreachable];
    }

    #[DataProvider('failures')]
    public function testAFailedCallSaysWhy(int $status, string $body, SyncFailure $why): void
    {
        $api = $this->api(new MockResponse($body, ['http_code' => $status]));

        try {
            $api->projects('mdp_x');
            self::fail('The call should fail.');
        } catch (MossyDewFailure $failure) {
            self::assertSame($why, $failure->kind());
        }
    }

    /**
     * @param array<mixed>|MockResponse ...$answers
     */
    private function api(array|MockResponse ...$answers): MossyDewApi
    {
        return new MossyDewApi(new MockHttpClient(function (string $method, string $url, array $options) use (&$answers): MockResponse {
            $authorization = Json::string($options, 'normalized_headers', 'authorization', 0);
            $this->sent[] = [$method, $url, $authorization, \is_string($options['body'] ?? null) ? $options['body'] : ''];
            $answer = array_shift($answers) ?? [];

            return $answer instanceof MockResponse ? $answer : new MockResponse((string) json_encode($answer, \JSON_THROW_ON_ERROR));
        }, 'https://dew.test'));
    }
}
