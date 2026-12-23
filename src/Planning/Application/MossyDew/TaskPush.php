<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Planning\Application\MossyDew\Exception\MossyDewRejected;
use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\SyncedTask;
use App\Planning\Domain\SyncedTaskRepository;
use App\Planning\Domain\TaskContent;

final readonly class TaskPush
{
    public function __construct(
        private MossyDewTasks $mossyDew,
        private TokenVault $vault,
        private SyncedTaskRepository $tasks,
        private DesiredTasks $desired,
        private RemoteCompletion $observe,
        private SyncRecord $record,
    ) {
    }

    public function __invoke(MossyDewLink $link): void
    {
        $token = $this->vault->open($link);
        $known = [];
        foreach ($this->tasks->ofLink($link) as $task) {
            $known[$task->key()] = $task;
        }

        $rejected = null;
        foreach (($this->desired)($link) as $key => $wanted) {
            $task = $known[$key] ?? null;
            unset($known[$key]);
            $rejected = $this->rejection(fn () => $this->send($token, $link, $task, $wanted)) ?? $rejected;
        }
        foreach ($known as $orphan) {
            $rejected = $this->rejection(fn () => $this->drop($token, $orphan)) ?? $rejected;
        }
        if (null !== $rejected) {
            throw $rejected;
        }
    }

    /**
     * @param callable(): void $step
     */
    private function rejection(callable $step): ?MossyDewRejected
    {
        try {
            $step();

            return null;
        } catch (MossyDewRejected $rejected) {
            return $rejected;
        }
    }

    private function send(string $token, MossyDewLink $link, ?SyncedTask $task, DesiredTask $wanted): void
    {
        $task ??= $this->open($token, $link, $wanted);
        if (null !== $task) {
            $this->align($token, $task, $wanted->content);
        }
    }

    private function open(string $token, MossyDewLink $link, DesiredTask $wanted): ?SyncedTask
    {
        if ($wanted->content->done || $wanted->past) {
            return null;
        }

        $remote = $this->mossyDew->create($token, $wanted->externalId(), $wanted->content);
        $task = SyncedTask::of($link, $wanted->releaseId, $wanted->step, $remote->id, $remote->content);
        $this->record->saveFor($link, function () use ($task, $remote): void {
            $this->tasks->add($task);
            ($this->observe)([[$task, $remote->content]]);
        });

        return $remote->content->done ? null : $task;
    }

    private function align(string $token, SyncedTask $task, TaskContent $wanted): void
    {
        if ($task->isGone() || $task->matches($wanted)) {
            return;
        }

        $remote = $this->mossyDew->find($token, $task->taskId());
        if (null === $remote) {
            $this->record->save($task->vanish(...));

            return;
        }

        if ($remote->content->done !== $task->isDone()) {
            $this->record->save(fn () => ($this->observe)([[$task, $remote->content]]));

            return;
        }

        if ($remote->content->done !== $wanted->done) {
            $this->mossyDew->setDone($token, $remote->id, $wanted->done);
        }
        $shown = $wanted->done ? $remote->content->completed() : $this->rewrite($token, $task, $remote, $wanted);
        $this->record->save(static fn () => $task->observed($shown));
    }

    private function rewrite(string $token, SyncedTask $task, RemoteTask $remote, TaskContent $wanted): TaskContent
    {
        $kept = $task->projectId() === $wanted->projectId ? $remote->content->projectId : $wanted->projectId;
        $content = $wanted->in($kept);
        $this->mossyDew->update($token, new RemoteTask($remote->id, $remote->notes, $content));
        $this->record->save(static fn () => $task->movedTo($wanted->projectId));

        return $content;
    }

    private function drop(string $token, SyncedTask $task): void
    {
        if (!$task->isGone()) {
            if ($task->isDone()) {
                return;
            }
            $this->mossyDew->delete($token, $task->taskId());
        }
        $this->record->save(fn () => $this->tasks->remove($task));
    }
}
