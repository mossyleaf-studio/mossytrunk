<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\MossyDew;

use App\Planning\Application\MossyDew\Exception\MossyDewRefused;
use App\Planning\Application\MossyDew\Exception\MossyDewRejected;
use App\Planning\Application\MossyDew\Exception\MossyDewUnreachable;
use App\Planning\Application\MossyDew\MossyDewAccount;
use App\Planning\Application\MossyDew\MossyDewTasks;
use App\Planning\Application\MossyDew\RemoteChanges;
use App\Planning\Application\MossyDew\RemoteProject;
use App\Planning\Application\MossyDew\RemoteTask;
use App\Planning\Domain\TaskContent;
use App\Shared\Infrastructure\Http\Json;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class MossyDewApi implements MossyDewAccount, MossyDewTasks
{
    public function __construct(
        #[Autowire(service: 'mossydew.client')]
        private HttpClientInterface $client,
    ) {
    }

    public function projects(string $token): array
    {
        return array_map(
            static fn (array $project): RemoteProject => new RemoteProject(Json::string($project['id'] ?? null), Json::string($project['name'] ?? null), Json::string($project['color'] ?? null)),
            Json::objects($this->answer('GET', '/projects', $token)),
        );
    }

    public function changes(string $token, ?string $since): RemoteChanges
    {
        $answer = $this->answer('GET', '/tasks/changes', $token, null === $since ? [] : ['query' => ['since' => $since]]);
        $changed = [];
        foreach (Json::objects($answer['changed'] ?? null) as $payload) {
            $task = self::task($payload);
            $changed[$task->id] = $task;
        }

        return new RemoteChanges(
            $changed,
            array_map(static fn (array $deleted): string => Json::string($deleted['id'] ?? null), Json::objects($answer['deleted'] ?? null)),
            Json::string($answer['cursor'] ?? null),
        );
    }

    public function create(string $token, string $externalId, TaskContent $content): RemoteTask
    {
        return self::task($this->answer('POST', '/tasks', $token, ['json' => [
            'title' => $content->title,
            'projectId' => $content->projectId,
            'plannedOn' => $content->plannedOn,
            'dueOn' => $content->dueOn,
            'externalId' => $externalId,
        ]]));
    }

    public function find(string $token, string $id): ?RemoteTask
    {
        $answer = $this->call('GET', '/tasks/'.$id, $token);

        return null === $answer ? null : self::task($answer);
    }

    public function update(string $token, RemoteTask $task): void
    {
        $this->answer('PUT', '/tasks/'.$task->id, $token, ['json' => [
            'title' => $task->content->title,
            'notes' => $task->notes,
            'projectId' => $task->content->projectId,
            'plannedOn' => $task->content->plannedOn,
            'dueOn' => $task->content->dueOn,
        ]]);
    }

    public function setDone(string $token, string $id, bool $done): void
    {
        $this->answer('POST', '/tasks/'.$id.($done ? '/complete' : '/reopen'), $token);
    }

    public function delete(string $token, string $id): void
    {
        $this->call('DELETE', '/tasks/'.$id, $token);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed>
     */
    private function answer(string $method, string $path, string $token, array $options = []): array
    {
        return $this->call($method, $path, $token, $options) ?? throw new MossyDewRejected();
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed>|null
     */
    private function call(string $method, string $path, string $token, array $options = []): ?array
    {
        try {
            $response = $this->client->request($method, '/api/v1'.$path, ['auth_bearer' => $token] + $options);
            $status = $response->getStatusCode();

            return match (true) {
                Response::HTTP_NOT_FOUND === $status => null,
                Response::HTTP_UNAUTHORIZED === $status, Response::HTTP_FORBIDDEN === $status => throw new MossyDewRefused(),
                $status >= Response::HTTP_INTERNAL_SERVER_ERROR => throw new MossyDewUnreachable(),
                $status >= Response::HTTP_MULTIPLE_CHOICES => throw new MossyDewRejected(),
                Response::HTTP_NO_CONTENT === $status => [],
                default => $response->toArray(),
            };
        } catch (ExceptionInterface) {
            throw new MossyDewUnreachable();
        }
    }

    /**
     * @param array<mixed> $payload
     */
    private static function task(array $payload): RemoteTask
    {
        $optional = static fn (string $key): ?string => isset($payload[$key]) ? Json::string($payload[$key]) : null;

        return new RemoteTask(
            Json::string($payload['id'] ?? null),
            $optional('notes'),
            new TaskContent(Json::string($payload['title'] ?? null), $optional('plannedOn'), $optional('dueOn'), $optional('projectId'), true === ($payload['done'] ?? null)),
            $optional('externalId'),
        );
    }
}
