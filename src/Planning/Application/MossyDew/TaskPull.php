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
    ) {
    }

    public function __invoke(MossyDewLink $link): void
    {
        $changes = $this->account->changes($this->vault->open($link), $link->cursor());

        $this->record->save(function () use ($link, $changes): void {
            foreach ($this->tasks->ofLink($link) as $task) {
                $this->take($task, $changes);
            }
            $link->readUpTo($changes->cursor);
        });
    }

    private function take(SyncedTask $task, RemoteChanges $changes): void
    {
        if (\in_array($task->taskId(), $changes->deleted, true)) {
            $task->vanish();
        } elseif (isset($changes->changed[$task->taskId()])) {
            ($this->observe)($task, $changes->changed[$task->taskId()]->content);
        }
    }
}
