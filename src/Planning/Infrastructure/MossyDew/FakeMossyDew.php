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
use Symfony\Contracts\Service\ResetInterface;

final class FakeMossyDew implements MossyDewAccount, MossyDewTasks, ResetInterface
{
    public const string REFUSED_TOKEN = 'mdp_refused';
    public const string PROJECT = '01K0000000000000000000000A';
    public const string OTHER_PROJECT = '01K0000000000000000000000B';

    /** @var array<string, array<string, array{task: RemoteTask, externalId: string, revision: int}>> */
    private array $tasks = [];

    /** @var array<string, array<string, int>> */
    private array $deleted = [];

    private int $revision = 0;

    private int $ids = 0;

    private bool $down = false;
    private bool $changesLost = false;

    /** @var array<string, true> */
    private array $unfinished = [];

    /** @var array<string, true> */
    private array $undeletable = [];

    private ?\Closure $interruption = null;

    public function reset(): void
    {
        $this->tasks = [];
        $this->deleted = [];
        $this->revision = 0;
        $this->ids = 0;
        $this->down = false;
        $this->changesLost = false;
        $this->unfinished = [];
        $this->undeletable = [];
        $this->interruption = null;
    }

    public function goDown(bool $down = true): void
    {
        $this->down = $down;
    }

    public function loseChanges(): void
    {
        $this->changesLost = true;
    }

    public function refuseToComplete(string $id, bool $refuse = true): void
    {
        if ($refuse) {
            $this->unfinished[$id] = true;
        } else {
            unset($this->unfinished[$id]);
        }
    }

    public function refuseToDelete(string $id): void
    {
        $this->undeletable[$id] = true;
    }

    public function beforeNextCreation(\Closure $interruption): void
    {
        $this->interruption = $interruption;
    }

    /**
     * @phpstan-impure
     *
     * @return list<RemoteTask>
     */
    public function tasksOf(string $token): array
    {
        return array_values(array_map(static fn (array $stored): RemoteTask => $stored['task'], $this->tasks[$token] ?? []));
    }

    public function projects(string $token): array
    {
        $this->reach($token);

        return [new RemoteProject(self::PROJECT, 'Atelier', '#5b7f3a'), new RemoteProject(self::OTHER_PROJECT, 'Perso', '#2f6a8f')];
    }

    public function changes(string $token, ?string $since): RemoteChanges
    {
        $this->reach($token);
        if ($this->changesLost) {
            throw new MossyDewRejected();
        }

        $changed = [];
        foreach ($this->tasks[$token] ?? [] as $id => $stored) {
            if ($stored['revision'] > $since) {
                $changed[$id] = $stored['task'];
            }
        }
        $deleted = array_keys(array_filter($this->deleted[$token] ?? [], static fn (int $revision): bool => $revision > $since));

        return new RemoteChanges($changed, $deleted, (string) $this->revision);
    }

    public function create(string $token, string $externalId, TaskContent $content): RemoteTask
    {
        $this->reach($token);
        $interruption = $this->interruption;
        $this->interruption = null;
        $interruption?->__invoke($externalId);
        foreach ($this->tasks[$token] ?? [] as $stored) {
            if ($stored['externalId'] === $externalId) {
                return $stored['task'];
            }
        }

        $task = new RemoteTask(\sprintf('T%d', ++$this->ids), null, $content, $externalId);
        $this->store($token, $task, $externalId);

        return $task;
    }

    public function find(string $token, string $id): ?RemoteTask
    {
        $this->reach($token);

        return $this->tasks[$token][$id]['task'] ?? null;
    }

    public function update(string $token, RemoteTask $task): void
    {
        $this->reach($token);
        $this->store($token, $task, $this->tasks[$token][$task->id]['externalId'] ?? '');
    }

    public function setDone(string $token, string $id, bool $done): void
    {
        $this->reach($token);
        if ($done && isset($this->unfinished[$id])) {
            throw new MossyDewRejected();
        }
        $stored = $this->tasks[$token][$id];
        $content = $stored['task']->content;
        $this->store($token, new RemoteTask($id, $stored['task']->notes, new TaskContent($content->title, $content->plannedOn, $content->dueOn, $content->projectId, $done)), $stored['externalId']);
    }

    public function delete(string $token, string $id): void
    {
        $this->reach($token);
        if (isset($this->undeletable[$id])) {
            throw new MossyDewRejected();
        }
        unset($this->tasks[$token][$id]);
        $this->deleted[$token][$id] = ++$this->revision;
    }

    private function store(string $token, RemoteTask $task, string $externalId): void
    {
        $kept = new RemoteTask($task->id, $task->notes, $task->content, $externalId);
        $this->tasks[$token][$task->id] = ['task' => $kept, 'externalId' => $externalId, 'revision' => ++$this->revision];
    }

    private function reach(string $token): void
    {
        if ($this->down) {
            throw new MossyDewUnreachable();
        }
        if (self::REFUSED_TOKEN === $token) {
            throw new MossyDewRefused();
        }
    }
}
