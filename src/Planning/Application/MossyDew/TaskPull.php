<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\SyncedTask;
use App\Planning\Domain\SyncedTaskRepository;

final readonly class TaskPull
{
    public function __construct(
        private MossyDewAccount $account,
        private TokenVault $vault,
        private SyncedTaskRepository $tasks,
        private RemoteCompletion $observe,
        private SyncRecord $record,
        private TaskAdoption $adopt,
    ) {
    }

    public function __invoke(MossyDewLink $link): void
    {
        $token = $this->vault->open($link);
        $changes = $this->account->changes($token, $link->cursor());
        $adopted = null === $link->cursor() ? ($this->adopt)($link, $token, $changes->changed) : [];

        $this->record->saveFor($link, function () use ($link, $changes, $adopted): void {
            foreach ($adopted as $task) {
                $this->tasks->add($task);
            }
            $this->take([...$this->tasks->ofLink($link), ...$adopted], $changes);
            $link->readUpTo($changes->cursor);
        });
    }

    /**
     * @param list<SyncedTask> $tasks
     */
    private function take(array $tasks, RemoteChanges $changes): void
    {
        $observed = [];
        foreach ($tasks as $task) {
            if (\in_array($task->taskId(), $changes->deleted, true)) {
                $task->vanish();
            } elseif (isset($changes->changed[$task->taskId()])) {
                $observed[] = [$task, $changes->changed[$task->taskId()]->content];
            }
        }
        ($this->observe)($observed);
    }
}
